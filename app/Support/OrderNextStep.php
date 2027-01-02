<?php

namespace App\Support;

use App\Models\Order;
use App\Models\User;

/** Satu kalimat jelas: pesanan sedang menunggu apa dan siapa yang mengerjakannya. */
final class OrderNextStep
{
    private const OWNERS = [
        'sales' => 'Penjualan',
        'production' => 'Kepala Produksi',
        'operator' => 'Operator Produksi',
        'qc' => 'Staf QC',
        'warehouse' => 'Kepala Gudang',
        'clerk' => 'Petugas Gudang',
    ];

    /** Relasi yang dibutuhkan agar daftar pesanan tidak memuat data satu per satu. */
    public const RELATIONS = [
        'lines.reservation', 'lines.item', 'payments', 'shipments', 'agreements',
        'lines.productionRequest.workOrders.stages.submissions',
        'lines.productionRequest.workOrders.materials.transferLines.receipts',
        'lines.productionRequest.workOrders.outputHandovers.receipts',
    ];

    /** @return array{title: string, detail: string, role: ?string, owner: ?string} */
    public static function for(Order $order): array
    {
        return match ($order->status) {
            'completed' => self::step(null, 'Pesanan selesai', 'Barang sudah diterima pelanggan dan pembayaran lunas.'),
            'cancelled' => self::step(null, 'Pesanan dibatalkan', $order->paid > 0 ? 'Masih ada dana pelanggan yang perlu dikembalikan.' : 'Tidak ada pekerjaan lanjutan.'),
            'revision' => self::step('production', 'Tinjau revisi pesanan', 'Pekerjaan ditahan sampai revisi diputuskan.'),
            'draft' => self::draft($order),
            default => self::confirmed($order),
        };
    }

    public static function tone(array $step, User $viewer): string
    {
        return match (true) {
            $step['role'] === null => 'is-complete',
            $step['role'] === $viewer->role => 'is-ready',
            default => 'is-waiting',
        };
    }

    /** Untuk Penjualan: cukup proses yang sedang berjalan, tanpa rincian kerja Produksi, QC, dan Gudang. */
    public static function progress(Order $order): string
    {
        if ($order->status === 'revision') {
            return 'Revisi sedang ditinjau';
        }
        if ($order->status === 'confirmed' && $order->available_to_ship > 0) {
            return $order->delivery_method === 'pickup' ? 'Siap diambil pelanggan' : 'Siap dikirim';
        }
        if ($order->status === 'confirmed' && $order->shipments->contains(fn ($shipment) => $shipment->awaiting_receipt)) {
            return 'Diserahkan ke pelanggan';
        }
        if ($order->type !== 'custom') {
            return 'Menunggu stok';
        }

        return $order->lines->contains(fn ($line) => $line->productionRequest?->workOrders->isNotEmpty())
            ? 'Sedang diproduksi' : 'Menunggu jadwal produksi';
    }

    private static function draft(Order $order): array
    {
        if ($order->type === 'custom' && ! $order->current_agreement) {
            return self::step('sales', 'Catat kesepakatan pelanggan', 'Desain, jumlah, dan harga disepakati dulu sebelum pembayaran DP.');
        }
        if ($order->type === 'ready' && $order->lines->contains(fn ($line) => $line->item->available < $line->quantity)) {
            return $order->waiting_stock
                ? self::step('production', 'Selesaikan restock', 'Stok belum mencukupi kebutuhan penuh. Pelanggan memilih menunggu restock.')
                : self::step('sales', 'Tentukan pemenuhan pesanan', 'Stok belum mencukupi kebutuhan penuh. Pilih menunggu restock atau ubah jumlah.');
        }
        if ($order->paid >= $order->confirmation_amount) {
            return $order->type === 'ready'
                ? self::step('sales', 'Sahkan pesanan', 'Lunas dan stok mencukupi.')
                : self::step('sales', 'Sahkan pesanan', 'Kesepakatan dan DP lengkap. Setelah disahkan, Produksi mulai menjadwalkan.');
        }
        if ($order->payments->contains(fn ($payment) => $payment->status === 'pending' && $payment->kind === 'receipt')) {
            return self::step('sales', 'Periksa bukti pembayaran', 'Bukti sudah masuk dan menunggu konfirmasi dana diterima.');
        }

        return self::step('sales', $order->type === 'custom' ? 'Catat pembayaran DP' : 'Catat pembayaran', $order->type === 'custom'
            ? 'Produksi dimulai setelah DP diterima.'
            : 'Ready Stock harus lunas sebelum diteruskan ke Gudang.');
    }

    private static function confirmed(Order $order): array
    {
        if ($order->available_to_ship > 0) {
            if ($order->outstanding > 0) {
                return self::step('sales', 'Catat pelunasan', 'Barang sudah ada di Gudang. Barang baru boleh keluar setelah pesanan lunas.');
            }

            return $order->delivery_method === 'pickup'
                ? self::step('clerk', 'Serahkan barang ke pelanggan', 'Barang sudah ada di Gudang dan pesanan lunas. Lampirkan bukti saat pelanggan mengambil.')
                : self::step('clerk', 'Kirim barang ke pelanggan', 'Barang sudah ada di Gudang dan pesanan lunas. Surat jalan dibuat saat barang berangkat.');
        }
        if ($order->shipments->contains(fn ($shipment) => $shipment->awaiting_receipt)) {
            return $order->delivery_method === 'pickup'
                ? self::step('clerk', 'Lengkapi bukti pengambilan', 'Barang sudah keluar. Lampirkan bukti pelanggan mengambil barang.')
                : self::step('sales', 'Konfirmasi barang diterima', 'Barang sedang dikirim. Catat bukti setelah pelanggan menerimanya.');
        }
        if ($order->lines->every(fn ($line) => $line->delivered >= $line->quantity)) {
            return self::step('sales', 'Catat pelunasan', 'Semua barang sudah diserahkan. Pesanan selesai setelah lunas.');
        }

        return $order->type === 'custom'
            ? self::production($order)
            : self::step('production', 'Selesaikan restock', 'Stok untuk pesanan ini belum tersedia di Gudang.');
    }

    private static function production(Order $order): array
    {
        $works = $order->lines->flatMap(fn ($line) => $line->productionRequest?->workOrders ?? collect());
        if ($works->isEmpty()) {
            return self::step('production', 'Jadwalkan dan terbitkan SPK', 'Pesanan sudah sah dan menunggu jadwal produksi.');
        }
        $open = $works->filter(fn ($work) => $work->received < $work->quantity);
        if ($open->isEmpty()) {
            return self::step('production', 'Terbitkan SPK untuk sisa pesanan', 'Hasil yang sudah diterima belum memenuhi jumlah pesanan.');
        }
        if ($open->contains(fn ($work) => $work->outputHandovers->sum('remaining') > 0)) {
            return self::step('clerk', 'Jemput hasil produksi', 'Hasil sudah lolos QC dan siap dijemput di area Produksi.');
        }
        if ($open->contains(fn ($work) => $work->handover_available > 0)) {
            return self::step('operator', 'Ajukan jemput hasil', 'Hasil sudah lolos QC dan masih berada di area Produksi.');
        }
        if ($open->contains(fn ($work) => $work->pendingQualityCount() > 0)) {
            return self::step('qc', 'Periksa hasil produksi', 'Hasil sudah diajukan Operator dan menunggu pemeriksaan.');
        }
        if ($open->every(fn ($work) => ! $work->hasInitialMaterials())) {
            return self::step('clerk', 'Kirim bahan ke Produksi', 'Produksi dimulai setelah bahan diterima Operator.');
        }

        return self::step('operator', 'Kerjakan produksi', 'Pesanan sedang dikerjakan sesuai SPK.');
    }

    private static function step(?string $role, string $title, string $detail): array
    {
        return ['title' => $title, 'detail' => $detail, 'role' => $role, 'owner' => $role ? self::OWNERS[$role] : null];
    }
}

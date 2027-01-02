<?php

namespace App\Support;

use App\Models\MaterialReturn;
use App\Models\OutputHandover;
use App\Models\PurchaseLine;
use App\Models\User;
use App\Models\WorkOrder;

final class SampleHandoverProof
{
    public static function enabled(): bool
    {
        return SampleQcProof::enabled();
    }

    public static function filename(string $kind, WorkOrder $work): string
    {
        $clean = preg_replace('/[^A-Za-z0-9\-]/', '', $work->number);

        return match ($kind) {
            'pickup' => 'contoh-serah-hasil-'.$clean.'.png',
            default => 'contoh-terima-hasil-'.$clean.'.png',
        };
    }

    public static function forPickupRequest(WorkOrder $work, int $quantity, string $notes, string $senderName): string
    {
        $work->loadMissing(['productionRequest.item', 'stages.submissions', 'outputHandovers']);
        $need = $work->productionRequest;
        $product = $need?->item?->name ?? 'Produk';
        $available = $work->handover_available;
        if ($available <= 0) {
            $submitted = (int) $work->outputHandovers->sum('quantity');
            $available = max(0, $work->final_passed - max($submitted, $work->received));
        }
        $qty = $quantity > 0 ? min($quantity, max(1, $available)) : max(1, $available);
        $cleanNotes = trim($notes) !== '' ? trim($notes) : 'Hasil lolos QC final dikemas rapi di area Produksi, siap dijemput Gudang.';
        $warehouseName = User::where('role', 'clerk')->where('active', true)->orderBy('id')->value('name')
            ?? User::where('role', 'warehouse')->where('active', true)->orderBy('id')->value('name')
            ?? 'Petugas Gudang';

        return ProofSheet::render(
            title: 'SERAH TERIMA HASIL PRODUKSI',
            docNo: 'CONTOH-STH-'.$work->number,
            statusBanner: 'Kesepakatan serah terima Produksi & Gudang · '.Format::qty($qty).' pcs siap dijemput',
            rows: [
                ['Nomor SPK', $work->number.' ('.($need?->type === 'custom' ? 'Custom' : 'Restock').')'],
                ['Nama produk', mb_strimwidth($product, 0, 54, '...')],
                ['Lolos QC final', Format::qty($work->final_passed).' / '.Format::qty($work->quantity).' pcs'],
                ['Jumlah diserahkan & dijemput', Format::qty($qty).' pcs'],
                ['Penyerah (Pihak Produksi)', $senderName],
                ['Penerima / Penjemput (Pihak Gudang)', $warehouseName],
                ['Tanggal kesepakatan', now()->format('d/m/Y H:i').' WIB'],
                ['Lokasi & kondisi kemasan', mb_strimwidth($cleanNotes, 0, 54, '...')],
                ['Status kesepakatan', 'Disepakati bersama Produksi & Gudang untuk penjemputan'],
            ],
            sigBlocks: [
                ['Penyerah Produksi', $senderName],
                ['Penerima / Persetujuan Gudang', $warehouseName],
            ],
            footerNote: 'Bukti simulasi kesepakatan serah terima hasil produksi antara Pihak Produksi dan Pihak Gudang.',
        );
    }

    public static function forWarehouseReceipt(
        WorkOrder $work,
        int $quantity,
        string $notes,
        string $receiverName,
        ?OutputHandover $handover = null
    ): string {
        $work->loadMissing(['productionRequest.item', 'stages.submissions', 'outputHandovers.receipts', 'outputHandovers.creator', 'operator']);
        $need = $work->productionRequest;
        $product = $need?->item?->name ?? 'Produk';
        $sthRem = (int) $work->outputHandovers->sum('remaining');
        $maxRec = $sthRem > 0 ? min($sthRem, max(0, $work->final_passed - $work->received)) : max(0, $work->final_passed - $work->received);
        $qty = $quantity > 0 ? min($quantity, max(1, $maxRec)) : max(1, $maxRec);
        $cleanNotes = trim($notes) !== '' ? trim($notes) : 'Jumlah dan kondisi fisik hasil produksi sesuai surat serah hasil, diterima baik di Gudang.';
        $senderName = $handover?->creator?->name ?? ($work->operator?->name ?? 'Produksi');

        return ProofSheet::render(
            title: 'BUKTI TERIMA FISIK HASIL PRODUKSI',
            docNo: $handover?->number ?? ('CONTOH-TERIMA-'.$work->number),
            statusBanner: 'Kesepakatan Produksi & Gudang · '.Format::qty($qty).' pcs masuk persediaan',
            rows: [
                ['Nomor SPK & surat', $work->number.($handover ? ' · '.$handover->number : '')],
                ['Nama produk', mb_strimwidth($product, 0, 54, '...')],
                ['Jenis alokasi', $need?->type === 'custom' ? 'Custom (alokasi pesanan)' : 'Restock (Ready Stock)'],
                ['Jumlah dijemput & diterima', Format::qty($qty).' pcs'],
                ['Penyerah (Pihak Produksi)', $senderName],
                ['Penerima (Pihak Gudang)', $receiverName],
                ['Tanggal penerimaan', now()->format('d/m/Y H:i').' WIB'],
                ['Pemeriksaan fisik Gudang', mb_strimwidth($cleanNotes, 0, 54, '...')],
            ],
            sigBlocks: [
                ['Penyerah Produksi', $senderName],
                ['Penerima Petugas Gudang', $receiverName],
            ],
            footerNote: 'Bukti simulasi kesepakatan penjemputan dan penerimaan fisik hasil produksi antara Produksi dan Gudang.',
        );
    }

    /** @param array<int, float|string> $quantities Jumlah per kebutuhan bahan SPK. */
    public static function forReturnRequest(WorkOrder $work, array $quantities, string $notes, string $senderName): string
    {
        $work->loadMissing(['productionRequest.item', 'materials.item']);
        $rows = $work->materials->filter(fn ($m) => (float) ($quantities[$m->id] ?? 0) > 0)
            ->map(fn ($m) => [mb_strimwidth($m->item->name, 0, 34, '...'), Format::qty($quantities[$m->id]).' '.$m->item->unit])->values()->all();

        return ProofSheet::render(
            title: 'BUKTI PENGEMBALIAN SISA BAHAN',
            docNo: 'CONTOH-SRB-'.$work->number,
            statusBanner: count($rows).' jenis sisa bahan siap diambil Gudang',
            rows: [
                ['Nomor SPK', $work->number],
                ['Nama produk', mb_strimwidth($work->productionRequest?->item?->name ?? 'Produk', 0, 54, '...')],
                ...$rows,
                ['Penyerah (Pihak Produksi)', $senderName],
                ['Tanggal pengajuan', now()->format('d/m/Y H:i').' WIB'],
                ['Catatan', mb_strimwidth(trim($notes) ?: '—', 0, 54, '...')],
            ],
            sigBlocks: [['Penyerah Produksi', $senderName]],
            footerNote: 'Contoh bukti pengajuan sisa bahan. Ditandatangani Produksi dan menunggu diambil Gudang.',
        );
    }

    /** @param array<int, float|string> $quantities Jumlah per baris surat pengembalian. */
    public static function forReturnReceipt(MaterialReturn $return, array $quantities, string $notes, string $receiverName): string
    {
        $return->loadMissing(['creator', 'workOrder.productionRequest.item', 'lines.requirement.item']);
        $senderName = $return->creator?->name ?? 'Produksi';
        $rows = $return->lines->filter(fn ($line) => (float) ($quantities[$line->id] ?? 0) > 0)
            ->map(fn ($line) => [mb_strimwidth($line->requirement->item->name, 0, 34, '...'), Format::qty($quantities[$line->id]).' '.$line->requirement->item->unit])->values()->all();

        return ProofSheet::render(
            title: 'BUKTI AMBIL SISA BAHAN',
            docNo: $return->number,
            statusBanner: count($rows).' jenis sisa bahan kembali ke stok Gudang',
            rows: [
                ['Nomor SPK', $return->workOrder->number],
                ['Nama produk', mb_strimwidth($return->workOrder->productionRequest?->item?->name ?? 'Produk', 0, 54, '...')],
                ...$rows,
                ['Penyerah (Pihak Produksi)', $senderName],
                ['Pengambil (Pihak Gudang)', $receiverName],
                ['Tanggal pengambilan', now()->format('d/m/Y H:i').' WIB'],
                ['Catatan', mb_strimwidth(trim($notes) ?: '—', 0, 54, '...')],
            ],
            sigBlocks: [
                ['Penyerah Produksi', $senderName],
                ['Pengambil Petugas Gudang', $receiverName],
            ],
            footerNote: 'Contoh bukti pengambilan sisa bahan dari Produksi oleh Gudang.',
        );
    }

    public static function forPurchaseReceipt(PurchaseLine $line, float $accepted, float $rejected, string $receiverName): string
    {
        $line->loadMissing(['purchaseOrder.supplier', 'item']);
        $supplier = $line->purchaseOrder->supplier->name;
        $unit = $line->item->unit;

        return ProofSheet::render(
            title: 'BUKTI TERIMA PEMBELIAN',
            docNo: $line->purchaseOrder->number,
            statusBanner: Format::qty($accepted).' '.$unit.' lolos pemeriksaan dan masuk stok Gudang',
            rows: [
                ['Nomor PO', $line->purchaseOrder->number],
                ['Supplier', mb_strimwidth($supplier, 0, 54, '...')],
                ['Bahan', mb_strimwidth($line->item->name, 0, 54, '...')],
                ['Jumlah datang', Format::qty($accepted + $rejected).' '.$unit],
                ['Lolos pemeriksaan', Format::qty($accepted).' '.$unit, 'green'],
                ['Ditolak', Format::qty($rejected).' '.$unit, $rejected > 0 ? 'red' : ''],
                ['Penerima (Pihak Gudang)', $receiverName],
                ['Tanggal penerimaan', now()->format('d/m/Y H:i').' WIB'],
            ],
            sigBlocks: [
                ['Pengirim Supplier', $supplier],
                ['Penerima Petugas Gudang', $receiverName],
            ],
            footerNote: 'Contoh bukti penerimaan barang pembelian dari supplier.',
        );
    }
}

<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Item;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use App\Models\QcInspection;
use App\Models\StockMovement;
use App\Models\WorkOrder;
use App\Support\Access;
use App\Support\Format;

class Reports
{
    public static function data(string $module, string $from, string $to, ?string $type = null): array
    {
        abort_unless(in_array($module, Access::reportModules(auth()->user()->role), true), 403);
        $start = $from.' 00:00:00';
        $end = $to.' 23:59:59';
        if ($module === 'sales') {
            $showMargin = auth()->user()->can('reports.all');
            $relations = ['payments', 'lines'];
            if ($showMargin) {
                $relations = array_merge($relations, [
                    'lines.item.bom.material',
                    'lines.productionRequest.workOrders.materials.item',
                    'referenceProduct.bom.material',
                ]);
            }
            $orders = Order::with($relations)->whereIn('status', ['confirmed', 'completed'])
                ->when($type, fn ($q) => $q->where('type', $type))->whereBetween('confirmed_at', [$start, $end])->get();
            $payments = Payment::where('status', 'verified')->whereBetween('verified_at', [$start, $end])
                ->when($type, fn ($q) => $q->whereHas('order', fn ($o) => $o->where('type', $type)))->get();

            $columns = ['Dokumen', 'Jenis', 'Tanggal pengesahan', 'Total tagihan (Rp)', 'Diterima saat ini (Rp)', 'Sisa (Rp)', 'Dipesan (pcs)', 'Keluar (pcs)', 'Subtotal produk (Rp)', 'Ongkir (Rp)', 'Metode'];
            if ($showMargin) {
                $columns[] = 'Estimasi HPP (Rp)';
                $columns[] = 'Proyeksi margin (Rp)';
            }

            $totalHpp = 0;
            $rows = $orders->map(function ($o) use ($showMargin, &$totalHpp) {
                $row = [$o->number, $o->type === 'custom' ? 'Custom' : 'Ready Stock', $o->confirmed_at->format('d/m/Y'), $o->total,
                    $o->paid, $o->outstanding, $o->lines->sum('quantity'), $o->lines->sum('delivered'), $o->subtotal_produk, $o->ongkos_kirim, $o->delivery_label];
                if ($showMargin) {
                    $hpp = (int) $o->lines->sum(function ($line) use ($o) {
                        if ($o->type === 'custom') {
                            $workCost = $line->productionRequest?->workOrders?->sum('estimated_material_cost') ?? 0;
                            if ($workCost > 0) {
                                return $workCost;
                            }

                            return (int) (($o->referenceProduct?->estimated_hpp ?? 0) * $line->quantity);
                        }

                        return (int) (($line->item?->estimated_hpp ?? 0) * $line->quantity);
                    });
                    $totalHpp += $hpp;
                    $row[] = $hpp;
                    $row[] = $o->subtotal_produk - $hpp;
                }

                return $row;
            });

            $summary = ['Pesanan sah' => $orders->count(), 'Tagihan sah' => Format::money($orders->sum('total')),
                'Penerimaan periode' => Format::money($payments->sum(fn ($p) => $p->kind === 'refund' ? -$p->amount : $p->amount)),
                'Sisa tagihan' => Format::money($orders->sum('outstanding'))];
            if ($showMargin) {
                $summary['Estimasi HPP periode'] = Format::money($totalHpp);
                $summary['Proyeksi margin kotor'] = Format::money($orders->sum('subtotal_produk') - $totalHpp);
            }

            return ['columns' => $columns, 'rows' => $rows, 'summary' => $summary,
                'basis' => 'Total tagihan memuat subtotal produk dan ongkir. Penerimaan bersih mengikuti tanggal konfirmasi dana. Estimasi HPP memakai biaya standar bahan pada BOM/SPK untuk peran berizin.'];
        }
        if ($module === 'payments') {
            $payments = Payment::with('order')->where('status', 'verified')->whereBetween('verified_at', [$start, $end])
                ->when($type, fn ($q) => $q->whereHas('order', fn ($o) => $o->where('type', $type)))->orderBy('verified_at')->get();
            $open = Order::with('payments')->whereIn('status', ['confirmed', 'revision'])
                ->when($type, fn ($q) => $q->where('type', $type))->get()->filter(fn ($o) => $o->outstanding > 0);

            return ['columns' => ['Pesanan', 'Jenis pesanan', 'Tanggal konfirmasi', 'Jenis pembayaran', 'Nominal (Rp)'],
                'rows' => $payments->map(fn ($p) => [$p->order->number, $p->order->type === 'custom' ? 'Custom' : 'Ready Stock',
                    $p->verified_at?->format('d/m/Y H:i'), $p->kind === 'refund' ? 'Refund' : 'Penerimaan', $p->amount]),
                'summary' => ['Pembayaran masuk' => Format::money($payments->where('kind', 'receipt')->sum('amount')),
                    'Refund' => Format::money($payments->where('kind', 'refund')->sum('amount')),
                    'Piutang berjalan' => Format::money($open->sum('outstanding')), 'Pesanan berpiutang' => $open->count()],
                'basis' => 'Penerimaan dan refund memakai tanggal konfirmasi yang tercatat, termasuk verifikasi historis. Piutang menghitung posisi seluruh pesanan sah berjalan saat ini sesuai jenis yang dipilih.'];
        }
        if ($module === 'production') {
            $works = WorkOrder::with(['productionRequest', 'stages.submissions'])->whereBetween('created_at', [$start, $end])->get();
            $inspections = QcInspection::whereBetween('created_at', [$start, $end])->get();

            return ['columns' => ['SPK', 'Sumber', 'Tenggat', 'Target', 'Lolos final unik', 'Diterima Gudang', 'Sisa target', 'Status'],
                'rows' => $works->map(fn ($w) => [$w->number, ucfirst($w->productionRequest->type), $w->due_date->format('d/m/Y'), $w->quantity,
                    $w->final_passed, $w->received, max(0, $w->quantity - $w->received),
                    $w->status !== 'closed' && $w->received < $w->quantity && $w->due_date->lt(today()) ? 'Terlambat · '.$w->label : $w->label]),
                'summary' => ['SPK aktif' => $works->where('status', '!=', 'closed')->count(), 'SPK selesai' => $works->where('status', 'closed')->count(),
                    'Diterima Gudang' => $works->sum('received').' pcs', 'Temuan gagal QC' => $inspections->sum('failed').' unit diperiksa'],
                'basis' => 'Daftar SPK mengikuti tanggal terbit. Temuan gagal mengikuti tanggal pemeriksaan dan dapat mencakup pemeriksaan ulang unit yang sama.'];
        }
        if ($module === 'inventory') {
            $items = Item::where('kind', '!=', 'custom')->orderBy('name')->get();

            return ['columns' => ['Kode', 'Item', 'Satuan', 'Fisik layak', 'Alokasi', 'Tersedia', 'Minimum', 'Target', 'Status'],
                'rows' => $items->map(fn ($item) => [$item->code, $item->name, $item->unit, $item->stock, $item->reserved, $item->available, $item->minimum,
                    $item->target, Item::STOCK_LABELS[$item->stock_state]]),
                'summary' => ['Item dipantau' => $items->count(), 'Habis atau stok rendah' => $items->filter(fn ($item) => in_array($item->stock_state, ['empty', 'low']))->count()],
                'basis' => 'Saldo dan stok minimum adalah posisi saat laporan dibuka. Barang Custom dipantau melalui pesanan asal.'];
        }
        if ($module === 'procurement') {
            $orders = PurchaseOrder::with(['supplier', 'lines.item', 'lines.receipts'])->whereBetween('created_at', [$start, $end])->orderBy('id')->get();

            return ['columns' => ['Dokumen', 'Supplier', 'Tanggal pengajuan', 'Nilai PO (Rp)', 'Status', 'Diterima layak', 'Ditolak dan diretur'],
                'rows' => $orders->map(fn ($po) => [$po->number, $po->supplier->name, $po->created_at->format('d/m/Y'), $po->total, $po->label,
                    $po->lines->map(fn ($line) => $line->item->name.' '.Format::qty($line->accepted).' '.$line->item->unit)->join('; '),
                    $po->lines->map(fn ($line) => $line->item->name.' '.Format::qty($line->receipts->sum('rejected')).' ditolak / '.Format::qty($line->receipts->sum('returned')).' retur')->join('; ')]),
                'summary' => ['Dokumen' => $orders->count(), 'Menunggu keputusan' => $orders->whereIn('status', PurchaseOrder::AWAITING_APPROVAL)->count(),
                    'Penerimaan masih terbuka' => $orders->whereIn('status', ['ordered', 'partial'])->count()],
                'basis' => 'Daftar pengadaan memakai tanggal pengajuan. Status, penerimaan, dan retur adalah posisi saat laporan dibuka.'];
        }
        $movements = StockMovement::with('item')->whereBetween('created_at', [$start, $end])->orderBy('id')->get();

        return ['columns' => ['Tanggal', 'Kode item', 'Nama', 'Jenis mutasi', 'Referensi', 'Jumlah', 'Saldo setelah'],
            'rows' => $movements->map(fn ($m) => [$m->created_at->format('d/m/Y H:i'), $m->item->code, $m->item->name, $m->type, $m->reference, $m->quantity, $m->balance_after]),
            'summary' => ['Mutasi tercatat' => $movements->count(), 'Penerimaan' => $movements->where('quantity', '>', 0)->count().' mutasi', 'Pengeluaran' => $movements->where('quantity', '<', 0)->count().' mutasi'],
            'basis' => 'Berdasarkan waktu konfirmasi mutasi fisik. Jumlah antar satuan berbeda tidak dijumlahkan. Reservasi bukan mutasi fisik.'];
    }
}

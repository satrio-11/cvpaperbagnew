<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\QcInspection;
use App\Models\StockMovement;
use App\Models\WorkOrder;
use App\Support\Format;

class Reports
{
    public static function data(string $module, string $from, string $to): array
    {
        $role = auth()->user()->role;
        abort_unless(in_array($module, match ($role) {
            'leader' => ['sales', 'production', 'warehouse'],'sales' => ['sales'],'production' => ['production'],'warehouse' => ['warehouse'],default => []
        }), 403);
        $start = $from.' 00:00:00';
        $end = $to.' 23:59:59';
        if ($module === 'sales') {
            $orders = Order::with('payments')->whereIn('status', ['confirmed', 'completed'])->whereBetween('confirmed_at', [$start, $end])->get();
            $payments = Payment::where('status', 'verified')->whereBetween('verified_at', [$start, $end])->get();

            return ['columns' => ['Dokumen', 'Jenis', 'Tanggal pengesahan', 'Nilai sah (Rp)', 'Diterima saat ini (Rp)', 'Sisa (Rp)'],
                'rows' => $orders->map(fn ($o) => [$o->number, $o->type === 'custom' ? 'Custom' : 'Ready Stock', $o->confirmed_at->format('d/m/Y'), $o->total, $o->paid, $o->outstanding]),
                'summary' => ['Penjualan sah' => Format::money($orders->sum('total')), 'Penerimaan periode' => Format::money($payments->sum(fn ($p) => $p->kind === 'refund' ? -$p->amount : $p->amount)), 'Tagihan saat ini' => Format::money($orders->sum('outstanding'))],
                'basis' => 'Penjualan berdasarkan tanggal pengesahan; penerimaan berdasarkan tanggal verifikasi. Saldo tagihan adalah posisi saat laporan dibuka.'];
        }
        if ($module === 'production') {
            $works = WorkOrder::with(['productionRequest', 'stages.submissions'])->whereBetween('created_at', [$start, $end])->get();
            $inspections = QcInspection::whereBetween('created_at', [$start, $end])->get();

            return ['columns' => ['SPK', 'Sumber', 'Tanggal terbit', 'Target', 'Lolos final unik', 'Diterima Gudang', 'Status'],
                'rows' => $works->map(fn ($w) => [$w->number, $w->productionRequest->type, $w->created_at->format('d/m/Y'), $w->quantity, $w->final_passed, $w->received, $w->label]),
                'summary' => ['SPK diterbitkan' => $works->count(), 'Hasil baik final' => $works->sum('final_passed').' pcs', 'Temuan gagal QC' => $inspections->sum('failed').' pemeriksaan'],
                'basis' => 'SPK berdasarkan tanggal terbit; hasil produksi adalah lolos tahap final saat ini. Temuan gagal memakai tanggal pemeriksaan, termasuk pemeriksaan ulang.'];
        }
        $movements = StockMovement::with('item')->whereBetween('created_at', [$start, $end])->orderBy('id')->get();

        return ['columns' => ['Tanggal', 'Kode item', 'Nama', 'Jenis mutasi', 'Referensi', 'Jumlah', 'Saldo setelah'],
            'rows' => $movements->map(fn ($m) => [$m->created_at->format('d/m/Y H:i'), $m->item->code, $m->item->name, $m->type, $m->reference, $m->quantity, $m->balance_after]),
            'summary' => ['Mutasi tercatat' => $movements->count(), 'Penerimaan' => $movements->where('quantity', '>', 0)->count().' mutasi', 'Pengeluaran' => $movements->where('quantity', '<', 0)->count().' mutasi'],
            'basis' => 'Berdasarkan waktu konfirmasi mutasi fisik. Jumlah antar satuan berbeda tidak dijumlahkan. Reservasi bukan mutasi fisik.'];
    }
}

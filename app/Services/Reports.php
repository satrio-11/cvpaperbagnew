<?php

namespace App\Services;

use App\Models\AuditEvent;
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
            $orders = Order::with(['payments', 'lines'])->whereIn('status', ['confirmed', 'completed'])
                ->when($type, fn ($q) => $q->where('type', $type))->whereBetween('confirmed_at', [$start, $end])->orderByDesc('confirmed_at')->get();
            $payments = Payment::where('status', 'verified')->where('kind', 'receipt')->whereBetween('verified_at', [$start, $end])
                ->when($type, fn ($q) => $q->whereHas('order', fn ($o) => $o->where('type', $type)))->get();
            $open = Order::with('payments')->whereIn('status', ['confirmed', 'revision'])
                ->when($type, fn ($q) => $q->where('type', $type))->get()->filter(fn ($o) => $o->outstanding > 0);

            return [
                'columns' => ['Dokumen', 'Pelanggan', 'Jenis', 'Tanggal', 'Total tagihan', 'Dibayar', 'Sisa', 'Keluar'],
                'money_cols' => [4, 5, 6],
                'right_cols' => [4, 5, 6, 7],
                'rows' => $orders->map(fn ($o) => [
                    $o->number,
                    $o->customer_name,
                    $o->type === 'custom' ? 'Custom' : 'Ready Stock',
                    $o->confirmed_at->translatedFormat('d M Y'),
                    $o->total,
                    $o->paid,
                    $o->outstanding,
                    (int) $o->lines->sum('delivered'),
                ]),
                'summary' => [
                    'Jumlah pesanan' => $orders->count(),
                    'Total tagihan' => Format::money($orders->sum('total')),
                    'Pembayaran diterima' => Format::money($payments->sum('amount')),
                    'Sisa pembayaran' => Format::money($open->sum('outstanding')),
                ],
                'basis' => 'Jumlah pesanan & total tagihan memakai tanggal pengesahan pesanan pada periode ini. Pembayaran diterima mengikuti tanggal konfirmasi dana masuk pada periode ini. Sisa pembayaran menghitung kewajiban aktual seluruh pesanan sah berjalan (tidak dihitung dari selisih total periode).',
            ];
        }
        if ($module === 'payments') {
            $payments = Payment::with('order')->where('status', 'verified')->whereBetween('verified_at', [$start, $end])
                ->when($type, fn ($q) => $q->whereHas('order', fn ($o) => $o->where('type', $type)))->orderBy('verified_at')->get();
            $open = Order::with('payments')->whereIn('status', ['confirmed', 'revision'])
                ->when($type, fn ($q) => $q->where('type', $type))->get()->filter(fn ($o) => $o->outstanding > 0);
            $received = (int) $payments->where('kind', 'receipt')->sum('amount');
            $refunded = (int) $payments->where('kind', 'refund')->sum('amount');

            return [
                'columns' => ['Pesanan', 'Pelanggan', 'Jenis pesanan', 'Tanggal konfirmasi', 'Jenis transaksi', 'Nominal'],
                'money_cols' => [5],
                'right_cols' => [5],
                'rows' => $payments->map(fn ($p) => [
                    $p->order->number,
                    $p->order->customer_name,
                    $p->order->type === 'custom' ? 'Custom' : 'Ready Stock',
                    $p->verified_at?->translatedFormat('d M Y H:i') ?? '—',
                    $p->kind === 'refund' ? 'Pengembalian dana' : 'Pembayaran diterima',
                    $p->amount,
                ]),
                'summary' => [
                    'Pembayaran diterima' => Format::money($received),
                    'Pengembalian dana' => Format::money($refunded),
                    'Penerimaan bersih' => Format::money($received - $refunded),
                    'Sisa pembayaran' => Format::money($open->sum('outstanding')),
                ],
                'basis' => 'Pembayaran diterima, pengembalian dana, dan penerimaan bersih memakai tanggal konfirmasi dana pada periode ini. Sisa pembayaran menghitung kewajiban aktual seluruh pesanan sah berjalan saat laporan dibuka.',
            ];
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
        if ($module === 'efficiency') {
            $works = WorkOrder::with(['productionRequest.item', 'stages.submissions', 'materials.item'])
                ->whereBetween('created_at', [$start, $end])->orderBy('id')->get();
            $closeEvents = AuditEvent::where('subject_type', 'work')->where('action', 'SPK ditutup')
                ->whereIn('subject_id', $works->where('status', 'closed')->pluck('id'))
                ->get()->keyBy('subject_id');

            $totalInitialPassed = 0;
            $totalInitialChecked = 0;
            $totalRework = 0;
            $totalScrap = 0;
            $totalStd = 0.0;
            $totalConsumed = 0.0;
            $totalWaste = 0.0;
            $totalTransitLoss = 0.0;
            $closedOnTime = 0;
            $closedLate = 0;

            $rows = $works->map(function (WorkOrder $w) use (
                $closeEvents, &$totalInitialPassed, &$totalInitialChecked, &$totalRework, &$totalScrap,
                &$totalStd, &$totalConsumed, &$totalWaste, &$totalTransitLoss, &$closedOnTime, &$closedLate
            ) {
                $subs = $w->stages->where('requires_qc', true)->flatMap->submissions;
                $initialSubs = $subs->whereNull('parent_id');
                $initialPassed = (int) $initialSubs->sum('passed');
                $initialFailed = (int) $initialSubs->sum('failed');
                $initialChecked = $initialPassed + $initialFailed;
                $reworkQty = (int) $subs->whereNotNull('parent_id')->sum('quantity');
                $scrapQty = (int) $w->scrapped;

                $totalInitialPassed += $initialPassed;
                $totalInitialChecked += $initialChecked;
                $totalRework += $reworkQty;
                $totalScrap += $scrapQty;

                $fpyText = $initialChecked > 0 ? number_format($initialPassed / $initialChecked * 100, 1, ',', '.').'% ('.$initialPassed.'/'.$initialChecked.')' : '-';
                $reworkBase = $initialChecked > 0 ? $initialChecked : max(0, (int) $w->quantity);
                $reworkPct = $reworkBase > 0 ? number_format($reworkQty / $reworkBase * 100, 1, ',', '.').'%' : '0%';

                $stdParts = [];
                $actualParts = [];
                $diffParts = [];
                foreach ($w->materials as $m) {
                    $std = (float) ($m->standard_quantity ?? $m->initial);
                    $consumed = (float) $m->consumed;
                    $waste = (float) $m->waste;
                    $transitLoss = (float) $m->transit_loss;
                    $actual = round($consumed + $waste + $transitLoss, 3);
                    $diff = round($actual - $std, 3);

                    $totalStd += $std;
                    $totalConsumed += $consumed;
                    $totalWaste += $waste;
                    $totalTransitLoss += $transitLoss;

                    $unit = $m->item->unit;
                    $stdParts[] = $m->item->name.': '.Format::qty($std).' '.$unit;
                    $actualParts[] = $m->item->name.': '.Format::qty($consumed).' pakai + '.Format::qty($waste).' waste + '.Format::qty($transitLoss).' transit '.$unit;
                    $diffParts[] = $m->item->name.': '.($diff > 0 ? '+' : '').Format::qty($diff).' '.$unit;
                }

                if ($w->status === 'closed') {
                    $closedAt = $closeEvents->get($w->id)?->created_at ?? $w->updated_at;
                    $onTime = $closedAt->lte($w->due_date->copy()->endOfDay());
                    if ($onTime) {
                        $closedOnTime++;
                    } else {
                        $closedLate++;
                    }
                    $scheduleText = $onTime ? 'Tepat waktu' : 'Terlambat selesai';
                } elseif ($w->due_date->lt(today())) {
                    $scheduleText = 'Terlambat (aktif)';
                } else {
                    $scheduleText = 'Aktif · sesuai tenggat';
                }

                return [
                    $w->number,
                    ucfirst($w->productionRequest->type),
                    $w->label,
                    $fpyText,
                    $reworkQty.' pcs ('.$reworkPct.')',
                    $scrapQty.' pcs',
                    implode('; ', $stdParts) ?: '-',
                    implode('; ', $actualParts) ?: '-',
                    implode('; ', $diffParts) ?: '-',
                    $scheduleText,
                ];
            });

            $fpySummary = $totalInitialChecked > 0 ? number_format($totalInitialPassed / $totalInitialChecked * 100, 1, ',', '.').'%' : '-';
            $reworkSummaryPct = $totalInitialChecked > 0 ? number_format($totalRework / $totalInitialChecked * 100, 1, ',', '.').'%' : '0%';
            $closedTotal = $closedOnTime + $closedLate;
            $onTimeSummary = $closedTotal > 0 ? number_format($closedOnTime / $closedTotal * 100, 1, ',', '.').'% ('.$closedOnTime.'/'.$closedTotal.')' : 'Belum ada SPK tutup';
            $totalActual = round($totalConsumed + $totalWaste + $totalTransitLoss, 3);

            return [
                'columns' => ['SPK', 'Sumber', 'Status', 'First-Pass QC', 'Rework', 'Rusak permanen', 'Standar BOM', 'Terpakai + Waste + Transit', 'Selisih vs Standar', 'Ketepatan jadwal'],
                'rows' => $rows,
                'summary' => [
                    'First-Pass Yield QC' => $fpySummary,
                    'Rework & rusak permanen' => $totalRework.' rework ('.$reworkSummaryPct.') · '.$totalScrap.' rusak',
                    'Ketepatan jadwal tutup' => $onTimeSummary,
                    'Standar vs aktual bahan' => Format::qty($totalActual).' / '.Format::qty(round($totalStd, 3)),
                    'Rincian pakai / waste / transit' => Format::qty(round($totalConsumed, 3)).' / '.Format::qty(round($totalWaste, 3)).' / '.Format::qty(round($totalTransitLoss, 3)),
                    'SPK dianalisis' => $works->count().' SPK ('.$closedLate.' terlambat)',
                ],
                'basis' => 'First-Pass Yield dihitung dari pemeriksaan QC pengajuan awal tanpa rework (lolos / total diperiksa). Rasio rework dibandingkan terhadap total diperiksa awal. Efisiensi bahan membandingkan standar BOM terhadap realisasi terpakai + waste + kehilangan transit (transit_loss). Ketepatan jadwal menilai SPK berstatus selesai terhadap tanggal due_date.',
            ];
        }
        if ($module === 'inventory') {
            $items = Item::whereNotIn('kind', ['custom', 'bom_template'])->orderBy('name')->get();

            return [
                'columns' => ['Item', 'Satuan', 'Fisik', 'Alokasi', 'Tersedia', 'Min.', 'Target', 'Status'],
                'right_cols' => [2, 3, 4, 5, 6],
                'rows' => $items->map(fn ($item) => [
                    $item->code.' · '.$item->name,
                    $item->unit,
                    Format::qty($item->stock),
                    Format::qty($item->reserved),
                    Format::qty($item->available),
                    Format::qty($item->minimum),
                    Format::qty($item->target),
                    Item::STOCK_LABELS[$item->stock_state],
                ]),
                'summary' => [
                    'Item dipantau' => $items->count(),
                    'Habis / stok rendah' => $items->filter(fn ($item) => in_array($item->stock_state, ['empty', 'low']))->count(),
                ],
                'basis' => 'Saldo dan stok minimum adalah posisi saat laporan dibuka. Barang Custom dipantau melalui pesanan asal.',
            ];
        }
        if ($module === 'procurement') {
            $orders = PurchaseOrder::with(['supplier', 'lines.item', 'lines.receipts'])->whereBetween('created_at', [$start, $end])->orderBy('id')->get();
            $canFinancial = auth()->user()->can('purchase.financial');
            $columns = $canFinancial
                ? ['Dokumen', 'Supplier', 'Tanggal', 'Nilai PO', 'Status', 'Diterima', 'Ditolak / Retur']
                : ['Dokumen', 'Supplier', 'Tanggal', 'Status', 'Diterima', 'Ditolak / Retur'];

            return [
                'columns' => $columns,
                'money_cols' => $canFinancial ? [3] : [],
                'right_cols' => $canFinancial ? [3] : [],
                'rows' => $orders->map(function ($po) use ($canFinancial) {
                    $acceptedText = $po->lines->map(fn ($line) => Format::qty($line->accepted).' '.$line->item->unit)->join('; ');
                    $rejectedText = $po->lines->map(function ($line) {
                        $rej = (float) $line->receipts->sum('rejected');
                        $ret = (float) $line->receipts->sum('returned');

                        return Format::qty($rej).' tolak / '.Format::qty($ret).' retur';
                    })->join('; ');

                    $row = [$po->number, $po->supplier->name, $po->created_at->translatedFormat('d M Y')];
                    if ($canFinancial) {
                        $row[] = $po->total;
                    }
                    $row[] = $po->label;
                    $row[] = $acceptedText ?: '—';
                    $row[] = $rejectedText ?: '—';

                    return $row;
                }),
                'summary' => [
                    'Dokumen' => $orders->count(),
                    'Menunggu keputusan' => $orders->whereIn('status', PurchaseOrder::AWAITING_APPROVAL)->count(),
                    'Penerimaan terbuka' => $orders->whereIn('status', ['ordered', 'partial'])->count(),
                ],
                'basis' => 'Daftar pengadaan memakai tanggal pengajuan. Status, penerimaan, dan retur adalah posisi saat laporan dibuka.',
            ];
        }
        $movements = StockMovement::with('item')->whereBetween('created_at', [$start, $end])->orderBy('id')->get();

        return [
            'columns' => ['Tanggal', 'Item', 'Jenis mutasi', 'Referensi', 'Jumlah', 'Saldo'],
            'right_cols' => [4, 5],
            'rows' => $movements->map(fn ($m) => [
                $m->created_at->translatedFormat('d M Y H:i'),
                $m->item->code.' · '.$m->item->name,
                $m->type,
                $m->reference,
                Format::qty($m->quantity),
                Format::qty($m->balance_after),
            ]),
            'summary' => [
                'Mutasi tercatat' => $movements->count(),
                'Penerimaan' => $movements->where('quantity', '>', 0)->count().' mutasi',
                'Pengeluaran' => $movements->where('quantity', '<', 0)->count().' mutasi',
            ],
            'basis' => 'Berdasarkan waktu konfirmasi mutasi fisik. Jumlah antar satuan berbeda tidak dijumlahkan. Reservasi bukan mutasi fisik.',
        ];
    }
}

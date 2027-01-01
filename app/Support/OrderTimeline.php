<?php

namespace App\Support;

use App\Models\Order;
use App\Models\ProductionRequest;
use App\Models\ScheduleSlot;
use App\Models\User;

class OrderTimeline
{
    public static function forProduction(ProductionRequest $need, ?ScheduleSlot $slot = null): array
    {
        $order = $need->orderLine?->order;
        $works = $need->workOrders;
        $targetTotal = (int) $need->quantity;
        $plannedTotal = (int) $works->sum('quantity');
        $finalPassed = (int) $works->sum('final_passed');
        $submitted = (int) $works->sum(fn ($w) => $w->outputHandovers->sum('quantity'));
        $received = (int) $works->sum('received');
        $pendingQc = (int) $works->sum(fn ($w) => $w->pendingQualityCount());
        $rework = (int) $works->sum(fn ($w) => $w->activeReworkCount());
        $scrapProposed = (int) $works->sum(fn ($w) => $w->scrapProposedCount());
        $unplannedReplacement = (int) $works->sum(fn ($w) => $w->unplanned_replacement);
        $readyForHandover = $works->isNotEmpty()
            && $finalPassed >= $targetTotal
            && $targetTotal > 0
            && $pendingQc === 0
            && $rework === 0
            && $scrapProposed === 0
            && $unplannedReplacement === 0
            && $works->contains(fn ($w) => $w->isReadyForOutputHandover() && $w->final_passed > $w->received);
        $anyStarted = $works->contains(fn ($w) => $w->stages->contains(fn ($s) => $s->started_at !== null));
        $materialsReady = $works->isNotEmpty() && $works->every(fn ($w) => $w->hasInitialMaterials());
        $orderReady = ! $order || $order->status === 'confirmed';

        $slot ??= $order
            ? ScheduleSlot::where('order_id', $order->id)->where('order_version', $order->version)->where('status', 'confirmed')->latest('id')->first()
            : ScheduleSlot::where('production_request_id', $need->id)->where('status', 'confirmed')->latest('id')->first();

        $s1 = [
            'key' => 'spk',
            'label' => '1. Jadwal & SPK',
            'state' => match (true) {
                $works->isNotEmpty() && $need->remaining === 0 => 'done',
                $order?->status === 'revision' => 'blocked',
                default => $orderReady || $slot || $works->isNotEmpty() ? 'active' : 'waiting',
            },
            'detail' => match (true) {
                $works->isNotEmpty() => $works->count().' SPK · '.Format::qty($plannedTotal).'/'.Format::qty($targetTotal).' pcs',
                $order?->status === 'revision' => 'Menunggu tinjauan revisi',
                $slot !== null => 'Siap terbitkan SPK · '.$slot->start_date->format('d/m').'–'.$slot->end_date->format('d/m/Y'),
                $orderReady => 'Menunggu penjadwalan',
                default => 'Menunggu kesiapan pesanan',
            },
            'time' => ($works->min('created_at') ?? $slot?->updated_at ?? $need->created_at)?->format('d/m H:i'),
        ];

        $s2 = [
            'key' => 'materials',
            'label' => '2. Bahan',
            'state' => $works->isEmpty() ? 'waiting' : ($materialsReady ? 'done' : 'active'),
            'detail' => $works->isEmpty()
                ? 'Menunggu SPK'
                : ($materialsReady ? 'Bahan siap & diterima Produksi' : 'Menunggu penyerahan bahan'),
            'time' => null,
        ];

        $s3 = [
            'key' => 'production',
            'label' => '3. Produksi',
            'state' => $finalPassed >= $targetTotal && $targetTotal > 0 ? 'done'
                : ($anyStarted ? 'active' : ($materialsReady ? 'waiting' : 'waiting')),
            'detail' => $works->isEmpty()
                ? 'Belum mulai produksi'
                : ($finalPassed > 0
                    ? Format::qty($finalPassed).'/'.Format::qty($targetTotal).' pcs lolos final'
                    : ($anyStarted ? 'Dalam produksi' : ($materialsReady ? 'Siap produksi' : 'Menunggu bahan'))),
            'time' => null,
        ];

        $s4 = [
            'key' => 'qc',
            'label' => '4. Pemeriksaan QC',
            'state' => $finalPassed >= $targetTotal && $targetTotal > 0 && $pendingQc === 0 && $rework === 0 && $scrapProposed === 0 && $unplannedReplacement === 0 ? 'done'
                : (($rework > 0 || $scrapProposed > 0 || $unplannedReplacement > 0) ? 'blocked' : ($pendingQc > 0 ? 'active' : 'waiting')),
            'detail' => match (true) {
                $works->isEmpty() => 'Menunggu produksi',
                $rework > 0 => Format::qty($rework).' pcs perlu perbaikan',
                $scrapProposed > 0 => Format::qty($scrapProposed).' pcs usulan rusak permanen',
                $unplannedReplacement > 0 => Format::qty($unplannedReplacement).' pcs perlu produksi pengganti',
                $pendingQc > 0 => Format::qty($pendingQc).' pcs antrean QC',
                $finalPassed >= $targetTotal && $targetTotal > 0 => Format::qty($finalPassed).'/'.Format::qty($targetTotal).' pcs lolos final',
                default => 'Belum ada antrean QC',
            },
            'time' => null,
        ];

        $s5 = [
            'key' => 'handover',
            'label' => '5. Serah ke Gudang',
            'state' => $received >= $targetTotal && $targetTotal > 0 ? 'done'
                : (($submitted > $received || $readyForHandover) ? 'active' : 'waiting'),
            'detail' => match (true) {
                $works->isEmpty() => 'Menunggu hasil QC akhir',
                $received >= $targetTotal && $targetTotal > 0 => Format::qty($received).'/'.Format::qty($targetTotal).' pcs diterima Gudang',
                $submitted > $received => 'Jemput diajukan · Menunggu Gudang jemput ('.Format::qty($received).'/'.Format::qty($targetTotal).' pcs)',
                $readyForHandover => 'Di area Produksi · Ajukan jemput',
                $finalPassed > 0 => 'Menunggu target lengkap ('.Format::qty($finalPassed).'/'.Format::qty($targetTotal).' pcs)',
                default => 'Belum ada serah hasil',
            },
            'time' => null,
        ];

        return [$s1, $s2, $s3, $s4, $s5];
    }

    public static function forOrder(Order $order, User $viewer): array
    {
        $isCustom = $order->type === 'custom';
        $showFinancial = $viewer->can('sales.private');
        $works = $order->lines->flatMap(fn ($l) => $l->productionRequest?->workOrders ?? collect())->values();
        $orderedQty = (int) $order->lines->sum('quantity');
        $deliveredQty = (int) $order->lines->sum('delivered');
        if (! $isCustom) {
            $reservedQty = (int) $order->lines->sum(fn ($l) => $l->reservation?->quantity ?? 0);
            $hasShortage = $order->status === 'draft' && $order->lines->contains(fn ($l) => $l->item->available < $l->quantity);
            $pendingReceipts = $order->shipments->filter->awaiting_receipt->count();

            $rsStep1 = [
                'key' => 'created',
                'label' => '1. Pesanan dibuat',
                'state' => $order->status === 'cancelled' && ! $order->confirmed_at ? 'blocked' : 'done',
                'detail' => $orderedQty.' pcs · '.$order->delivery_label,
                'time' => $order->created_at?->format('d/m H:i'),
            ];

            if ($showFinancial) {
                $paidDone = $order->outstanding === 0 && $order->total > 0;
                $payState = $order->status === 'cancelled' ? 'blocked' : ($paidDone ? 'done' : 'active');
                $payDetail = $paidDone ? 'Lunas' : $order->payment_label.' · Sisa '.Format::money($order->outstanding);
            } else {
                $payState = $order->confirmed_at ? 'done' : 'waiting';
                $payDetail = $order->confirmed_at ? ($order->outstanding === 0 ? 'Lunas' : 'Menunggu pelunasan') : 'Menunggu pembayaran';
            }
            $rsStep2 = [
                'key' => 'payment',
                'label' => '2. Pembayaran',
                'state' => $payState,
                'detail' => $payDetail,
                'time' => $order->payments->where('status', 'verified')->where('kind', 'receipt')->last()?->verified_at?->format('d/m H:i'),
            ];

            $prepState = $order->status === 'cancelled' ? 'blocked'
                : ($reservedQty + $deliveredQty >= $orderedQty && $orderedQty > 0 ? 'done'
                : ($hasShortage ? 'blocked' : ($order->confirmed_at ? 'active' : 'waiting')));
            $prepDetail = $hasShortage
                ? ($order->waiting_stock ? 'Menunggu restock' : 'Stok belum mencukupi')
                : ('Alokasi '.($reservedQty + $deliveredQty).'/'.$orderedQty.' pcs');
            $rsStep3 = [
                'key' => 'prepare',
                'label' => '3. Persiapan barang',
                'state' => $prepState,
                'detail' => $prepDetail,
                'time' => $order->confirmed_at?->format('d/m H:i'),
            ];

            $shipmentCount = $order->shipments->count();
            $shipState = $deliveredQty >= $orderedQty && $orderedQty > 0 && $pendingReceipts === 0 ? 'done'
                : ($deliveredQty > 0 ? 'active' : 'waiting');
            $shipDetail = $shipmentCount > 0
                ? ($pendingReceipts > 0 ? $pendingReceipts.' surat jalan menunggu diterima' : $deliveredQty.'/'.$orderedQty.' pcs diserahkan')
                : 'Belum ada pengeluaran';
            $rsStep4 = [
                'key' => 'handover',
                'label' => '4. Penyerahan barang',
                'state' => $shipState,
                'detail' => $shipDetail,
                'time' => $order->shipments->last()?->waktu_kirim?->format('d/m H:i'),
            ];

            $doneState = $order->status === 'completed' ? 'done'
                : ($order->status === 'cancelled' ? 'blocked' : 'waiting');
            $doneDetail = match (true) {
                $order->status === 'completed' => 'Selesai',
                $order->status === 'cancelled' => 'Dibatalkan',
                $pendingReceipts > 0 => 'Menunggu konfirmasi terima',
                default => $order->label,
            };
            $rsStep5 = [
                'key' => 'done',
                'label' => '5. Pesanan selesai',
                'state' => $doneState,
                'detail' => $doneDetail,
                'time' => $order->status === 'completed' ? $order->shipments->last()?->waktu_diterima?->format('d/m') : null,
            ];

            return [$rsStep1, $rsStep2, $rsStep3, $rsStep4, $rsStep5];
        }

        $slot = ScheduleSlot::where('order_id', $order->id)->where('order_version', $order->version)->where('status', 'confirmed')->latest('id')->first();
        // Kepala Produksi hanya melihat langkah produksi, tanpa pembayaran dan penyerahan.
        if ($viewer->can('production.manage') && ! $viewer->can('sales.private')) {
            $need = $order->lines->map->productionRequest->filter()->first();
            if ($need) {
                $need->loadMissing('workOrders.stages.submissions', 'workOrders.materials', 'orderLine.order');

                return self::forProduction($need, $slot);
            }
        }

        $dpMet = $order->paid >= $order->confirmation_amount && $order->total > 0;
        $paidFull = $order->outstanding === 0 && $order->total > 0;
        $receivedProd = (int) $works->sum('received');
        $targetTotal = (int) $works->sum('quantity');
        $prodDone = $targetTotal > 0 && $receivedProd >= $targetTotal;
        $pendingReceipts = $order->shipments->filter->awaiting_receipt->count();
        $cancelled = $order->status === 'cancelled';
        $receipts = $order->payments->where('status', 'verified')->where('kind', 'receipt');

        return [
            [
                'key' => 'agreement',
                'label' => '1. Kesepakatan',
                'state' => $order->current_agreement ? 'done' : ($cancelled ? 'blocked' : 'active'),
                'detail' => $order->current_agreement ? 'Disepakati v'.$order->version : 'Menunggu persetujuan pelanggan',
                'time' => $order->current_agreement?->agreed_at?->format('d/m H:i'),
            ],
            [
                'key' => 'dp',
                'label' => '2. Pembayaran DP',
                'state' => $dpMet ? 'done' : ($cancelled ? 'blocked' : ($order->current_agreement ? 'active' : 'waiting')),
                'detail' => match (true) {
                    $paidFull => 'Lunas di awal',
                    $dpMet => 'DP terpenuhi',
                    default => $showFinancial ? 'Min. '.Format::money($order->confirmation_amount) : 'Menunggu DP',
                },
                'time' => $receipts->first()?->verified_at?->format('d/m H:i'),
            ],
            [
                'key' => 'production',
                'label' => '3. Produksi',
                'state' => $prodDone ? 'done' : ($order->status === 'revision' ? 'blocked' : ($works->isNotEmpty() || $slot ? 'active' : 'waiting')),
                'detail' => match (true) {
                    $prodDone => $receivedProd.'/'.$targetTotal.' pcs siap di Gudang',
                    $order->status === 'revision' => 'Menunggu tinjauan revisi',
                    $works->isNotEmpty() => $receivedProd > 0 ? $receivedProd.'/'.$targetTotal.' pcs siap di Gudang' : 'Sedang dikerjakan',
                    $slot !== null => $slot->start_date->format('d/m').'–'.$slot->end_date->format('d/m/Y'),
                    $order->confirmed_at !== null => 'Menunggu penjadwalan',
                    default => 'Menunggu kesepakatan & DP',
                },
                'time' => $slot?->updated_at?->format('d/m H:i') ?? $works->min('created_at')?->format('d/m H:i'),
            ],
            [
                'key' => 'settlement',
                'label' => '4. Pelunasan',
                'state' => $paidFull ? 'done' : ($prodDone ? 'active' : 'waiting'),
                'detail' => $paidFull ? 'Lunas' : ($showFinancial ? 'Sisa '.Format::money($order->outstanding) : 'Belum lunas'),
                'time' => $paidFull ? $receipts->last()?->verified_at?->format('d/m H:i') : null,
            ],
            [
                'key' => 'handover',
                'label' => '5. Penyerahan',
                'state' => $order->status === 'completed' ? 'done' : ($cancelled ? 'blocked' : ($deliveredQty > 0 || ($paidFull && $order->available_to_ship > 0) ? 'active' : 'waiting')),
                'detail' => match (true) {
                    $order->status === 'completed' => 'Diterima pelanggan',
                    $cancelled => 'Dibatalkan',
                    $pendingReceipts > 0 => 'Dikirim · menunggu diterima',
                    $deliveredQty > 0 => $deliveredQty.'/'.$orderedQty.' pcs diserahkan',
                    $paidFull && $order->available_to_ship > 0 => 'Siap dikirim Gudang',
                    default => 'Belum dikirim',
                },
                'time' => ($order->shipments->last()?->waktu_diterima ?? $order->shipments->last()?->waktu_kirim)?->format('d/m'),
            ],
        ];
    }
}

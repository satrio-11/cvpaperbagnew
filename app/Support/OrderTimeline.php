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
            'key' => 'need_received',
            'label' => '1. Kebutuhan produksi diterima',
            'state' => $orderReady ? 'done' : ($order?->status === 'revision' ? 'blocked' : 'waiting'),
            'detail' => $orderReady
                ? $need->number.' · '.Format::qty($targetTotal).' pcs'
                : ($order?->status === 'revision' ? 'Menunggu tinjauan revisi' : 'Menunggu kesiapan pesanan'),
            'time' => $need->created_at?->format('d/m H:i'),
        ];

        $s2 = [
            'key' => 'schedule',
            'label' => '2. Penjadwalan',
            'state' => $slot ? 'done' : ($orderReady ? 'active' : 'waiting'),
            'detail' => $slot
                ? $slot->start_date->format('d/m').'–'.$slot->end_date->format('d/m/Y')
                : 'Menunggu penjadwalan',
            'time' => $slot?->updated_at?->format('d/m H:i'),
        ];

        $s3 = [
            'key' => 'spk',
            'label' => '3. Penerbitan SPK',
            'state' => $works->isNotEmpty() && $need->remaining === 0 ? 'done'
                : ($works->isNotEmpty() || $slot ? 'active' : 'waiting'),
            'detail' => $works->isEmpty()
                ? ($slot ? 'Siap terbitkan SPK' : 'Menunggu penjadwalan')
                : ($works->count().' SPK · '.Format::qty($plannedTotal).'/'.Format::qty($targetTotal).' pcs'),
            'time' => $works->min('created_at')?->format('d/m H:i'),
        ];

        $s4 = [
            'key' => 'materials',
            'label' => '4. Persiapan bahan',
            'state' => $works->isEmpty() ? 'waiting' : ($materialsReady ? 'done' : 'active'),
            'detail' => $works->isEmpty()
                ? 'Menunggu SPK'
                : ($materialsReady ? 'Bahan siap & diterima Produksi' : 'Menunggu penyerahan bahan'),
            'time' => null,
        ];

        $s5 = [
            'key' => 'production',
            'label' => '5. Produksi',
            'state' => $finalPassed >= $targetTotal && $targetTotal > 0 ? 'done'
                : ($anyStarted ? 'active' : ($materialsReady ? 'waiting' : 'waiting')),
            'detail' => $works->isEmpty()
                ? 'Belum mulai produksi'
                : ($finalPassed > 0
                    ? Format::qty($finalPassed).'/'.Format::qty($targetTotal).' pcs lolos final'
                    : ($anyStarted ? 'Dalam produksi' : ($materialsReady ? 'Siap produksi' : 'Menunggu bahan'))),
            'time' => null,
        ];

        $s6 = [
            'key' => 'qc',
            'label' => '6. Pemeriksaan QC',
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

        $s7 = [
            'key' => 'handover',
            'label' => '7. Serah hasil ke Gudang',
            'state' => $received >= $targetTotal && $targetTotal > 0 ? 'done'
                : (($submitted > $received || $readyForHandover) ? 'active' : 'waiting'),
            'detail' => match (true) {
                $works->isEmpty() => 'Menunggu hasil QC akhir',
                $received >= $targetTotal && $targetTotal > 0 => Format::qty($received).'/'.Format::qty($targetTotal).' pcs diterima Gudang',
                $submitted > $received => 'STH diajukan · Menunggu Gudang jemput ('.Format::qty($received).'/'.Format::qty($targetTotal).' pcs)',
                $readyForHandover => 'Di area Produksi · Ajukan jemput (STH)',
                $finalPassed > 0 => 'Menunggu target lengkap ('.Format::qty($finalPassed).'/'.Format::qty($targetTotal).' pcs)',
                default => 'Belum ada serah hasil',
            },
            'time' => null,
        ];

        return [$s1, $s2, $s3, $s4, $s5, $s6, $s7];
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
        $hasDraftDesign = (bool) $order->draft_design_path || $order->agreements->isNotEmpty();

        // Dedicated 7-step production-only timeline for Kepala Produksi (zero payment/delivery steps)
        if ($isCustom && $viewer->can('production.manage') && ! $viewer->can('sales.private')) {
            $need = $order->lines->map->productionRequest->filter()->first();
            if ($need) {
                $need->loadMissing('workOrders.stages.submissions', 'workOrders.materials', 'orderLine.order');

                return self::forProduction($need, $slot);
            }
        }

        // Simplified 7-stage non-jargon timeline for Admin Penjualan on Custom orders
        if ($isCustom && $viewer->can('sales.private') && ! $viewer->can('production.manage') && ! $viewer->can('warehouse.view')) {
            $dpMet = $order->paid >= $order->confirmation_amount && $order->total > 0;
            $paidFull = $order->outstanding === 0 && $order->total > 0;
            $receivedProd = (int) $works->sum('received');
            $targetTotal = (int) $works->sum('quantity');
            $prodDone = $targetTotal > 0 && $receivedProd >= $targetTotal;
            $pendingReceipts = $order->shipments->filter->awaiting_receipt->count();

            $s1 = [
                'key' => 'created',
                'label' => '1. Pesanan dibuat',
                'state' => $order->status === 'cancelled' && ! $order->confirmed_at ? 'blocked' : 'done',
                'detail' => $orderedQty.' pcs · '.$order->delivery_label,
                'time' => $order->created_at?->format('d/m H:i'),
            ];
            $s2 = [
                'key' => 'agreement',
                'label' => '2. Kesepakatan pelanggan',
                'state' => $order->current_agreement ? 'done' : ($order->status === 'cancelled' ? 'blocked' : 'active'),
                'detail' => $order->current_agreement ? 'Disepakati v'.$order->version : 'Menunggu persetujuan',
                'time' => $order->current_agreement?->agreed_at?->format('d/m H:i'),
            ];
            $s3 = [
                'key' => 'dp',
                'label' => '3. Pembayaran DP',
                'state' => $dpMet ? 'done' : ($order->status === 'cancelled' ? 'blocked' : ($order->current_agreement ? 'active' : 'waiting')),
                'detail' => $paidFull ? 'Lunas di awal' : ($dpMet ? 'DP terpenuhi' : 'Min. '.Format::money($order->confirmation_amount)),
                'time' => $order->payments->where('status', 'verified')->where('kind', 'receipt')->first()?->verified_at?->format('d/m H:i'),
            ];
            $s4 = [
                'key' => 'production',
                'label' => '4. Produksi',
                'state' => $prodDone ? 'done' : ($order->status === 'revision' ? 'blocked' : ($works->isNotEmpty() || $slot ? 'active' : 'waiting')),
                'detail' => match (true) {
                    $prodDone => $receivedProd.'/'.$targetTotal.' pcs siap di Gudang',
                    $order->status === 'revision' => 'Menunggu tinjauan revisi',
                    $works->isNotEmpty() => 'Dikerjakan ('.$receivedProd.'/'.$targetTotal.' pcs diterima)',
                    $slot !== null => $slot->start_date->format('d/m').'–'.$slot->end_date->format('d/m/Y'),
                    $order->confirmed_at !== null => 'Menunggu penjadwalan',
                    default => 'Menunggu kesepakatan & DP',
                },
                'time' => $slot?->updated_at?->format('d/m H:i') ?? $works->min('created_at')?->format('d/m H:i'),
            ];
            $s5 = [
                'key' => 'settlement',
                'label' => '5. Pelunasan',
                'state' => $paidFull ? 'done' : ($prodDone ? 'active' : 'waiting'),
                'detail' => $paidFull ? 'Lunas' : 'Sisa '.Format::money($order->outstanding),
                'time' => $paidFull ? $order->payments->where('status', 'verified')->where('kind', 'receipt')->last()?->verified_at?->format('d/m H:i') : null,
            ];
            $s6 = [
                'key' => 'handover',
                'label' => '6. Penyerahan barang',
                'state' => $deliveredQty >= $orderedQty && $orderedQty > 0 && $pendingReceipts === 0 ? 'done'
                    : ($deliveredQty > 0 ? 'active' : 'waiting'),
                'detail' => $order->shipments->isNotEmpty()
                    ? ($pendingReceipts > 0 ? $pendingReceipts.' menunggu diterima' : $deliveredQty.'/'.$orderedQty.' pcs diserahkan')
                    : 'Belum ada pengeluaran',
                'time' => $order->shipments->last()?->waktu_kirim?->format('d/m H:i'),
            ];
            $s7 = [
                'key' => 'done',
                'label' => '7. Pesanan selesai',
                'state' => $order->status === 'completed' ? 'done' : ($order->status === 'cancelled' ? 'blocked' : 'waiting'),
                'detail' => match (true) {
                    $order->status === 'completed' => 'Selesai & lunas',
                    $order->status === 'cancelled' => 'Dibatalkan',
                    $pendingReceipts > 0 => 'Menunggu konfirmasi terima',
                    default => $order->label,
                },
                'time' => $order->status === 'completed' ? $order->shipments->last()?->waktu_diterima?->format('d/m') : null,
            ];

            return [$s1, $s2, $s3, $s4, $s5, $s6, $s7];
        }

        // 1. Draf & Desain
        $step1State = $order->status === 'cancelled' && ! $order->confirmed_at ? 'blocked'
            : ($isCustom ? ($order->current_agreement || $hasDraftDesign ? 'done' : 'active') : 'done');
        $step1Detail = $isCustom
            ? ($order->current_agreement
                ? 'Desain versi '.$order->version.' dikunci'
                : ($order->draft_design_path ? 'Draf desain v'.$order->version.' siap ditinjau' : 'Belum ada unggahan desain'))
            : 'Ready Stock standar v'.$order->version;

        // 2. Jadwal Produksi
        if (! $isCustom) {
            $step2State = 'na';
            $step2Detail = 'Tidak memerlukan jadwal produksi';
            $step2Time = null;
        } else {
            $tentativeSlot = $slot ?? ScheduleSlot::where('order_id', $order->id)->where('order_version', $order->version)->active()->latest('id')->first();
            $step2State = $slot ? 'done' : ($works->isNotEmpty() || $tentativeSlot ? 'active' : 'waiting');
            $step2Detail = $slot
                ? $slot->start_date->format('d/m').'–'.$slot->end_date->format('d/m/Y')
                : ($works->isNotEmpty() ? 'Terjadwal di SPK' : ($tentativeSlot ? 'Menunggu penetapan' : ($order->confirmed_at ? 'Ditetapkan saat SPK' : 'Menunggu pengesahan')));
            $step2Time = $slot?->updated_at ?? $works->min('created_at');
        }

        // 3. Kesepakatan & Pembayaran
        if ($showFinancial) {
            $paidEnough = $order->paid >= $order->confirmation_amount;
            $step3State = $order->status === 'cancelled' ? 'blocked'
                : ($order->confirmed_at && ($isCustom ? $order->current_agreement !== null : true) && $paidEnough ? 'done' : 'active');
            $step3Detail = ($isCustom ? ($order->current_agreement ? 'Sepakat v'.$order->version : 'Belum sepakat') : 'Harga resmi')
                .' · '.$order->payment_label;
        } else {
            $step3State = $order->confirmed_at ? 'done' : ($order->status === 'revision' ? 'blocked' : 'waiting');
            $step3Detail = $order->confirmed_at
                ? ($order->outstanding === 0 ? 'Sah · Siap pemenuhan' : 'Sah · Dalam proses')
                : $order->label;
        }

        // 4. SPK & Bahan (STB)
        if (! $isCustom) {
            $reservedQty = (int) $order->lines->sum(fn ($l) => $l->reservation?->quantity ?? 0);
            $step4State = $reservedQty + $deliveredQty >= $orderedQty && $orderedQty > 0 ? 'done' : ($order->confirmed_at ? 'active' : 'waiting');
            $step4Detail = 'Alokasi '.($reservedQty + $deliveredQty).'/'.$orderedQty.' pcs';
            $step4Time = $order->confirmed_at;
        } else {
            $allReady = $works->isNotEmpty() && $works->every(fn ($w) => $w->status !== 'materials');
            $anyShortfall = $works->contains(fn ($w) => $w->materials->contains(fn ($m) => $m->transit_shortfall > 0));
            $step4State = $works->isEmpty() ? 'waiting' : ($allReady ? 'done' : ($anyShortfall ? 'blocked' : 'active'));
            $step4Detail = $works->isEmpty()
                ? ($order->confirmed_at ? 'Kebutuhan menunggu SPK' : 'Menunggu pengesahan')
                : ($works->count().' SPK · '.($allReady ? 'Bahan diterima Produksi' : ($anyShortfall ? 'Kekurangan bahan transit' : 'Menunggu STB diterima')));
            $step4Time = $works->min('created_at');
        }

        // 5. Tahap Produksi & 3 Titik QC
        if (! $isCustom) {
            $step5State = 'na';
            $step5Detail = 'Stok jadi Gudang';
        } elseif ($works->isEmpty()) {
            $step5State = 'waiting';
            $step5Detail = 'Belum mulai produksi';
        } else {
            $targetTotal = (int) $works->sum('quantity');
            $finalPassed = (int) $works->sum('final_passed');
            $pendingQc = (int) $works->sum(fn ($w) => $w->stages->sum(fn ($s) => $s->pending));
            $step5State = $finalPassed >= $targetTotal && $targetTotal > 0 ? 'done' : ($works->contains(fn ($w) => in_array($w->status, ['running', 'closed'], true)) ? 'active' : 'waiting');
            $step5Detail = $finalPassed.'/'.$targetTotal.' pcs lolos final'.($pendingQc > 0 ? ' ('.$pendingQc.' antrean QC)' : '');
        }

        // 6. Serah Hasil (STH)
        if (! $isCustom) {
            $step6State = 'na';
            $step6Detail = 'Langsung dari stok Gudang';
        } elseif ($works->isEmpty()) {
            $step6State = 'waiting';
            $step6Detail = 'Menunggu lolos final';
        } else {
            $receivedProd = (int) $works->sum('received');
            $targetTotal = (int) $works->sum('quantity');
            $handoverPending = (int) $works->sum(fn ($w) => max(0, $w->final_passed - $w->received));
            $step6State = $receivedProd >= $targetTotal && $targetTotal > 0 ? 'done' : ($receivedProd > 0 || $handoverPending > 0 ? 'active' : 'waiting');
            $step6Detail = $receivedProd.'/'.$targetTotal.' pcs diterima Gudang';
        }

        // 7. Barang Keluar / Surat Jalan
        $shipmentCount = $order->shipments->count();
        $step7State = $deliveredQty >= $orderedQty && $orderedQty > 0 ? 'done' : ($deliveredQty > 0 ? 'active' : 'waiting');
        $step7Detail = $shipmentCount > 0 ? $shipmentCount.' Surat Jalan · '.$deliveredQty.'/'.$orderedQty.' pcs' : 'Belum ada pengeluaran';

        // 8. Diterima Pelanggan / Selesai
        $pendingReceipts = $order->shipments->filter->awaiting_receipt->count();
        $step8State = $order->status === 'completed' ? 'done'
            : ($order->status === 'cancelled' ? 'blocked'
            : ($order->status === 'revision' ? 'blocked'
            : ($pendingReceipts > 0 ? 'active' : 'waiting')));
        $step8Detail = match (true) {
            $order->status === 'completed' => 'Selesai & lunas',
            $order->status === 'cancelled' => 'Dibatalkan',
            $order->status === 'revision' => 'Ditahan revisi berjalan',
            $pendingReceipts > 0 => $pendingReceipts.' surat jalan menunggu terima',
            $deliveredQty >= $orderedQty && $order->outstanding > 0 => 'Barang keluar tuntas · menunggu pelunasan',
            default => $order->label,
        };

        return [
            ['key' => 'design', 'label' => '1. Draf & Desain', 'state' => $step1State, 'detail' => $step1Detail, 'time' => $order->created_at?->format('d/m H:i')],
            ['key' => 'schedule', 'label' => '2. Jadwal Produksi', 'state' => $step2State, 'detail' => $step2Detail, 'time' => $step2Time?->format('d/m H:i')],
            ['key' => 'agreement', 'label' => '3. Sepakat & Bayar', 'state' => $step3State, 'detail' => $step3Detail, 'time' => $order->confirmed_at?->format('d/m H:i')],
            ['key' => 'work', 'label' => '4. SPK & Bahan (STB)', 'state' => $step4State, 'detail' => $step4Detail, 'time' => $step4Time?->format('d/m H:i')],
            ['key' => 'qc', 'label' => '5. Produksi & 3 QC', 'state' => $step5State, 'detail' => $step5Detail, 'time' => null],
            ['key' => 'sth', 'label' => '6. Serah Hasil (STH)', 'state' => $step6State, 'detail' => $step6Detail, 'time' => null],
            ['key' => 'ship', 'label' => '7. Keluar / SJ', 'state' => $step7State, 'detail' => $step7Detail, 'time' => $order->shipments->last()?->waktu_kirim?->format('d/m H:i')],
            ['key' => 'done', 'label' => '8. Terima / Selesai', 'state' => $step8State, 'detail' => $step8Detail, 'time' => $order->shipments->last()?->waktu_diterima?->format('d/m')],
        ];
    }
}

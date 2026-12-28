<?php

namespace App\Support;

use App\Models\Order;
use App\Models\ScheduleSlot;
use App\Models\User;

class OrderTimeline
{
    public static function forOrder(Order $order, User $viewer): array
    {
        $isCustom = $order->type === 'custom';
        $showFinancial = $viewer->can('sales.private');
        $works = $order->lines->flatMap(fn ($l) => $l->productionRequest?->workOrders ?? collect())->values();
        $orderedQty = (int) $order->lines->sum('quantity');
        $deliveredQty = (int) $order->lines->sum('delivered');
        $slot = $isCustom
            ? ScheduleSlot::where('order_id', $order->id)->where('order_version', $order->version)->where('status', 'confirmed')->latest('id')->first()
            : null;
        $hasDraftDesign = (bool) $order->draft_design_path || $order->agreements->isNotEmpty();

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

<?php

namespace App\Support;

use App\Models\ProductionRequest;
use App\Models\ScheduleSlot;
use App\Models\WorkOrder;

class ProductionStatus
{
    public const NEED_LABELS = [
        'waiting_order' => ['label' => 'Menunggu kesiapan pesanan', 'tone' => 'yellow'],
        'waiting_schedule' => ['label' => 'Menunggu penjadwalan', 'tone' => 'yellow'],
        'scheduled' => ['label' => 'Terjadwal · Menunggu SPK', 'tone' => 'blue'],
        'materials' => ['label' => 'Menunggu bahan', 'tone' => 'yellow'],
        'ready' => ['label' => 'Siap produksi', 'tone' => 'blue'],
        'running' => ['label' => 'Dalam produksi', 'tone' => 'blue'],
        'qc' => ['label' => 'Pemeriksaan QC', 'tone' => 'yellow'],
        'rework' => ['label' => 'Perlu perbaikan', 'tone' => 'red'],
        'handover' => ['label' => 'Menunggu serah hasil', 'tone' => 'blue'],
        'completed' => ['label' => 'Selesai produksi', 'tone' => 'green'],
        'cancelled' => ['label' => 'Pesanan dibatalkan', 'tone' => 'red'],
    ];

    public static function forWorkOrder(WorkOrder $work): array
    {
        if ($work->status === 'closed') {
            return ['code' => 'completed'] + self::NEED_LABELS['completed'];
        }
        if ($work->stages->sum(fn ($s) => $s->pending) > 0 || $work->stages->sum(fn ($s) => $s->scrap_proposed) > 0) {
            return ['code' => 'qc'] + self::NEED_LABELS['qc'];
        }
        if ($work->stages->sum(fn ($s) => $s->rework) > 0) {
            return ['code' => 'rework'] + self::NEED_LABELS['rework'];
        }
        if (($work->isReadyForOutputHandover() && $work->final_passed > $work->received) || $work->outputHandovers->sum('remaining') > 0) {
            return ['code' => 'handover'] + self::NEED_LABELS['handover'];
        }
        if ($work->received >= $work->quantity && $work->quantity > 0) {
            return ['code' => 'completed'] + self::NEED_LABELS['completed'];
        }
        if ($work->status === 'materials' || ! $work->hasInitialMaterials()) {
            return ['code' => 'materials'] + self::NEED_LABELS['materials'];
        }
        $anyStarted = $work->stages->contains(fn ($s) => $s->started_at !== null);
        if ($work->status === 'running' && $anyStarted) {
            return ['code' => 'running'] + self::NEED_LABELS['running'];
        }

        return ['code' => 'ready'] + self::NEED_LABELS['ready'];
    }

    public static function forNeed(ProductionRequest $need, ?ScheduleSlot $slot = null): array
    {
        $order = $need->orderLine?->order;
        if ($order?->status === 'completed') {
            return ['code' => 'completed'] + self::NEED_LABELS['completed'];
        }
        if ($order?->status === 'cancelled') {
            return ['code' => 'cancelled'] + self::NEED_LABELS['cancelled'];
        }
        if ($order && $order->status !== 'confirmed') {
            return ['code' => 'waiting_order'] + self::NEED_LABELS['waiting_order'];
        }

        $works = $need->workOrders;
        if ($works->isEmpty()) {
            return $slot
                ? ['code' => 'scheduled'] + self::NEED_LABELS['scheduled']
                : ['code' => 'waiting_schedule'] + self::NEED_LABELS['waiting_schedule'];
        }

        $received = (int) $works->sum('received');
        if ($received >= $need->quantity && $need->quantity > 0 && $works->every(fn ($w) => $w->status === 'closed' || $w->received >= $w->quantity)) {
            return ['code' => 'completed'] + self::NEED_LABELS['completed'];
        }

        if ($need->remaining > 0) {
            return $slot
                ? ['code' => 'scheduled'] + self::NEED_LABELS['scheduled']
                : ['code' => 'waiting_schedule'] + self::NEED_LABELS['waiting_schedule'];
        }

        $states = $works->map(fn ($w) => self::forWorkOrder($w)['code']);
        foreach (['handover', 'qc', 'rework', 'running', 'ready', 'materials', 'completed'] as $priority) {
            if ($states->contains($priority)) {
                return ['code' => $priority] + self::NEED_LABELS[$priority];
            }
        }

        return ['code' => 'waiting_schedule'] + self::NEED_LABELS['waiting_schedule'];
    }
}

<?php

namespace App\Support;

use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use Carbon\Carbon;

class ProductionQueueSummary
{
    public static function current(?int $defaultLeadDays = 7): array
    {
        $today = today();
        $resourceCount = ScheduleResource::where('active', true)->count();
        $activeCount = ScheduleSlot::active()
            ->whereDoesntHave('workOrder', fn ($w) => $w->where('status', 'closed'))
            ->whereDate('end_date', '>=', $today->toDateString())
            ->count();

        $window = \App\Services\DailyCapacity::nextAvailableWindow(100, 'paperbag', $defaultLeadDays ?? 7);

        return [
            'active_slots' => $activeCount,
            'active_resources' => $resourceCount,
            'earliest_start' => $window['earliest_start'],
            'estimated_finish' => $window['estimated_finish'],
            'is_busy' => $window['is_busy'],
        ];
    }

    public static function warningForTarget(?Carbon $targetDate, array $summary, ?ScheduleSlot $actualSlot = null): ?string
    {
        if (! $targetDate) {
            return null;
        }
        if ($actualSlot) {
            if ($actualSlot->end_date->gt($targetDate)) {
                return 'Jadwal produksi aktual berakhir '.$actualSlot->end_date->translatedFormat('d M Y').' (melewati target '.$targetDate->translatedFormat('d M Y').').';
            }

            return null;
        }
        if ($targetDate->lt($summary['earliest_start'])) {
            return 'Antrean produksi terisi hingga '.$summary['earliest_start']->copy()->subDay()->translatedFormat('d M Y').'; target '.$targetDate->translatedFormat('d M Y').' berisiko mundur.';
        }
        if ($summary['is_busy'] && $targetDate->lt($summary['estimated_finish'])) {
            return 'Antrean produksi cukup padat; estimasi selesai awal sekitar '.$summary['estimated_finish']->translatedFormat('d M Y').'.';
        }

        return null;
    }
}

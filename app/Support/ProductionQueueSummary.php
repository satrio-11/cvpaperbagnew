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
        $resources = ScheduleResource::where('active', true)->pluck('id');
        $resourceCount = $resources->count();

        // Only aggregate active non-cancelled slots whose SPK is not closed.
        // Intentionally excludes operator names, materials, SPK priority, and cancelled history.
        $activeSlots = ScheduleSlot::active()
            ->whereDoesntHave('workOrder', fn ($w) => $w->where('status', 'closed'))
            ->whereDate('end_date', '>=', $today->toDateString())
            ->get(['schedule_resource_id', 'start_date', 'end_date']);

        $activeCount = $activeSlots->count();
        $earliestStart = $today->copy();

        if ($resourceCount > 0) {
            $candidateDates = [];
            foreach ($resources as $resourceId) {
                $slots = $activeSlots->where('schedule_resource_id', $resourceId)->sortBy('start_date')->values();
                $cursor = $today->copy();
                foreach ($slots as $slot) {
                    $start = Carbon::parse($slot->start_date->toDateString())->startOfDay();
                    $end = Carbon::parse($slot->end_date->toDateString())->startOfDay();
                    if ($end->lt($cursor)) {
                        continue;
                    }
                    if ($start->gt($cursor)) {
                        break;
                    }
                    $cursor = $end->copy()->addDay();
                }
                $candidateDates[] = $cursor;
            }
            $earliestStart = collect($candidateDates)->sort()->first() ?? $today->copy();
        }

        // Baseline estimated completion is the later of H+7 from today or earliest start + 4 working days
        $estimatedFinish = $earliestStart->copy()->addDays(4);
        $baseline = $today->copy()->addDays($defaultLeadDays ?? 7);
        if ($estimatedFinish->lt($baseline)) {
            $estimatedFinish = $baseline;
        }

        $isBusy = $earliestStart->gt($today->copy()->addDays(2));

        return [
            'active_slots' => $activeCount,
            'active_resources' => $resourceCount,
            'earliest_start' => $earliestStart,
            'estimated_finish' => $estimatedFinish,
            'is_busy' => $isBusy,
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

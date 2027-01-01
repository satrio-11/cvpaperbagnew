<?php

namespace App\Support;

use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use App\Services\DailyCapacity;
use Carbon\Carbon;

class ProductionQueueSummary
{
    /**
     * Aggregate-only daily capacity calendar for Sales estimation (no SPK/product/operator details).
     *
     * @return array{daily_capacity: int, weeks: array<int, array{label: string, days: array<int, array<string, mixed>>}>}
     */
    public static function capacityCalendar(int $weeks = 4): array
    {
        $resource = ScheduleResource::where('active', true)->orderBy('id')->first();
        $dailyCap = $resource ? DailyCapacity::settings($resource)['daily_capacity'] : 2000;
        $today = today();
        $cursor = $today->copy()->startOfWeek(Carbon::MONDAY);
        $resultWeeks = [];

        for ($w = 0; $w < max(1, $weeks); $w++) {
            $days = [];
            $weekStart = $cursor->copy();
            for ($d = 0; $d < 7; $d++) {
                $day = $cursor->copy();
                if ($resource) {
                    $usage = DailyCapacity::dayUsage($resource, $day);
                    $usedQty = (int) round($usage['used_load']);
                    $cap = (int) $usage['daily_capacity'];
                    $pct = min(100, (int) ($usage['pct'] ?? 0));
                    $isWorking = (bool) $usage['is_working'];
                    $tone = $usage['tone'];
                } else {
                    $usedQty = 0;
                    $cap = $dailyCap;
                    $pct = 0;
                    $isWorking = ! $day->isSunday();
                    $tone = $isWorking ? 'available' : 'holiday';
                }

                $days[] = [
                    'date_string' => $day->toDateString(),
                    'day_short' => DailyCapacity::WEEKDAY_LABELS[(int) $day->dayOfWeekIso] ?? $day->format('D'),
                    'day_num' => $day->day,
                    'month_short' => $day->copy()->locale('id')->translatedFormat('M'),
                    'used_qty' => $usedQty,
                    'daily_capacity' => $cap,
                    'pct' => $pct,
                    'is_working' => $isWorking,
                    'is_past' => $day->lt($today),
                    'is_today' => $day->isSameDay($today),
                    'tone' => $tone,
                ];
                $cursor->addDay();
            }

            $resultWeeks[] = [
                'label' => Format::dateRange($weekStart, $weekStart->copy()->addDays(6), true),
                'days' => $days,
            ];
        }

        return [
            'daily_capacity' => $dailyCap,
            'weeks' => $resultWeeks,
        ];
    }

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

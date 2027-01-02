<?php

namespace App\Support;

use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use App\Services\DailyCapacity;
use Carbon\Carbon;

class ProductionQueueSummary
{
    /**
     * Aggregate-only month calendar grid for Sales estimation (no SPK/product/operator details).
     *
     * @return array{daily_capacity: int, months: array<int, array{month: string, month_label: string, days: array<int, array<string, mixed>>}>}
     */
    public static function capacityMonths(int $months = 3): array
    {
        $resource = ScheduleResource::where('active', true)->orderBy('id')->first();
        $dailyCap = $resource ? DailyCapacity::settings($resource)['daily_capacity'] : 2000;
        $today = today();
        $anchor = $today->copy()->startOfMonth();
        $resultMonths = [];

        for ($m = 0; $m < max(1, $months); $m++) {
            if ($resource) {
                $grid = DailyCapacity::monthGrid($resource, $anchor);
                $days = array_map(fn ($d) => [
                    'date_string' => $d['date_string'],
                    'day_num' => $d['day_num'],
                    'month_short' => $d['month_short'],
                    'day_short' => $d['day_short'],
                    'in_month' => $d['in_month'],
                    'is_today' => $d['is_today'],
                    'is_past' => $d['is_past'],
                    'is_working' => $d['is_working'],
                    'used_qty' => $d['used_qty'],
                    'daily_capacity' => $d['daily_capacity'],
                    'pct' => $d['pct'],
                    'tone' => $d['tone'],
                    'selectable' => ! $d['is_past'] && $d['is_working'],
                ], $grid['days']);
                $monthLabel = $grid['month_label'];
            } else {
                $gridStart = $anchor->copy()->startOfMonth()->startOfWeek(Carbon::MONDAY);
                $gridEnd = $anchor->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);
                $days = [];
                $cursor = $gridStart->copy();
                while ($cursor->lte($gridEnd)) {
                    $isPast = $cursor->lt($today);
                    $isWorking = ! $cursor->isSunday();
                    $days[] = [
                        'date_string' => $cursor->toDateString(),
                        'day_num' => $cursor->day,
                        'month_short' => $cursor->copy()->locale('id')->translatedFormat('M'),
                        'day_short' => DailyCapacity::WEEKDAY_LABELS[(int) $cursor->dayOfWeekIso] ?? $cursor->format('D'),
                        'in_month' => $cursor->month === $anchor->month,
                        'is_today' => $cursor->isSameDay($today),
                        'is_past' => $isPast,
                        'is_working' => $isWorking,
                        'used_qty' => 0,
                        'daily_capacity' => $dailyCap,
                        'pct' => 0,
                        'tone' => $isWorking ? 'available' : 'holiday',
                        'selectable' => ! $isPast && $isWorking,
                    ];
                    $cursor->addDay();
                }
                $monthLabel = ucfirst($anchor->copy()->locale('id')->translatedFormat('F Y'));
            }

            $resultMonths[] = [
                'month' => $anchor->format('Y-m'),
                'month_label' => $monthLabel,
                'days' => $days,
            ];
            $anchor->addMonth();
        }

        return [
            'daily_capacity' => $dailyCap,
            'months' => $resultMonths,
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

    /** @return array{title: string, detail: string, changed: bool}|null */
    public static function noticeForTarget(?Carbon $targetDate, array $summary, ?ScheduleSlot $actualSlot = null): ?array
    {
        if (! $targetDate) {
            return null;
        }
        if ($actualSlot) {
            if ($actualSlot->end_date->gt($targetDate)) {
                return self::notice('Jadwal selesai diganti menjadi '.$actualSlot->end_date->translatedFormat('d M Y'),
                    'Rencana awal '.$targetDate->translatedFormat('d M Y').'.', true);
            }

            return null;
        }
        if ($targetDate->lt($summary['earliest_start'])) {
            return self::notice('Jadwal selesai bisa mundur dari '.$targetDate->translatedFormat('d M Y'),
                'Antrean produksi terisi hingga '.$summary['earliest_start']->copy()->subDay()->translatedFormat('d M Y').'.');
        }
        if ($summary['is_busy'] && $targetDate->lt($summary['estimated_finish'])) {
            return self::notice('Jadwal selesai bisa mundur dari '.$targetDate->translatedFormat('d M Y'),
                'Antrean produksi cukup padat, perkiraan selesai sekitar '.$summary['estimated_finish']->translatedFormat('d M Y').'.');
        }

        return null;
    }

    private static function notice(string $title, string $detail, bool $changed = false): array
    {
        return ['title' => $title, 'detail' => $detail, 'changed' => $changed];
    }
}

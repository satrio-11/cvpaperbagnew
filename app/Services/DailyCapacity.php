<?php

namespace App\Services;

use App\Models\Item;
use App\Models\Order;
use App\Models\ProductionDailyLog;
use App\Models\ProductionRequest;
use App\Models\ScheduleAllocation;
use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use App\Models\WorkOrder;
use App\Support\CatalogReferenceSpec;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class DailyCapacity
{
    public const CATEGORY_LABELS = [
        'paperbag' => 'Paperbag',
        'box' => 'Box & kemasan',
        'spunbond' => 'Spunbond / furing',
    ];

    public const WEEKDAY_LABELS = [
        1 => 'Sen',
        2 => 'Sel',
        3 => 'Rab',
        4 => 'Kam',
        5 => 'Jum',
        6 => 'Sab',
        7 => 'Min',
    ];

    public static function settings(ScheduleResource $resource): array
    {
        $daily = max(1, (int) ($resource->daily_capacity ?: 1000));
        $overtime = max(0, (int) ($resource->overtime_limit ?? 200));
        $workDays = $resource->effective_work_days;
        $catCaps = $resource->effective_category_capacities;

        return [
            'daily_capacity' => $daily,
            'overtime_limit' => $overtime,
            'max_capacity' => $daily + $overtime,
            'work_days' => $workDays,
            'category_capacities' => $catCaps,
        ];
    }

    public static function loadPerUnit(ScheduleResource $resource, string $category = 'paperbag'): float
    {
        $s = self::settings($resource);
        $catCap = max(1, (int) ($s['category_capacities'][$category] ?? $s['daily_capacity']));
        if ($category === 'paperbag' && $catCap > $s['daily_capacity']) {
            $catCap = $s['daily_capacity'];
        }

        return $s['daily_capacity'] / $catCap;
    }

    public static function categoryFor(Order|ProductionRequest|WorkOrder|Item|null $subject): string
    {
        if ($subject instanceof Item) {
            return CatalogReferenceSpec::categoryFor($subject);
        }
        if ($subject instanceof WorkOrder) {
            return self::categoryFor($subject->productionRequest);
        }
        if ($subject instanceof ProductionRequest) {
            if ($subject->item) {
                return CatalogReferenceSpec::categoryFor($subject->item);
            }
            if ($subject->orderLine?->order) {
                return self::categoryFor($subject->orderLine->order);
            }
        }
        if ($subject instanceof Order) {
            $firstItem = $subject->lines()->with('item')->first()?->item;
            if ($firstItem) {
                return CatalogReferenceSpec::categoryFor($firstItem);
            }
            $ref = $subject->referenceProduct;
            if ($ref) {
                return CatalogReferenceSpec::categoryFor($ref);
            }
            $mat = mb_strtolower((string) ($subject->specification['material'] ?? ''));
            if (str_contains($mat, 'spunbond') || str_contains($mat, 'furing')) {
                return 'spunbond';
            }
            if (str_contains($mat, 'kardus') || str_contains($mat, 'duplex') || str_contains($mat, 'box')) {
                return 'box';
            }
        }

        return 'paperbag';
    }

    public static function quantityFor(Order|ProductionRequest|WorkOrder|null $subject): int
    {
        if ($subject instanceof WorkOrder) {
            return max(1, (int) $subject->quantity);
        }
        if ($subject instanceof ProductionRequest) {
            $rem = (int) $subject->remaining;

            return max(1, $rem > 0 ? $rem : (int) $subject->quantity);
        }
        if ($subject instanceof Order) {
            return max(1, (int) $subject->lines()->sum('quantity'));
        }

        return 1;
    }

    public static function isWorkingDay(ScheduleResource $resource, Carbon $date): bool
    {
        return in_array($date->dayOfWeekIso, self::settings($resource)['work_days'], true);
    }

    public static function nextWorkingDay(ScheduleResource $resource, Carbon $date): Carbon
    {
        $cursor = $date->copy()->startOfDay();
        for ($i = 0; $i < 60; $i++) {
            if (self::isWorkingDay($resource, $cursor)) {
                return $cursor;
            }
            $cursor->addDay();
        }

        return $date->copy()->startOfDay();
    }

    /**
     * Advance N working days where startDate counts as working day #1.
     * Example: Tue 29 Dec + 3 working days (Sun off) = Thu 31 Dec.
     */
    public static function addWorkingDays(ScheduleResource $resource, Carbon $startDate, int $workingDays): Carbon
    {
        $workingDays = max(1, $workingDays);
        $cursor = self::nextWorkingDay($resource, $startDate);
        $counted = 1;
        for ($i = 0; $i < 120 && $counted < $workingDays; $i++) {
            $cursor->addDay();
            if (self::isWorkingDay($resource, $cursor)) {
                $counted++;
            }
        }

        return $cursor;
    }

    public static function defaultQualityStandard(string $category, ?string $handle = null): string
    {
        $noHandle = $category === 'box' || str_contains(mb_strtolower((string) $handle), 'tanpa tali');
        if ($category === 'box') {
            return 'Ukuran dan bentuk box sesuai spesifikasi; lipatan dan lem kuat; cetakan bersih; bebas sobek atau noda.';
        }
        if ($category === 'spunbond') {
            return $noHandle
                ? 'Ukuran sesuai spesifikasi; jahitan atau press rapi dan kuat; cetakan jelas; bebas robek atau noda.'
                : 'Ukuran sesuai spesifikasi; jahitan atau press kuat; pegangan terpasang kokoh; cetakan jelas; bebas robek atau noda.';
        }

        return $noHandle
            ? 'Ukuran sesuai spesifikasi; cetakan jelas; lipatan dan lem kuat; bebas sobek atau noda.'
            : 'Ukuran sesuai spesifikasi; cetakan jelas; lipatan dan lem kuat; tali terpasang kokoh; bebas sobek atau noda.';
    }

    /**
     * Single shared monthly capacity grid used by both /jadwal-produksi and SPK date picker.
     */
    public static function monthGrid(ScheduleResource $resource, Carbon $monthAnchor, ?Carbon $selectedDate = null): array
    {
        $today = today();
        $gridStart = $monthAnchor->copy()->startOfMonth()->startOfWeek(Carbon::MONDAY);
        $gridEnd = $monthAnchor->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);
        $days = [];
        $cursor = $gridStart->copy();

        while ($cursor->lte($gridEnd)) {
            $usage = self::dayUsage($resource, $cursor);
            $isPast = $cursor->lt($today);
            $remNormal = max(0, (int) floor($usage['remaining_normal_load'] + 1e-9));
            $selectable = ! $isPast && $usage['is_working'] && $usage['remaining_normal_load'] > 0;

            $days[] = [
                'date' => $cursor->copy(),
                'date_string' => $cursor->toDateString(),
                'day_short' => $cursor->copy()->locale('id')->translatedFormat('D'),
                'day_num' => $cursor->day,
                'month_short' => $cursor->copy()->locale('id')->translatedFormat('M'),
                'in_month' => $cursor->month === $monthAnchor->month,
                'is_today' => $cursor->isSameDay($today),
                'is_past' => $isPast,
                'is_selected' => $selectedDate !== null && $cursor->isSameDay($selectedDate),
                'is_working' => $usage['is_working'],
                'daily_capacity' => $usage['daily_capacity'],
                'overtime_limit' => $usage['overtime_limit'],
                'used_qty' => (int) round($usage['used_load']),
                'remaining_qty' => $remNormal,
                'overtime_qty' => $usage['overtime_qty'],
                'pct' => min(100, $usage['pct']),
                'count' => $usage['job_count'],
                'tone' => $isPast && $usage['is_working'] && $usage['total_qty'] === 0 ? 'holiday' : $usage['tone'],
                'raw_tone' => $usage['tone'],
                'selectable' => $selectable,
            ];
            $cursor->addDay();
        }

        return [
            'month' => $monthAnchor->format('Y-m'),
            'month_label' => ucfirst($monthAnchor->copy()->locale('id')->translatedFormat('F Y')),
            'prev_month' => $monthAnchor->copy()->subMonth()->format('Y-m'),
            'next_month' => $monthAnchor->copy()->addMonth()->format('Y-m'),
            'days' => $days,
        ];
    }

    /**
     * Compute actual scheduled usage on a single line & date across ALL active SPKs/slots.
     * Overtime quota is strictly shared across all jobs on the same line & date.
     */
    public static function dayUsage(ScheduleResource $resource, Carbon $date, ?int $excludeSlotId = null): array
    {
        $s = self::settings($resource);
        $isWorking = self::isWorkingDay($resource, $date);
        $dateStr = $date->toDateString();

        $allocs = ScheduleAllocation::with(['slot.workOrder'])
            ->whereDate('work_date', $dateStr)
            ->whereHas('slot', function ($q) use ($resource, $excludeSlotId) {
                $q->active()
                    ->where('schedule_resource_id', $resource->id)
                    ->whereDoesntHave('workOrder', fn ($w) => $w->where('status', 'closed'));
                if ($excludeSlotId) {
                    $q->whereKeyNot($excludeSlotId);
                }
            })
            ->get();

        // Fallback awareness for legacy slots that predate schedule_allocations (no rows written yet).
        $legacySlots = ScheduleSlot::active()
            ->where('schedule_resource_id', $resource->id)
            ->whereDoesntHave('workOrder', fn ($w) => $w->where('status', 'closed'))
            ->whereDoesntHave('allocations')
            ->whereDate('start_date', '<=', $dateStr)
            ->whereDate('end_date', '>=', $dateStr)
            ->when($excludeSlotId, fn ($q) => $q->whereKeyNot($excludeSlotId))
            ->with(['order.lines.item', 'productionRequest.item', 'workOrder.productionRequest.item'])
            ->get();

        $normalQty = 0;
        $overtimeQty = 0;
        $normalLoad = 0.0;
        $overtimeLoad = 0.0;
        $jobIds = [];

        foreach ($allocs as $a) {
            $factor = self::loadPerUnit($resource, $a->category ?: 'paperbag');
            $normalQty += (int) $a->normal_qty;
            $overtimeQty += (int) $a->overtime_qty;
            $normalLoad += $a->normal_qty * $factor;
            $overtimeLoad += $a->overtime_qty * $factor;
            $jobIds['slot-'.$a->schedule_slot_id] = true;
        }

        foreach ($legacySlots as $ls) {
            $qty = (int) ($ls->workOrder?->quantity ?? $ls->productionRequest?->quantity ?? $ls->order?->lines?->sum('quantity') ?? 0);
            $cat = self::categoryFor($ls->workOrder ?? $ls->productionRequest ?? $ls->order);
            $spanDays = max(1, (int) $ls->start_date->diffInDays($ls->end_date) + 1);
            $perDay = (int) ceil($qty / $spanDays);
            $factor = self::loadPerUnit($resource, $cat);
            $normalQty += $perDay;
            $normalLoad += $perDay * $factor;
            $jobIds['slot-'.$ls->id] = true;
        }

        $totalQty = $normalQty + $overtimeQty;
        $usedLoad = round($normalLoad + $overtimeLoad, 4);
        $remNormalLoad = max(0.0, round($s['daily_capacity'] - $usedLoad, 4));
        $remOvertimeLoad = max(0.0, round($s['overtime_limit'] - $overtimeLoad, 4));
        $remTotalLoad = max(0.0, round($s['max_capacity'] - $usedLoad, 4));
        $pct = $s['daily_capacity'] > 0 ? (int) round(($usedLoad / $s['daily_capacity']) * 100) : 0;

        $tone = match (true) {
            ! $isWorking => 'holiday',
            $overtimeQty > 0 => 'overtime',
            $usedLoad >= $s['daily_capacity'] => 'full',
            $pct >= 80 => 'busy',
            default => 'available',
        };

        return [
            'date' => $date->copy()->startOfDay(),
            'is_working' => $isWorking,
            'daily_capacity' => $s['daily_capacity'],
            'overtime_limit' => $s['overtime_limit'],
            'max_capacity' => $s['max_capacity'],
            'normal_qty' => $normalQty,
            'overtime_qty' => $overtimeQty,
            'total_qty' => $totalQty,
            'used_load' => $usedLoad,
            'remaining_normal_load' => $remNormalLoad,
            'remaining_overtime_load' => $remOvertimeLoad,
            'remaining_total_load' => $remTotalLoad,
            'pct' => $pct,
            'job_count' => count($jobIds),
            'tone' => $tone,
            'allocations' => $allocs,
        ];
    }

    /**
     * Auto-plan daily allocations across working days.
     *
     * Rules:
     * - Skip holidays (non-working days).
     * - Always use remaining normal capacity first.
     * - If a day is ALREADY FULL (remaining normal = 0), move to the next working day by default.
     * - If allowOvertime=true and remaining normal > 0, use remaining overtime ONLY if the excess fits within remaining shared overtime quota; otherwise allocate only normal capacity and spill over.
     * - Always compute an optional overtime_recommendation when allowOvertime=false and a small excess fits in shared overtime quota.
     */
    public static function plan(
        ScheduleResource $resource,
        int $quantity,
        Carbon $fromDate,
        string $category = 'paperbag',
        bool $allowOvertime = false,
        ?int $excludeSlotId = null,
        string $orderType = 'restock'
    ): array {
        $quantity = max(1, $quantity);
        $factor = self::loadPerUnit($resource, $category);
        $cursor = self::nextWorkingDay($resource, $fromDate);
        $remaining = $quantity;
        $allocations = [];
        $totalOvertime = 0;
        $overtimeRecommendation = null;

        for ($step = 0; $step < 120 && $remaining > 0; $step++) {
            if (! self::isWorkingDay($resource, $cursor)) {
                $cursor->addDay();
                continue;
            }
            $usage = self::dayUsage($resource, $cursor, $excludeSlotId);
            $remNormalUnits = (int) floor(($usage['remaining_normal_load'] + 1e-9) / $factor);
            $remOvertimeUnits = (int) floor(($usage['remaining_overtime_load'] + 1e-9) / $factor);

            if ($remNormalUnits <= 0) {
                $cursor->addDay();
                continue;
            }

            if ($remaining <= $remNormalUnits) {
                $allocations[] = [
                    'date' => $cursor->toDateString(),
                    'normal_qty' => $remaining,
                    'overtime_qty' => 0,
                    'quantity' => $remaining,
                    'category' => $category,
                ];
                $remaining = 0;
                break;
            }

            $excess = $remaining - $remNormalUnits;
            if ($allowOvertime && $excess <= $remOvertimeUnits) {
                $allocations[] = [
                    'date' => $cursor->toDateString(),
                    'normal_qty' => $remNormalUnits,
                    'overtime_qty' => $excess,
                    'quantity' => $remaining,
                    'category' => $category,
                ];
                $totalOvertime += $excess;
                $remaining = 0;
                break;
            }

            if (! $allowOvertime && $excess <= $remOvertimeUnits && $overtimeRecommendation === null) {
                $overtimeRecommendation = [
                    'date' => $cursor->toDateString(),
                    'normal_qty' => $remNormalUnits,
                    'overtime_qty' => $excess,
                    'total_day_qty' => $usage['total_qty'] + $remaining,
                ];
            }

            // Use only normal capacity on this day and carry the remainder to the next working day.
            $allocations[] = [
                'date' => $cursor->toDateString(),
                'normal_qty' => $remNormalUnits,
                'overtime_qty' => 0,
                'quantity' => $remNormalUnits,
                'category' => $category,
            ];
            $remaining -= $remNormalUnits;
            $cursor->addDay();
        }

        $start = $allocations ? Carbon::parse($allocations[0]['date'])->startOfDay() : $fromDate->copy()->startOfDay();
        $workEnd = $allocations ? Carbon::parse(end($allocations)['date'])->startOfDay() : $start->copy();
        $minWorkingDays = $orderType === 'custom' ? 3 : 1;
        $minReady = $minWorkingDays > 1 ? self::addWorkingDays($resource, $start, $minWorkingDays) : $workEnd->copy();
        $readyEstimate = $workEnd->gt($minReady) ? $workEnd->copy() : $minReady->copy();

        // Compute automatic material readiness date: 1 working day before start (clamped to >= today).
        $today = today();
        $materialDue = $start->copy();
        if ($start->gt($today)) {
            $prev = $start->copy()->subDay();
            for ($i = 0; $i < 14 && $prev->gte($today); $i++) {
                if (self::isWorkingDay($resource, $prev)) {
                    $materialDue = $prev;
                    break;
                }
                $prev->subDay();
            }
        }
        $settings = self::settings($resource);

        return [
            'start_date' => $start,
            'end_date' => $readyEstimate,
            'material_due_date' => $materialDue,
            'work_end_date' => $workEnd,
            'ready_estimate' => $readyEstimate,
            'allocations' => $allocations,
            'unallocated' => $remaining,
            'total_days' => count($allocations),
            'min_working_days' => $minWorkingDays,
            'uses_overtime' => $totalOvertime > 0,
            'needs_overtime' => $overtimeRecommendation !== null || $totalOvertime > 0,
            'total_overtime_qty' => $totalOvertime,
            'overtime_recommendation' => $overtimeRecommendation,
            'category' => $category,
            'order_type' => $orderType,
            'daily_capacity' => $settings['daily_capacity'],
            'overtime_limit' => $settings['overtime_limit'],
            'category_capacity' => $settings['category_capacities'][$category] ?? $settings['daily_capacity'],
        ];
    }

    /**
     * Save normalized allocations for a slot and keep work_order_id synchronized.
     */
    public static function syncSlotAllocations(ScheduleSlot $slot, array $allocations): void
    {
        $slot->allocations()->delete();
        foreach ($allocations as $row) {
            $slot->allocations()->create([
                'work_order_id' => $slot->work_order_id,
                'work_date' => $row['date'],
                'category' => $row['category'] ?? 'paperbag',
                'normal_qty' => (int) $row['normal_qty'],
                'overtime_qty' => (int) ($row['overtime_qty'] ?? 0),
                'quantity' => (int) $row['quantity'],
                'completed_qty' => (int) ($row['completed_qty'] ?? 0),
                'notes' => $row['notes'] ?? null,
            ]);
        }
    }

    /**
     * Validate a single explicit date/span allocation when Kepala Produksi manually sets start/end dates.
     */
    public static function validateSpan(
        ScheduleResource $resource,
        int $quantity,
        Carbon $start,
        Carbon $end,
        string $category = 'paperbag',
        bool $allowOvertime = false,
        ?int $excludeSlotId = null
    ): array {
        $factor = self::loadPerUnit($resource, $category);
        $cursor = $start->copy()->startOfDay();
        $remaining = max(1, $quantity);
        $allocations = [];
        $totalOvertime = 0;

        while ($cursor->lte($end) && $remaining > 0) {
            if (! self::isWorkingDay($resource, $cursor)) {
                $cursor->addDay();
                continue;
            }
            $usage = self::dayUsage($resource, $cursor, $excludeSlotId);
            $remNormalUnits = (int) floor(($usage['remaining_normal_load'] + 1e-9) / $factor);
            $remOvertimeUnits = (int) floor(($usage['remaining_overtime_load'] + 1e-9) / $factor);

            if ($remNormalUnits <= 0) {
                $cursor->addDay();
                continue;
            }

            $takeNormal = min($remaining, $remNormalUnits);
            $takeOt = 0;
            $remaining -= $takeNormal;

            if ($remaining > 0 && $allowOvertime && $remOvertimeUnits > 0 && $remaining <= $remOvertimeUnits) {
                // Only use overtime on the final day or up to remaining shared overtime quota.
                $takeOt = min($remaining, $remOvertimeUnits);
                $remaining -= $takeOt;
                $totalOvertime += $takeOt;
            }

            $allocations[] = [
                'date' => $cursor->toDateString(),
                'normal_qty' => $takeNormal,
                'overtime_qty' => $takeOt,
                'quantity' => $takeNormal + $takeOt,
                'category' => $category,
            ];
            $cursor->addDay();
        }

        return [
            'ok' => $remaining === 0 && ! empty($allocations),
            'allocations' => $allocations,
            'unallocated' => $remaining,
            'total_overtime_qty' => $totalOvertime,
            'uses_overtime' => $totalOvertime > 0,
        ];
    }

    /**
     * Canonical, non-double-counted production progress metrics for one WorkOrder.
     * Stage #1 fresh output is the single measurement point for daily production realization;
     * never sums outputs across all stages.
     */
    public static function workMetrics(WorkOrder $work): array
    {
        $stages = $work->stages()->with('submissions')->orderBy('position')->get();
        $firstStage = $stages->first();
        $slot = $work->scheduleSlot;
        $allocs = $slot ? $slot->allocations()->orderBy('work_date')->get() : collect();

        $allocatedTotal = (int) $allocs->sum('quantity');
        $allocatedToday = (int) $allocs->filter(fn ($a) => $a->work_date->isSameDay(today()))->sum('quantity');

        // Single canonical realization point: Stage #1 fresh submissions or daily logs (whichever is recorded), never summing multiple stages.
        $stage1FreshSubmitted = $firstStage
            ? (int) $firstStage->submissions->whereNull('parent_id')->sum('quantity')
            : 0;
        $stage1Logged = $firstStage
            ? (int) ProductionDailyLog::where('stage_id', $firstStage->id)->sum('quantity')
            : 0;
        $realizedQty = min(
            (int) $work->quantity + (int) $work->replacement_quantity,
            max($stage1FreshSubmitted, $stage1Logged, (int) ($work->final_passed ?? 0))
        );

        $reworkActive = (int) $stages->sum(fn ($s) => $s->rework);
        $scrapped = (int) $work->scrapped;
        $replacementQty = (int) $work->replacement_quantity;
        $targetTotal = (int) $work->quantity;
        $remainingToProduce = max(0, $targetTotal + $replacementQty - $realizedQty);

        return [
            'target' => $targetTotal,
            'allocated_today' => $allocatedToday,
            'allocated_total' => $allocatedTotal,
            'realized_qty' => $realizedQty,
            'stage_passed' => $stages->mapWithKeys(fn ($s) => [$s->name => (int) $s->passed])->all(),
            'final_passed' => (int) $work->final_passed,
            'warehouse_received' => (int) $work->received,
            'remaining_to_produce' => $remainingToProduce,
            'rework_active' => $reworkActive,
            'replacement_qty' => $replacementQty,
            'scrapped' => $scrapped,
            // Rework / replacement extra workload estimate (never duplicates base SPK target)
            'extra_capacity_load' => $reworkActive + max(0, $replacementQty - max(0, $realizedQty - $targetTotal)),
        ];
    }

    /**
     * Compute realized daily production & shortfall recommendation for a WorkOrder.
     * Only recommends rescheduling unfinished production work (never already-realized or QC-only work).
     */
    public static function shortfallForWork(WorkOrder $work): ?array
    {
        $slot = $work->scheduleSlot;
        if (! $slot || $work->status === 'closed' || $work->status === 'materials') {
            return null;
        }
        $anyStarted = $work->stages()->whereNotNull('started_at')->exists();
        $cutoff = $anyStarted ? today()->toDateString() : today()->subDay()->toDateString();
        $allocs = $slot->allocations()->whereDate('work_date', '<=', $cutoff)->get();
        if ($allocs->isEmpty()) {
            return null;
        }

        $metrics = self::workMetrics($work);
        if ($metrics['remaining_to_produce'] <= 0) {
            return null;
        }

        $targetToDate = (int) $allocs->sum('quantity');
        $actualTracked = max($metrics['realized_qty'], (int) $allocs->sum('completed_qty'));
        $shortfall = min($metrics['remaining_to_produce'], max(0, $targetToDate - $actualTracked));

        if ($shortfall <= 0) {
            return null;
        }

        $resource = $slot->resource;
        $category = $allocs->first()->category ?: self::categoryFor($work);
        $nextDay = self::nextWorkingDay($resource, today()->copy()->addDay());
        $planNormal = self::plan($resource, $shortfall, $nextDay, $category, false, null, $work->productionRequest?->type ?? 'restock');
        $planOvertime = self::plan($resource, $shortfall, $nextDay, $category, true, null, $work->productionRequest?->type ?? 'restock');

        return [
            'target_to_date' => $targetToDate,
            'actual' => $actualTracked,
            'shortfall' => $shortfall,
            'next_date' => $nextDay,
            'plan_normal' => $planNormal,
            'plan_overtime' => $planOvertime,
            'suggest_overtime' => $planOvertime['uses_overtime'] && $planOvertime['end_date']->lt($planNormal['end_date']),
        ];
    }

    /**
     * Summarize active capacity usage for Sales (non-sensitive, no operator/material/priority leaks).
     */
    public static function nextAvailableWindow(?int $quantity = 100, string $category = 'paperbag', int $defaultLeadDays = 7): array
    {
        $resource = ScheduleResource::where('active', true)->orderBy('id')->first();
        if (! $resource) {
            return [
                'earliest_start' => today(),
                'estimated_finish' => today()->addDays($defaultLeadDays),
                'is_busy' => false,
            ];
        }
        $plan = self::plan($resource, max(1, (int) $quantity), today(), $category, false);
        $baseline = today()->addDays($defaultLeadDays);
        $finish = $plan['ready_estimate']->gt($baseline) ? $plan['ready_estimate'] : $baseline;

        return [
            'earliest_start' => $plan['start_date'],
            'estimated_finish' => $finish,
            'is_busy' => $plan['start_date']->gt(today()->addDays(2)),
        ];
    }
}

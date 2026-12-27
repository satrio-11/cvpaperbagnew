<?php

namespace App\Support;

use App\Models\ScheduleSlot;
use App\Services\Scheduling;
use Carbon\CarbonImmutable;
use DateTimeInterface;

final class ScheduleDates
{
    public static function estimate(?DateTimeInterface $decision = null, ?DateTimeInterface $materialApproval = null): array
    {
        $h = $decision ? CarbonImmutable::instance($decision)->setTimezone(config('app.timezone'))->startOfDay()
            : CarbonImmutable::today(config('app.timezone'));
        $b = $materialApproval ? CarbonImmutable::instance($materialApproval)->setTimezone(config('app.timezone'))->startOfDay() : $h;
        $preparation = $h->addDays(2);
        $materials = $b->addDays(3);

        return [
            'preparation' => $preparation,
            'materials' => $materials,
            'start' => $preparation->max($materials),
            'target' => $h->addDays(5),
            'estimated_material_approval' => $materialApproval === null,
        ];
    }

    public static function materialRisk(?ScheduleSlot $slot, DateTimeInterface $approval): ?array
    {
        if (! $slot?->confirmed_at || ! $slot->auto_proposed) {
            return null;
        }
        $dates = self::estimate($slot->confirmed_at, $approval);
        if ($dates['materials']->lte($slot->material_due_date)) {
            return null;
        }
        $duration = (int) $slot->start_date->diffInDays($slot->end_date);
        $proposal = Scheduling::plan($slot->schedule_resource_id, $slot->id, $dates['start'], $duration);

        return ['materials' => $dates['materials'], 'start' => $proposal['start'], 'end' => $proposal['end']];
    }
}

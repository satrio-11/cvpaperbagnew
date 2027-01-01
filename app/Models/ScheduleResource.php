<?php

namespace App\Models;

class ScheduleResource extends Record
{
    protected $table = 'lini_produksi';

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'daily_capacity' => 'integer',
            'overtime_limit' => 'integer',
            'work_days' => 'array',
            'category_capacities' => 'array',
        ];
    }

    public function getEffectiveWorkDaysAttribute(): array
    {
        $days = $this->work_days;
        if (is_array($days) && $days !== []) {
            return array_values(array_unique(array_map('intval', $days)));
        }

        return [1, 2, 3, 4, 5, 6];
    }

    public function getEffectiveCategoryCapacitiesAttribute(): array
    {
        $base = max(1, (int) ($this->daily_capacity ?: 1000));
        $stored = is_array($this->category_capacities) ? $this->category_capacities : [];

        return [
            'paperbag' => max(1, (int) ($stored['paperbag'] ?? $base)),
            'box' => max(1, (int) ($stored['box'] ?? max(1, (int) round($base * 0.6)))),
            'spunbond' => max(1, (int) ($stored['spunbond'] ?? max(1, (int) round($base * 0.8)))),
        ];
    }
}

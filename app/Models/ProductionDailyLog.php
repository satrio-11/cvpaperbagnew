<?php

namespace App\Models;

class ProductionDailyLog extends Record
{
    protected function casts(): array
    {
        return ['work_date' => 'date', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function stage()
    {
        return $this->belongsTo(Stage::class);
    }

    public function operator()
    {
        return $this->belongsTo(User::class, 'operator_id');
    }

    public function allocations()
    {
        return $this->hasMany(ProductionLogAllocation::class);
    }

    public function getUnsubmittedAttribute(): int
    {
        return max(0, $this->quantity - $this->allocations->sum('quantity'));
    }
}

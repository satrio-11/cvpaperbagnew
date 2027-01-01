<?php

namespace App\Models;

class ProductionDailyLog extends Record
{
    protected $table = 'log_produksi_harian';

    protected function casts(): array
    {
        return ['work_date' => 'date', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function stage()
    {
        return $this->belongsTo(Stage::class, 'stage_id');
    }

    public function operator()
    {
        return $this->belongsTo(User::class, 'operator_id');
    }

    public function allocations()
    {
        return $this->hasMany(ProductionLogAllocation::class, 'production_daily_log_id');
    }

    public function getUnsubmittedAttribute(): int
    {
        return max(0, $this->quantity - $this->allocations->sum('quantity'));
    }
}

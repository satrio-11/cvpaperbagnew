<?php

namespace App\Models;

class StageDailyLog extends Record
{
    protected function casts(): array
    {
        return [
            'log_date' => 'date',
            'output_quantity' => 'integer',
        ];
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function stage()
    {
        return $this->belongsTo(Stage::class);
    }

    public function operator()
    {
        return $this->belongsTo(User::class, 'operator_id');
    }
}

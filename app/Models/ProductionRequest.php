<?php

namespace App\Models;

class ProductionRequest extends Record
{
    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'material_due_date' => 'date',
            'scheduled_start' => 'date',
            'scheduled_end' => 'date',
        ];
    }

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function orderLine()
    {
        return $this->belongsTo(OrderLine::class);
    }

    public function workOrders()
    {
        return $this->hasMany(WorkOrder::class);
    }

    public function schedule()
    {
        return $this->hasOne(ProductionSchedule::class);
    }

    public function getRemainingAttribute(): int
    {
        return max(0, $this->quantity - $this->workOrders->sum(fn ($w) => $w->status === 'closed' ? $w->received : $w->quantity));
    }
}

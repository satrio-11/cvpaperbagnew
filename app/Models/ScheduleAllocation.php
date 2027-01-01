<?php

namespace App\Models;

class ScheduleAllocation extends Record
{
    protected $table = 'alokasi_jadwal_produksi';

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'normal_qty' => 'integer',
            'overtime_qty' => 'integer',
            'quantity' => 'integer',
            'completed_qty' => 'integer',
        ];
    }

    public function slot()
    {
        return $this->belongsTo(ScheduleSlot::class, 'schedule_slot_id');
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    public function getRemainingAttribute(): int
    {
        return max(0, (int) $this->quantity - (int) $this->completed_qty);
    }
}

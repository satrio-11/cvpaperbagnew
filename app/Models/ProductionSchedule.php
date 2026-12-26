<?php

namespace App\Models;

class ProductionSchedule extends Record
{
    public const STATUSES = [
        'planned' => 'Terjadwal',
        'in_progress' => 'Berjalan',
        'rescheduled' => 'Dijadwalkan ulang',
        'completed' => 'Selesai',
    ];

    protected function casts(): array
    {
        return [
            'planned_start' => 'date',
            'planned_end' => 'date',
            'material_due_date' => 'date',
        ];
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function productionRequest()
    {
        return $this->belongsTo(ProductionRequest::class);
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function getLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}

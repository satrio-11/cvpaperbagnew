<?php

namespace App\Models;

class ScheduleSlot extends Record
{
    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'material_due_date' => 'date', 'expires_at' => 'datetime'];
    }

    public function resource()
    {
        return $this->belongsTo(ScheduleResource::class, 'schedule_resource_id');
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function productionRequest()
    {
        return $this->belongsTo(ProductionRequest::class);
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function getLabelAttribute(): string
    {
        return ['tentative' => 'Tentatif', 'confirmed' => 'Dikonfirmasi', 'cancelled' => 'Dibatalkan'][$this->status] ?? $this->status;
    }

    public function scopeActive($query)
    {
        return $query->where(fn ($q) => $q->where('status', 'confirmed')->orWhere(fn ($t) => $t->where('status', 'tentative')->where('expires_at', '>', now())));
    }
}

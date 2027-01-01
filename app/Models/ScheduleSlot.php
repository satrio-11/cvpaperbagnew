<?php

namespace App\Models;

class ScheduleSlot extends Record
{
    protected $table = 'jadwal_produksi';

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'material_due_date' => 'date', 'expires_at' => 'datetime', 'rescheduled_at' => 'datetime'];
    }

    public function rescheduler()
    {
        return $this->belongsTo(User::class, 'rescheduled_by');
    }

    public function earliestProgressDate(): ?\Carbon\Carbon
    {
        $work = $this->workOrder;
        if (! $work) {
            return null;
        }
        $dates = array_filter([
            $work->stages()->whereNotNull('started_at')->min('started_at'),
            ProductionDailyLog::whereHas('stage', fn ($q) => $q->where('work_order_id', $work->id))->min('work_date'),
            QcSubmission::whereHas('stage', fn ($q) => $q->where('work_order_id', $work->id))->min('created_at'),
        ]);

        return $dates ? \Carbon\Carbon::parse(min($dates))->startOfDay() : null;
    }

    public function latestProgressDate(): ?\Carbon\Carbon
    {
        $work = $this->workOrder;
        if (! $work) {
            return null;
        }
        $dates = array_filter([
            $work->stages()->whereNotNull('started_at')->max('started_at'),
            ProductionDailyLog::whereHas('stage', fn ($q) => $q->where('work_order_id', $work->id))->max('work_date'),
            QcSubmission::whereHas('stage', fn ($q) => $q->where('work_order_id', $work->id))->max('created_at'),
            OutputHandover::where('work_order_id', $work->id)->max('created_at'),
        ]);

        return $dates ? \Carbon\Carbon::parse(max($dates))->startOfDay() : null;
    }

    public function resource()
    {
        return $this->belongsTo(ScheduleResource::class, 'schedule_resource_id');
    }

    public function order()
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function productionRequest()
    {
        return $this->belongsTo(ProductionRequest::class, 'production_request_id');
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    public function allocations()
    {
        return $this->hasMany(ScheduleAllocation::class, 'schedule_slot_id')->orderBy('work_date');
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

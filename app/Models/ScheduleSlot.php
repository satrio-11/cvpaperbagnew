<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

class ScheduleSlot extends Record
{
    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'material_due_date' => 'date', 'expires_at' => 'datetime',
            'auto_proposed' => 'boolean', 'confirmed_at' => 'datetime', 'preparation_date' => 'date'];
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

    public static function forSource(?Order $order, ?ProductionRequest $request = null): Builder
    {
        return $order
            ? self::query()->where('order_id', $order->id)->where('order_version', $order->version)->whereNull('production_request_id')
            : self::query()->whereNull('order_id')->where('production_request_id', $request?->id);
    }

    public static function confirmedFor(?Order $order, ?ProductionRequest $request = null): ?self
    {
        if (! $order && ! $request) {
            return null;
        }

        return self::forSource($order, $request)->where('status', 'confirmed')->whereNotNull('confirmed_by')->latest('id')->first();
    }

    public function scopeActive($query)
    {
        return $query->where(fn ($q) => $q->where('status', 'confirmed')->orWhere(fn ($t) => $t->where('status', 'tentative')->where('expires_at', '>', now())));
    }

    public function scopeReservesCapacity(Builder $query): Builder
    {
        return $query->active()->where(fn ($slots) => $slots->where('status', 'confirmed')->orWhere('auto_proposed', false));
    }
}

<?php

namespace App\Models;

use Illuminate\Support\Carbon;

class MaterialDelivery extends Record
{
    protected $table = 'pengiriman_bahan';

    protected function casts(): array
    {
        return [
            'scheduled_date' => 'date',
            'is_additional' => 'boolean',
            'dispatched_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function dispatcher()
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }

    public function canceller()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function items()
    {
        return $this->hasMany(MaterialDeliveryItem::class, 'material_delivery_id');
    }

    public function transfers()
    {
        return $this->hasMany(MaterialTransfer::class, 'material_delivery_id');
    }

    public function getStatusCodeAttribute(): string
    {
        if ($this->cancelled_at) {
            return 'cancelled';
        }
        if (! $this->dispatched_at) {
            return 'scheduled';
        }
        $lines = $this->transfers->flatMap->lines;
        if ($lines->isEmpty()) {
            return 'in_delivery';
        }
        if ($lines->every(fn ($l) => $l->remaining <= 0)) {
            return 'completed';
        }
        if ($lines->sum(fn ($l) => $l->accepted) > 0 || $lines->sum(fn ($l) => (float) $l->discrepancy_quantity) > 0) {
            return 'partial';
        }

        return 'in_delivery';
    }

    public function getLabelAttribute(): string
    {
        return match ($this->status_code) {
            'cancelled' => 'Dibatalkan',
            'scheduled' => 'Terjadwal',
            'in_delivery' => 'Dalam pengiriman',
            'partial' => 'Diterima sebagian',
            'completed' => 'Diterima lengkap',
        };
    }

    public function getToneAttribute(): string
    {
        return match ($this->status_code) {
            'cancelled' => 'gray',
            'scheduled' => 'blue',
            'in_delivery' => 'yellow',
            'partial' => 'yellow',
            'completed' => 'green',
        };
    }

    public function getHasTransitDiscrepancyAttribute(): bool
    {
        return $this->transfers->flatMap->lines->contains(fn ($l) => (float) $l->discrepancy_quantity > 0);
    }

    public function getSpkCountAttribute(): int
    {
        return $this->items->pluck('work_order_id')->unique()->count();
    }

    public function getMaterialKindCountAttribute(): int
    {
        return $this->items->map(fn ($item) => $item->requirement?->item_id)->filter()->unique()->count();
    }

    public function getTimeRemainingLabelAttribute(): string
    {
        if ($this->cancelled_at) {
            return 'Dibatalkan';
        }
        if ($this->dispatched_at) {
            return 'Dikirim '.$this->dispatched_at->format('d/m H:i');
        }
        $target = Carbon::parse($this->scheduled_date->toDateString().' '.($this->scheduled_time ?: '08:00'));
        $now = now();
        if ($target->isPast()) {
            $hours = max(1, (int) $target->diffInHours($now));

            return $hours >= 24 ? 'Lewat '.intdiv($hours, 24).' hr' : 'Lewat '.$hours.' jam';
        }
        if ($target->isToday()) {
            $mins = (int) $now->diffInMinutes($target);
            if ($mins < 60) {
                return 'Hari ini · '.max(1, $mins).' mnt lagi';
            }

            return 'Hari ini · '.intdiv($mins, 60).' jam lagi';
        }
        if ($target->isTomorrow()) {
            return 'Besok · '.$this->scheduled_time;
        }
        $days = max(1, (int) $now->copy()->startOfDay()->diffInDays($target->copy()->startOfDay()));

        return $days.' hari lagi';
    }
}

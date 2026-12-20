<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

class MaterialRequirement extends Record
{
    public function scopeAwaitingIssue(Builder $query): Builder
    {
        return $query->whereColumn('issued', '<', 'quantity')->whereHas('workOrder', fn ($works) => $works
            ->where('status', '!=', 'closed')
            ->whereHas('productionRequest', fn ($requests) => $requests->where(fn ($sources) => $sources
                ->where('type', 'restock')->orWhereHas('orderLine.order', fn ($orders) => $orders->where('status', 'confirmed')))));
    }

    public function getUnreconciledAttribute(): float
    {
        return round($this->issued - $this->consumed - $this->waste - $this->returned, 3);
    }

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

class MaterialRequirement extends Record
{
    protected function casts(): array
    {
        return ['dasar_perhitungan' => 'array'];
    }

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

    public function getInitialAttribute(): float
    {
        return (float) ($this->initial_quantity ?? $this->quantity);
    }

    public function getInitialRemainingAttribute(): float
    {
        return max(0.0, round($this->initial - $this->issued, 3));
    }

    public function additions()
    {
        return $this->hasMany(MaterialAddition::class);
    }

    public function transferLines()
    {
        return $this->hasMany(MaterialTransferLine::class);
    }

    public function getAcceptedInitialAttribute(): float
    {
        return round((float) $this->transferLines()->whereNull('material_addition_id')->with('receipts')->get()->sum('accepted'), 3);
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

<?php

namespace App\Models;

class OutputHandover extends Record
{
    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function receipts()
    {
        return $this->hasMany(OutputReceipt::class);
    }

    public function getRemainingAttribute(): int
    {
        return max(0, $this->quantity - $this->receipts->sum('quantity'));
    }
}

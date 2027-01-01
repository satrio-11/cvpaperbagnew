<?php

namespace App\Models;

class OutputHandover extends Record
{
    protected $table = 'serah_hasil_produksi';

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function receipts()
    {
        return $this->hasMany(OutputReceipt::class, 'output_handover_id');
    }

    public function getRemainingAttribute(): int
    {
        return max(0, $this->quantity - $this->receipts->sum('quantity'));
    }
}

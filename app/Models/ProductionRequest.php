<?php

namespace App\Models;

class ProductionRequest extends Record
{
    protected $table = 'kebutuhan_produksi';

    public function item()
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    public function orderLine()
    {
        return $this->belongsTo(OrderLine::class, 'order_line_id');
    }

    public function workOrders()
    {
        return $this->hasMany(WorkOrder::class, 'production_request_id');
    }

    public function getRemainingAttribute(): int
    {
        return max(0, $this->quantity - $this->workOrders->sum(fn ($w) => $w->status === 'closed' ? $w->received : $w->quantity));
    }
}

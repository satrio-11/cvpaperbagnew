<?php

namespace App\Models;

class OrderLine extends Record
{
    protected $table = 'detail_pesanan';

    public function order()
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function item()
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    public function reservation()
    {
        return $this->hasOne(Reservation::class, 'order_line_id');
    }

    public function productionRequest()
    {
        return $this->hasOne(ProductionRequest::class, 'order_line_id');
    }
}

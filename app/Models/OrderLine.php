<?php

namespace App\Models;

class OrderLine extends Record
{
    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function reservation()
    {
        return $this->hasOne(Reservation::class);
    }

    public function productionRequest()
    {
        return $this->hasOne(ProductionRequest::class);
    }
}

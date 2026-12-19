<?php

namespace App\Models;

class Shipment extends Record
{
    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function lines()
    {
        return $this->hasMany(ShipmentLine::class);
    }
}

<?php

namespace App\Models;

class ShipmentLine extends Record
{
    public $timestamps = false;

    public function orderLine()
    {
        return $this->belongsTo(OrderLine::class);
    }

    public function shipment()
    {
        return $this->belongsTo(Shipment::class);
    }
}

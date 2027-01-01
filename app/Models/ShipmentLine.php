<?php

namespace App\Models;

class ShipmentLine extends Record
{
    protected $table = 'detail_penyerahan';

    public $timestamps = false;

    public function orderLine()
    {
        return $this->belongsTo(OrderLine::class, 'order_line_id');
    }

    public function shipment()
    {
        return $this->belongsTo(Shipment::class, 'shipment_id');
    }
}

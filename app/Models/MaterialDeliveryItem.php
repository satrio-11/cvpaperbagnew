<?php

namespace App\Models;

class MaterialDeliveryItem extends Record
{
    protected $table = 'detail_pengiriman_bahan';

    public function delivery()
    {
        return $this->belongsTo(MaterialDelivery::class, 'material_delivery_id');
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    public function requirement()
    {
        return $this->belongsTo(MaterialRequirement::class, 'material_requirement_id');
    }

    public function addition()
    {
        return $this->belongsTo(MaterialAddition::class, 'material_addition_id');
    }
}

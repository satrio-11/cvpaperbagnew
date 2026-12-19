<?php

namespace App\Models;

class MaterialRequirement extends Record
{
    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class);
    }
}

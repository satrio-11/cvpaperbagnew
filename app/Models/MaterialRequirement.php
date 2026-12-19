<?php

namespace App\Models;

class MaterialRequirement extends Record
{
    public function getUnreconciledAttribute(): float
    {
        return round($this->issued - $this->consumed - $this->waste - $this->returned, 3);
    }

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class);
    }
}

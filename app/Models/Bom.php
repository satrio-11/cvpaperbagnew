<?php

namespace App\Models;

class Bom extends Record
{
    public $timestamps = false;

    public function quantityFor(int $target): float
    {
        return ceil(round((float) $this->per_unit * $target * 1000, 6)) / 1000;
    }

    public function material()
    {
        return $this->belongsTo(Item::class, 'material_id');
    }
}

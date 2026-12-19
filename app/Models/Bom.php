<?php

namespace App\Models;

class Bom extends Record
{
    public $timestamps = false;

    public function material()
    {
        return $this->belongsTo(Item::class, 'material_id');
    }
}

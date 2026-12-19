<?php

namespace App\Models;

class Item extends Record
{
    public function getAvailableAttribute(): float
    {
        return round($this->stock - $this->reserved, 3);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function bom()
    {
        return $this->hasMany(Bom::class);
    }

    public function movements()
    {
        return $this->hasMany(StockMovement::class);
    }
}

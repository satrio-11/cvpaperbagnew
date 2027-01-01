<?php

namespace App\Models;

class StockMovement extends Record
{
    protected $table = 'mutasi_persediaan';

    public function item()
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

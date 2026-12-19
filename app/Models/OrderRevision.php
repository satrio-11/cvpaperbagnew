<?php

namespace App\Models;

class OrderRevision extends Record
{
    protected function casts(): array
    {
        return ['proposal' => 'array'];
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}

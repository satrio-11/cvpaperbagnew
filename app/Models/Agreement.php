<?php

namespace App\Models;

class Agreement extends Record
{
    protected function casts(): array
    {
        return ['snapshot' => 'array', 'agreed_at' => 'datetime'];
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}

<?php

namespace App\Models;

class OrderDesignDraft extends Record
{
    protected function casts(): array
    {
        return ['estimated_start' => 'date', 'estimated_end' => 'date'];
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}

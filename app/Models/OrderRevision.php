<?php

namespace App\Models;

class OrderRevision extends Record
{
    protected $table = 'revisi_pesanan';

    protected function casts(): array
    {
        return ['proposal' => 'array'];
    }

    public function order()
    {
        return $this->belongsTo(Order::class, 'order_id');
    }
}

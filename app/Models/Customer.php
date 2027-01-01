<?php

namespace App\Models;

class Customer extends Record
{
    protected $table = 'pelanggan';

    public function orders()
    {
        return $this->hasMany(Order::class, 'customer_id');
    }
}

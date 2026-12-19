<?php

namespace App\Models;

class Customer extends Record
{
    public function orders()
    {
        return $this->hasMany(Order::class);
    }
}

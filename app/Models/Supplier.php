<?php

namespace App\Models;

class Supplier extends Record
{
    public function purchases()
    {
        return $this->hasMany(PurchaseOrder::class);
    }
}

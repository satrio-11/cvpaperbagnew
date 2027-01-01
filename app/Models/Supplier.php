<?php

namespace App\Models;

class Supplier extends Record
{
    protected $table = 'pemasok';

    public function purchases()
    {
        return $this->hasMany(PurchaseOrder::class, 'supplier_id');
    }
}

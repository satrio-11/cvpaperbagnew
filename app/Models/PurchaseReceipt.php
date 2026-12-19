<?php

namespace App\Models;

class PurchaseReceipt extends Record
{
    public function purchaseLine()
    {
        return $this->belongsTo(PurchaseLine::class);
    }
}

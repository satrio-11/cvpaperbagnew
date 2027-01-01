<?php

namespace App\Models;

class PurchaseLine extends Record
{
    protected $table = 'detail_pembelian';

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function item()
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    public function receipts()
    {
        return $this->hasMany(PurchaseReceipt::class, 'purchase_line_id');
    }
}

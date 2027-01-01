<?php

namespace App\Models;

class PurchaseReceipt extends Record
{
    protected $table = 'penerimaan_pembelian';

    public function getNumberAttribute(): string
    {
        return 'PB-'.str_pad((string) $this->id, 8, '0', STR_PAD_LEFT);
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function purchaseLine()
    {
        return $this->belongsTo(PurchaseLine::class, 'purchase_line_id');
    }
}

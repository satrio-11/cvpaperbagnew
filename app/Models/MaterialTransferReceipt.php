<?php

namespace App\Models;

class MaterialTransferReceipt extends Record
{
    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}

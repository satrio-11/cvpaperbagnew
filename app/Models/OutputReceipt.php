<?php

namespace App\Models;

class OutputReceipt extends Record
{
    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}

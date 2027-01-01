<?php

namespace App\Models;

class MaterialReturnReceipt extends Record
{
    protected $table = 'penerimaan_pengembalian_bahan';

    public function line()
    {
        return $this->belongsTo(MaterialReturnLine::class, 'material_return_line_id');
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}

<?php

namespace App\Models;

class MaterialTransferReceipt extends Record
{
    protected $table = 'penerimaan_serah_bahan';

    public function line()
    {
        return $this->belongsTo(MaterialTransferLine::class, 'material_transfer_line_id');
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}

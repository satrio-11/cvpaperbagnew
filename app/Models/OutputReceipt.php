<?php

namespace App\Models;

class OutputReceipt extends Record
{
    protected $table = 'penerimaan_hasil_produksi';

    public function handover()
    {
        return $this->belongsTo(OutputHandover::class, 'output_handover_id');
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}

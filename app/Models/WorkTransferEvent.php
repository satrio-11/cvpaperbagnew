<?php

namespace App\Models;

class WorkTransferEvent extends Record
{
    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}

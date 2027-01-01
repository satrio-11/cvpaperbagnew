<?php

namespace App\Models;

class InterdivisionNotification extends Record
{
    protected $table = 'notifikasi_antardivisi';

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}

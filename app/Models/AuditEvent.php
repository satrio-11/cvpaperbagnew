<?php

namespace App\Models;

class AuditEvent extends Record
{
    protected $table = 'jejak_audit';

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

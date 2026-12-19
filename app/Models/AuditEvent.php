<?php

namespace App\Models;

class AuditEvent extends Record
{
    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

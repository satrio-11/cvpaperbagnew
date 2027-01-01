<?php

namespace App\Models;

class Payment extends Record
{
    protected $table = 'pembayaran';

    public const STATUSES = ['pending' => 'Menunggu konfirmasi', 'verified' => 'Terkonfirmasi', 'rejected' => 'Ditolak'];

    public function getStatusLabelAttribute(): string
    {
        return $this->status === 'verified'
            ? ($this->kind === 'refund' ? 'Dikembalikan' : 'Diterima')
            : self::STATUSES[$this->status];
    }

    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }

    public function order()
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}

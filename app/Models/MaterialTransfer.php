<?php

namespace App\Models;

class MaterialTransfer extends Record
{
    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function lines()
    {
        return $this->hasMany(MaterialTransferLine::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function issuer()
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function getLabelAttribute(): string
    {
        if ($this->cancelled_at) {
            return 'Dibatalkan';
        }
        return ! $this->issued_at ? 'Disiapkan' : ($this->lines->every(fn ($l) => $l->remaining <= 0) ? 'Diterima Produksi' : 'Menunggu penerimaan Produksi');
    }
}

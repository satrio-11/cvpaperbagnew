<?php

namespace App\Models;

class MaterialTransfer extends Record
{
    protected $table = 'serah_bahan';

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    public function delivery()
    {
        return $this->belongsTo(MaterialDelivery::class, 'material_delivery_id');
    }

    public function lines()
    {
        return $this->hasMany(MaterialTransferLine::class, 'material_transfer_id');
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
        if (! $this->issued_at) {
            return 'Disiapkan';
        }
        if ($this->lines->every(fn ($l) => $l->remaining <= 0)) {
            return $this->lines->contains(fn ($l) => (float) $l->discrepancy_quantity > 0)
                ? 'Selesai dengan selisih transit'
                : 'Bahan lengkap';
        }
        if ($this->lines->sum(fn ($l) => $l->accepted) > 0) {
            return 'Diterima sebagian';
        }

        return 'Menunggu konfirmasi penerimaan';
    }
}

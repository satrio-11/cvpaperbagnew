<?php

namespace App\Models;

class MaterialTransfer extends Record
{
    public const STATUSES = [
        'pending' => 'Menunggu konfirmasi Produksi',
        'received' => 'Diterima Produksi',
        'discrepancy' => 'Selisih penerimaan',
    ];

    protected function casts(): array
    {
        return [
            'issued_quantity' => 'float',
            'received_quantity' => 'float',
            'discrepancy_quantity' => 'float',
            'issued_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function requirement()
    {
        return $this->belongsTo(MaterialRequirement::class, 'material_requirement_id');
    }

    public function addition()
    {
        return $this->belongsTo(MaterialAddition::class, 'material_addition_id');
    }

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function issuer()
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function getLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}

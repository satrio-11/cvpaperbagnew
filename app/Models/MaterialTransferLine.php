<?php

namespace App\Models;

class MaterialTransferLine extends Record
{
    protected $table = 'detail_serah_bahan';

    public const DISPOSITIONS = [
        'waste' => 'Rusak / hilang transit (beban waste SPK)',
        'shortage' => 'Selisih kurang transit (kurang kirim / hilang di jalan)',
    ];

    protected function casts(): array
    {
        return ['discrepancy_resolved_at' => 'datetime'];
    }

    public function transfer()
    {
        return $this->belongsTo(MaterialTransfer::class, 'material_transfer_id');
    }

    public function requirement()
    {
        return $this->belongsTo(MaterialRequirement::class, 'material_requirement_id');
    }

    public function addition()
    {
        return $this->belongsTo(MaterialAddition::class, 'material_addition_id');
    }

    public function receipts()
    {
        return $this->hasMany(MaterialTransferReceipt::class, 'material_transfer_line_id');
    }

    public function resolver()
    {
        return $this->belongsTo(User::class, 'discrepancy_resolved_by');
    }

    public function getAcceptedAttribute(): float
    {
        return round((float) $this->receipts->sum('quantity'), 3);
    }

    public function getDiscrepancyLabelAttribute(): ?string
    {
        return self::DISPOSITIONS[$this->discrepancy_disposition] ?? null;
    }

    public function getRemainingAttribute(): float
    {
        return max(0.0, round((float) $this->quantity - $this->accepted - (float) $this->discrepancy_quantity, 3));
    }
}

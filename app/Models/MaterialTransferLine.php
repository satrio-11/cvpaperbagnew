<?php

namespace App\Models;

class MaterialTransferLine extends Record
{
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
        return $this->hasMany(MaterialTransferReceipt::class);
    }

    public function getAcceptedAttribute(): float
    {
        return round((float) $this->receipts->sum('quantity'), 3);
    }

    public function getRemainingAttribute(): float
    {
        return max(0, round($this->quantity - $this->accepted, 3));
    }
}

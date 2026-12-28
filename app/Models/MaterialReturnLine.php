<?php

namespace App\Models;

class MaterialReturnLine extends Record
{
    public function materialReturn()
    {
        return $this->belongsTo(MaterialReturn::class);
    }

    public function requirement()
    {
        return $this->belongsTo(MaterialRequirement::class, 'material_requirement_id');
    }

    public function receipts()
    {
        return $this->hasMany(MaterialReturnReceipt::class)->orderBy('id');
    }

    public function getRemainingAttribute(): float
    {
        return max(0.0, round((float) $this->quantity - (float) $this->received, 3));
    }
}

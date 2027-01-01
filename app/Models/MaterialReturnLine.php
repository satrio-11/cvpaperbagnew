<?php

namespace App\Models;

class MaterialReturnLine extends Record
{
    protected $table = 'detail_pengembalian_bahan';

    public function materialReturn()
    {
        return $this->belongsTo(MaterialReturn::class, 'material_return_id');
    }

    public function requirement()
    {
        return $this->belongsTo(MaterialRequirement::class, 'material_requirement_id');
    }

    public function receipts()
    {
        return $this->hasMany(MaterialReturnReceipt::class, 'material_return_line_id')->orderBy('id');
    }

    public function getRemainingAttribute(): float
    {
        return max(0.0, round((float) $this->quantity - (float) $this->received, 3));
    }
}

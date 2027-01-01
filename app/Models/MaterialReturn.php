<?php

namespace App\Models;

class MaterialReturn extends Record
{
    protected $table = 'pengembalian_bahan';

    protected function casts(): array
    {
        return ['cancelled_at' => 'datetime'];
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    public function lines()
    {
        return $this->hasMany(MaterialReturnLine::class, 'material_return_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function canceller()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function getRemainingAttribute(): float
    {
        return round((float) $this->lines->sum(fn ($line) => $line->remaining), 3);
    }

    public function getLabelAttribute(): string
    {
        if ($this->cancelled_at) {
            return 'Dibatalkan';
        }
        $receivedTotal = round((float) $this->lines->sum('received'), 3);
        $requestedTotal = round((float) $this->lines->sum('quantity'), 3);

        return $receivedTotal >= $requestedTotal
            ? 'Diterima Gudang'
            : ($receivedTotal > 0 ? 'Diterima sebagian' : 'Menunggu penerimaan Gudang');
    }
}

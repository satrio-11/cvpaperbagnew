<?php

namespace App\Models;

class PurchaseOrder extends Record
{
    protected function casts(): array
    {
        return ['expected_date' => 'date'];
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function lines()
    {
        return $this->hasMany(PurchaseLine::class);
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function getLabelAttribute(): string
    {
        return ['approval' => 'Menunggu pengecualian', 'ordered' => 'Dipesan', 'partial' => 'Diterima sebagian', 'completed' => 'Selesai', 'closed' => 'Ditutup'][$this->status] ?? $this->status;
    }
}

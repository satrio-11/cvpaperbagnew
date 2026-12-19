<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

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

    public const RELEASED = ['ordered', 'partial', 'completed', 'closed'];

    public const STATUSES = [
        'requested' => 'Menunggu verifikasi Asisten', 'approval' => 'Menunggu verifikasi Asisten',
        'verified' => 'Menunggu persetujuan Pimpinan', 'supplier' => 'Disetujui · siapkan pengiriman PO',
        'rejected' => 'Permintaan ditolak', 'ordered' => 'Dipesan', 'partial' => 'Diterima sebagian',
        'completed' => 'Selesai', 'closed' => 'Ditutup',
    ];

    public function scopeReleased(Builder $query): Builder
    {
        return $query->whereIn('status', self::RELEASED);
    }

    public function getLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}

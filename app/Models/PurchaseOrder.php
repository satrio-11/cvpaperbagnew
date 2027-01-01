<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

class PurchaseOrder extends Record
{
    protected $table = 'pesanan_pembelian';

    protected function casts(): array
    {
        return ['expected_date' => 'date'];
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function lines()
    {
        return $this->hasMany(PurchaseLine::class, 'purchase_order_id');
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    public const RELEASED = ['ordered', 'partial', 'completed', 'closed'];
    public const AWAITING_APPROVAL = ['requested', 'approval', 'verified'];
    public const OPEN_SENT = ['ordered', 'partial'];
    public const OPEN_UNSENT = [...self::AWAITING_APPROVAL, 'supplier'];

    public const STATUSES = [
        'requested' => 'Menunggu persetujuan Asisten', 'approval' => 'Menunggu persetujuan Asisten',
        'verified' => 'Menunggu persetujuan Asisten', 'supplier' => 'Disetujui · siap dikirim ke supplier',
        'rejected' => 'Permintaan ditolak', 'ordered' => 'Dipesan', 'partial' => 'Diterima sebagian',
        'completed' => 'Selesai', 'closed' => 'Ditutup',
    ];

    public function scopeReleased(Builder $query): Builder
    {
        return $query->whereIn('status', self::RELEASED);
    }

    public function scopeAwaitingApproval(Builder $query): Builder
    {
        return $query->whereIn('status', self::AWAITING_APPROVAL);
    }

    public function getLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}

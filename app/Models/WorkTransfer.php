<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

class WorkTransfer extends Record
{
    public const KINDS = [
        'initial' => 'Bahan awal',
        'addition' => 'Bahan tambahan',
        'output' => 'Hasil lolos QC final',
        'return' => 'Sisa bahan',
    ];

    public const EVENTS = [
        'prepare' => 'Disiapkan', 'send' => 'Keluar', 'receive' => 'Diterima baik',
        'received_partial' => 'Selisih dicatat', 'returned' => 'Selisih kembali ke stok',
        'lost' => 'Selisih hilang / rusak', 'cancel' => 'Persiapan dibatalkan',
    ];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function work()
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    public function material()
    {
        return $this->belongsTo(MaterialRequirement::class, 'material_requirement_id');
    }

    public function addition()
    {
        return $this->belongsTo(MaterialAddition::class, 'material_addition_id');
    }

    public function operatorIsReceiver(): bool
    {
        return in_array($this->kind, ['initial', 'addition'], true);
    }

    public function events()
    {
        return $this->hasMany(WorkTransferEvent::class)->orderBy('id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('cancelled_at')->whereRaw('quantity > received + resolved');
    }

    public function getRemainingAttribute(): float
    {
        return round(max(0, $this->quantity - $this->received - $this->resolved), 3);
    }

    public function getLabelAttribute(): string
    {
        return match (true) {
            $this->cancelled_at !== null => 'Dibatalkan',
            $this->sent_at === null => 'Disiapkan',
            $this->remaining <= 0 && $this->resolved > 0 => 'Selisih diselesaikan',
            $this->remaining <= 0 => 'Diterima lengkap',
            $this->received > 0 => 'Diterima sebagian',
            $this->events->contains('action', 'received_partial') => 'Ada selisih',
            default => 'Menunggu penerimaan',
        };
    }
}

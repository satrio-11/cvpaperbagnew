<?php

namespace App\Models;

class Stage extends Record
{
    public const PRODUCTION_STAGES = ['Potong & persiapan', 'Cetak', 'Finishing pelipat', 'Finishing penali', 'Sebelum packing'];

    public const QC_CHECKPOINTS = ['Finishing pelipat', 'Finishing penali', 'Sebelum packing'];

    protected function casts(): array
    {
        return ['is_final' => 'boolean', 'requires_qc' => 'boolean', 'started_at' => 'datetime'];
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function submissions()
    {
        return $this->hasMany(QcSubmission::class);
    }

    public function remainingFresh(int $capacity): int
    {
        return max(0, $capacity - $this->submissions->whereNull('parent_id')->sum('quantity'));
    }

    public function getPassedAttribute(): int
    {
        return (int) $this->submissions->sum('passed');
    }

    public function getPendingAttribute(): int
    {
        return (int) $this->submissions->sum(fn ($q) => $q->quantity - $q->reviewed);
    }

    public function getReworkAttribute(): int
    {
        return (int) $this->submissions->sum(fn ($q) => $q->failed - $q->scrapped - $this->submissions->where('parent_id', $q->id)->sum('quantity'));
    }
}

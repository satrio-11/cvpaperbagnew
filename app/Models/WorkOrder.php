<?php

namespace App\Models;

class WorkOrder extends Record
{
    protected function casts(): array
    {
        return ['start_date' => 'date', 'due_date' => 'date'];
    }

    public function productionRequest()
    {
        return $this->belongsTo(ProductionRequest::class);
    }

    public function agreement()
    {
        return $this->belongsTo(Agreement::class);
    }

    public function operator()
    {
        return $this->belongsTo(User::class, 'operator_id');
    }

    public function materials()
    {
        return $this->hasMany(MaterialRequirement::class);
    }

    public function stages()
    {
        return $this->hasMany(Stage::class)->orderBy('position');
    }

    public function getFinalPassedAttribute(): int
    {
        return $this->stages->firstWhere('is_final', true)?->passed ?? 0;
    }

    public function getLabelAttribute(): string
    {
        if ($this->status === 'closed') {
            return 'Selesai';
        }
        if ($this->final_passed > $this->received) {
            return 'Siap serah hasil';
        }
        if ($this->stages->sum(fn ($s) => $s->pending) > 0) {
            return 'Menunggu QC';
        }
        if ($this->stages->sum(fn ($s) => $s->rework) > 0) {
            return 'Perlu perbaikan';
        }

        return ['materials' => 'Menunggu bahan', 'ready' => 'Siap dikerjakan', 'running' => 'Diproses'][$this->status] ?? $this->status;
    }
}

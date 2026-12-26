<?php

namespace App\Models;

class WorkOrder extends Record
{
    protected function casts(): array
    {
        return ['start_date' => 'date', 'due_date' => 'date', 'material_due_date' => 'date', 'require_material_handover' => 'boolean'];
    }

    public function productionRequest()
    {
        return $this->belongsTo(ProductionRequest::class);
    }

    public function agreement()
    {
        return $this->belongsTo(Agreement::class);
    }

    public function bomProduct()
    {
        return $this->belongsTo(Item::class, 'bom_item_id');
    }

    public function operator()
    {
        return $this->belongsTo(User::class, 'operator_id');
    }

    public function materials()
    {
        return $this->hasMany(MaterialRequirement::class);
    }

    public function materialAdditions()
    {
        return $this->hasManyThrough(MaterialAddition::class, MaterialRequirement::class);
    }

    public function stages()
    {
        return $this->hasMany(Stage::class)->orderBy('position');
    }

    public function materialTransfers()
    {
        return $this->hasMany(MaterialTransfer::class)->latest('id');
    }

    public function schedule()
    {
        return $this->hasOne(ProductionSchedule::class);
    }

    public function dailyLogs()
    {
        return $this->hasMany(StageDailyLog::class)->orderByDesc('log_date')->orderByDesc('id');
    }

    public function isHeld(): bool
    {
        $order = $this->productionRequest->orderLine?->order;

        return $order !== null && $order->status !== 'confirmed';
    }

    public function hasInitialMaterials(): bool
    {
        return $this->materials->every(fn ($material) => $material->initial_remaining <= 0);
    }

    public function hasConfirmedMaterials(): bool
    {
        if (! $this->require_material_handover) {
            return true;
        }

        $transfers = $this->relationLoaded('materialTransfers')
            ? $this->materialTransfers
            : $this->materialTransfers()->get();

        $initial = $transfers->whereNull('material_addition_id');

        return $initial->isNotEmpty()
            && $initial->every(fn ($t) => in_array($t->status, ['received', 'resolved'], true));
    }

    public function getEstimatedMaterialCostAttribute(): int
    {
        return (int) round($this->materials->sum(fn ($m) => (float) $m->quantity * (int) ($m->item?->cost_price ?? 0)));
    }

    public function stageCapacity(Stage $stage): int
    {
        return $this->stages->firstWhere('position', $stage->position - 1)?->passed ?? ($this->quantity + $this->replacement_quantity);
    }

    public function getScrappedAttribute(): int
    {
        return (int) $this->stages->sum(fn ($stage) => $stage->submissions->sum('scrapped'));
    }

    public function getUnplannedReplacementAttribute(): int
    {
        return max(0, $this->scrapped - $this->replacement_quantity);
    }

    public function replacementMaterialsReady(): bool
    {
        return $this->materialAdditions->where('reason', 'scrap')->every(fn ($addition) => $addition->remaining <= 0);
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
        if ($this->received >= $this->quantity) {
            return 'Hasil diterima Gudang';
        }

        return ['materials' => 'Menunggu bahan', 'ready' => 'Siap dikerjakan', 'running' => 'Diproses'][$this->status] ?? $this->status;
    }
}

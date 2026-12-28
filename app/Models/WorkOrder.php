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

    public function isHeld(): bool
    {
        $order = $this->productionRequest->orderLine?->order;

        return $order !== null && $order->status !== 'confirmed';
    }

    public function hasInitialMaterials(): bool
    {
        return $this->materials->every(fn ($material) => $this->requires_material_receipt
            ? ($material->initial <= 0 || $material->physical_ready_for_initial >= $material->initial)
            : $material->initial_remaining <= 0);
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
        return $this->materialAdditions->where('reason', 'scrap')->every(function ($addition) {
            if ($addition->remaining > 0) {
                return false;
            }

            return ! $this->requires_material_receipt || MaterialTransferLine::where('material_addition_id', $addition->id)
                ->with('receipts')->get()->sum(fn ($line) => $line->accepted + (float) $line->discrepancy_quantity) >= $addition->issued;
        });
    }

    public function materialTransfers()
    {
        return $this->hasMany(MaterialTransfer::class);
    }

    public function materialReturns()
    {
        return $this->hasMany(MaterialReturn::class)->latest('id');
    }

    public function scheduleSlot()
    {
        return $this->hasOne(ScheduleSlot::class);
    }

    public function outputHandovers()
    {
        return $this->hasMany(OutputHandover::class)->latest('id');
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

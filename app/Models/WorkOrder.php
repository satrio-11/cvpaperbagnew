<?php

namespace App\Models;

class WorkOrder extends Record
{
    protected $table = 'spk_produksi';

    protected function casts(): array
    {
        return ['start_date' => 'date', 'due_date' => 'date'];
    }

    public function productionRequest()
    {
        return $this->belongsTo(ProductionRequest::class, 'production_request_id');
    }

    public function agreement()
    {
        return $this->belongsTo(Agreement::class, 'agreement_id');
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
        return $this->hasMany(MaterialRequirement::class, 'work_order_id');
    }

    public function materialAdditions()
    {
        return $this->hasManyThrough(MaterialAddition::class, MaterialRequirement::class, 'work_order_id', 'material_requirement_id');
    }

    public function stages()
    {
        return $this->hasMany(Stage::class, 'work_order_id')->orderBy('position');
    }

    /** Target sudah diterima Gudang, atau SPK sudah ditutup Kepala Produksi. */
    public function scopeProductionDone($query)
    {
        return $query->where(fn ($q) => $q->where('status', 'closed')
            ->orWhere(fn ($full) => $full->where('quantity', '>', 0)->whereColumn('received', '>=', 'quantity')));
    }

    /** Masih perlu dikerjakan Operator, termasuk mencatat pemakaian bahan setelah hasil diterima. */
    public function scopeOpenForOperator($query)
    {
        return $query->where('status', '!=', 'closed')->where(fn ($q) => $q
            ->whereColumn('received', '<', 'quantity')
            ->orWhereHas('materials', fn ($m) => $m->whereRaw('ABS(issued - consumed - waste - transit_loss - returned) >= 0.001')));
    }

    public function getUnrecordedMaterialsAttribute(): int
    {
        return $this->status === 'closed' ? 0 : $this->materials->filter(fn ($material) => $material->unreconciled != 0)->count();
    }

    public function isHeld(): bool
    {
        $order = $this->productionRequest->orderLine?->order;

        return $order !== null && ! in_array($order->status, ['confirmed', 'completed'], true);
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
        return $this->hasMany(MaterialTransfer::class, 'work_order_id');
    }

    public function materialReturns()
    {
        return $this->hasMany(MaterialReturn::class, 'work_order_id')->latest('id');
    }

    public function scheduleSlot()
    {
        return $this->hasOne(ScheduleSlot::class, 'work_order_id');
    }

    public function outputHandovers()
    {
        return $this->hasMany(OutputHandover::class, 'work_order_id')->latest('id');
    }

    public function getFinalPassedAttribute(): int
    {
        return $this->stages->firstWhere('is_final', true)?->passed ?? 0;
    }

    public function pendingQualityCount(): int
    {
        return (int) $this->stages->sum(fn ($stage) => $stage->pending);
    }

    public function activeReworkCount(): int
    {
        return (int) $this->stages->sum(fn ($stage) => $stage->rework);
    }

    public function scrapProposedCount(): int
    {
        return (int) $this->stages->sum(fn ($stage) => $stage->scrap_proposed);
    }

    public function hasHeldQualityUnits(): bool
    {
        return $this->pendingQualityCount() > 0
            || $this->activeReworkCount() > 0
            || $this->scrapProposedCount() > 0
            || $this->unplanned_replacement > 0;
    }

    public function isReadyForOutputHandover(): bool
    {
        return $this->status !== 'closed'
            && ! $this->isHeld()
            && ! $this->hasHeldQualityUnits()
            && $this->quantity > 0
            && $this->final_passed >= $this->quantity;
    }

    public function getHandoverAvailableAttribute(): int
    {
        if (! $this->isReadyForOutputHandover()) {
            return 0;
        }
        $submitted = (int) $this->outputHandovers->sum('quantity');

        return max(0, $this->final_passed - max($submitted, $this->received));
    }

    public function getLabelAttribute(): string
    {
        return \App\Support\ProductionStatus::forWorkOrder($this)['label'];
    }

    public function getStatusToneAttribute(): string
    {
        return \App\Support\ProductionStatus::forWorkOrder($this)['tone'];
    }
}

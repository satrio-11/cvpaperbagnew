<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

class MaterialRequirement extends Record
{
    protected $table = 'kebutuhan_bahan_spk';

    protected function casts(): array
    {
        return ['dasar_perhitungan' => 'array'];
    }

    public function scopeAwaitingIssue(Builder $query): Builder
    {
        return $query->whereColumn('issued', '<', 'quantity')->whereHas('workOrder', fn ($works) => $works
            ->where('status', '!=', 'closed')
            ->whereHas('productionRequest', fn ($requests) => $requests->where(fn ($sources) => $sources
                ->where('type', 'restock')->orWhereHas('orderLine.order', fn ($orders) => $orders->where('status', 'confirmed')))));
    }

    public function getUnreconciledAttribute(): float
    {
        return round((float) $this->issued - (float) $this->consumed - (float) $this->waste - (float) $this->transit_loss - (float) $this->returned, 3);
    }

    public function getTransitWasteAttribute(): float
    {
        return round((float) $this->transferLines()->where('discrepancy_disposition', 'waste')->sum('discrepancy_quantity'), 3);
    }

    public function getProductionWasteAttribute(): float
    {
        return max(0.0, round((float) $this->waste - $this->transit_waste, 3));
    }

    public function getInitialAttribute(): float
    {
        return (float) ($this->initial_quantity ?? $this->quantity);
    }

    public function getInitialRemainingAttribute(): float
    {
        return max(0.0, round($this->initial - $this->issued, 3));
    }

    public function additions()
    {
        return $this->hasMany(MaterialAddition::class, 'material_requirement_id');
    }

    public function transferLines()
    {
        return $this->hasMany(MaterialTransferLine::class, 'material_requirement_id');
    }

    public function returnLines()
    {
        return $this->hasMany(MaterialReturnLine::class, 'material_requirement_id');
    }

    public function getAcceptedInitialAttribute(): float
    {
        return round((float) $this->transferLines()->whereNull('material_addition_id')->with('receipts')->get()->sum('accepted'), 3);
    }

    public function getAcceptedTransitReplacementAttribute(): float
    {
        return round((float) $this->transferLines()
            ->whereHas('addition', fn ($q) => $q->where('reason', 'transit'))
            ->with('receipts')
            ->get()
            ->sum('accepted'), 3);
    }

    public function getPhysicalReadyForInitialAttribute(): float
    {
        return round($this->accepted_initial + $this->accepted_transit_replacement, 3);
    }

    public function getTransitShortfallAttribute(): float
    {
        $initialDiscrepancy = round((float) $this->transferLines()->whereNull('material_addition_id')->sum('discrepancy_quantity'), 3);
        if ($initialDiscrepancy <= 0) {
            return 0.0;
        }

        return max(0.0, round($this->initial - $this->physical_ready_for_initial, 3));
    }

    public function getResolvedTransitInitialAttribute(): float
    {
        return round((float) $this->transferLines()->whereNull('material_addition_id')->with('receipts')->get()
            ->sum(fn ($line) => $line->accepted + (float) $line->discrepancy_quantity), 3);
    }

    public function getOpenReturnPendingAttribute(): float
    {
        return round((float) $this->returnLines()->whereHas('materialReturn', fn ($q) => $q->whereNull('cancelled_at'))->get()
            ->sum(fn ($line) => $line->remaining), 3);
    }

    public function getReturnableAttribute(): float
    {
        if ($this->workOrder->requires_material_receipt) {
            $accepted = round((float) $this->transferLines()->with('receipts')->get()->sum('accepted'), 3);

            return max(0.0, round($accepted - (float) $this->consumed - $this->production_waste - (float) $this->returned - $this->open_return_pending, 3));
        }

        return max(0.0, round($this->unreconciled - $this->open_return_pending, 3));
    }

    /** Perkiraan bahan yang benar-benar terpakai: standar per pcs tanpa cadangan, ditambah bahan tambahan. */
    public function getExpectedUsageAttribute(): float
    {
        $work = $this->workOrder;
        $perUnit = $this->dasar_perhitungan['per_unit_dipilih'] ?? $this->dasar_perhitungan['per_unit'] ?? null;
        $extra = (float) $this->additions()->where('reason', '!=', 'transit')->sum('issued');
        if ($perUnit === null) {
            return round($this->initial + $extra, 3);
        }

        // Pekerjaan yang dihentikan hanya memakai bahan untuk pcs yang sempat dikerjakan.
        $units = $work->isHeld()
            ? min((int) $work->quantity, (int) $work->stages->max(fn ($stage) => $stage->submissions->whereNull('parent_id')->sum('quantity')))
            : (int) $work->quantity;
        $need = round((float) $perUnit * $units, 3);

        return round(($this->item->planningStep() === 1.0 ? ceil($need) : $need) + $extra, 3);
    }

    /** Sisa yang disarankan kembali ke Gudang; setelah pemakaian dicatat berarti seluruh sisanya. */
    public function getSuggestedReturnAttribute(): float
    {
        if ((float) $this->consumed > 0 || $this->production_waste > 0) {
            return $this->returnable;
        }

        return max(0.0, round($this->returnable - $this->expected_usage, 3));
    }

    public function item()
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }
}

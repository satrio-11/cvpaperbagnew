<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

class Item extends Record
{
    public const STOCK_LABELS = ['empty' => 'Habis', 'low' => 'Stok rendah', 'minimum' => 'Batas minimum', 'safe' => 'Aman'];

    public const CATEGORIES = ['Tas Kertas', 'Box & Kemasan', 'Spunbond / Furing'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'bom_updated_at' => 'datetime', 'spesifikasi_bom' => 'array',
            'weight_kg' => 'float', 'cost_price' => 'integer'];
    }

    public function getEstimatedHppAttribute(): int
    {
        if ($this->relationLoaded('bom') && $this->bom->isNotEmpty()) {
            return (int) round($this->bom->sum(function ($line) {
                $unitCost = (int) ($line->material?->cost_price ?? 0);

                return $line->quantityFor(1) * $unitCost;
            }));
        }

        return (int) ($this->cost_price ?? 0);
    }

    public function scopeCategory(Builder $query, ?string $category): Builder
    {
        return $category ? $query->where('category', $category) : $query;
    }

    public function getAvailableAttribute(): float
    {
        return round($this->stock - $this->reserved, 3);
    }

    public function getStockStateAttribute(): string
    {
        return match (true) {
            $this->available <= 0 => 'empty',
            $this->available < (float) $this->minimum => 'low',
            $this->available === (float) $this->minimum => 'minimum',
            default => 'safe',
        };
    }

    public function scopeStockCondition(Builder $query, ?string $condition): Builder
    {
        $available = 'ROUND(stock - reserved, 3)';

        return match ($condition) {
            'empty' => $query->whereRaw("$available <= 0"),
            'low' => $query->whereRaw("$available > 0 AND $available < minimum"),
            'minimum' => $query->whereRaw("$available = minimum AND minimum > 0"),
            'safe' => $query->whereRaw("$available > minimum AND $available > 0"),
            'attention' => $query->whereRaw("($available <= 0 OR $available < minimum)"),
            default => $query,
        };
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function bom()
    {
        return $this->hasMany(Bom::class);
    }

    public function usesWholeUnits(): bool
    {
        return in_array($this->unit, ['lembar', 'pcs', 'buah'], true);
    }

    public function planningStep(): float
    {
        // Gudang juga mencatat potongan lembar dalam satuan pecahan.
        return in_array($this->unit, ['pcs', 'buah'], true) ? 1 : 0.001;
    }

    public function movements()
    {
        return $this->hasMany(StockMovement::class);
    }
}

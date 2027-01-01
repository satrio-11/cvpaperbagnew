<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

class Item extends Record
{
    protected $table = 'barang';

    public const STOCK_LABELS = ['empty' => 'Habis', 'low' => 'Stok rendah', 'minimum' => 'Batas minimum', 'safe' => 'Aman'];

    public const CATALOG_GROUPS = [
        'paper' => ['label' => 'Tas kertas', 'categories' => ['tas-kertas-ready-stock', 'tas-kertas-custom']],
        'fabric' => ['label' => 'Tas kain', 'categories' => ['spunbond-ready-stock']],
        'packaging' => ['label' => 'Kotak & kemasan', 'categories' => ['box-ready-stock', 'box-custom']],
    ];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'bom_updated_at' => 'datetime', 'spesifikasi_bom' => 'array',
            'catalog_metadata' => 'array', 'stock_verified_at' => 'datetime', 'price_verified_at' => 'datetime'];
    }

    public function getSaleVerifiedAttribute(): bool
    {
        return ! $this->catalog_source_id || ($this->stock_verified_at !== null && $this->price_verified_at !== null);
    }

    public function getCatalogGroupAttribute(): ?string
    {
        $categories = $this->catalog_metadata['categories'] ?? [];
        foreach (self::CATALOG_GROUPS as $group) {
            if (array_intersect($group['categories'], $categories)) {
                return $group['label'];
            }
        }

        return null;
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
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function bom()
    {
        return $this->hasMany(Bom::class, 'item_id');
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
        return $this->hasMany(StockMovement::class, 'item_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

class Item extends Record
{
    public const STOCK_LABELS = ['empty' => 'Habis', 'low' => 'Stok rendah', 'minimum' => 'Batas minimum', 'safe' => 'Aman'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'bom_updated_at' => 'datetime'];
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

    public function standardMaterials(int $target): array
    {
        return $this->bom->mapWithKeys(fn (Bom $line) => [$line->material_id => $line->quantityFor($target)])->all();
    }

    public function movements()
    {
        return $this->hasMany(StockMovement::class);
    }
}

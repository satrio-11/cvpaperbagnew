<?php

namespace App\Models;

class Bom extends Record
{
    protected $table = 'standar_bahan_bom';

    public $timestamps = false;

    public function quantityFor(int $target, ?float $reserve = null): float
    {
        $precision = $this->material->usesWholeUnits() ? 1 : 1000;
        $denominator = intdiv(1_000_000_000, $precision);
        $base = (int) round((float) $this->per_unit * 100_000) * $target;
        $factor = 10_000 + (int) round(($reserve ?? (float) $this->cadangan_persen) * 100);
        $whole = intdiv($base, $denominator) * $factor;
        $tail = intdiv(($base % $denominator) * $factor + $denominator - 1, $denominator);

        return ($whole + $tail) / $precision;
    }

    public function material()
    {
        return $this->belongsTo(Item::class, 'material_id');
    }
}

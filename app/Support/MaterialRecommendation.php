<?php

namespace App\Support;

use App\Models\Item;
use App\Models\ProductionRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class MaterialRecommendation
{
    public const FIELDS = [
        'material' => ['Bahan', 150],
        'grammage' => ['Gramatur (gsm)', null],
        'dimensions' => ['Ukuran P × L × T (cm)', 100],
        'print' => ['Cetakan dan warna', 200],
        'handle' => ['Jenis tali', 100],
        'finishing' => ['Finishing', 200],
    ];

    public static function specificationRules(string $prefix): array
    {
        $rules = [];
        foreach (self::FIELDS as $key => [, $limit]) {
            $rules[$prefix.'.'.$key] = $limit ? 'required|string|max:'.$limit : 'required|integer|min:50|max:600';
        }

        return $rules;
    }

    public static function candidates(): Collection
    {
        return Item::where('kind', 'product')->where('active', true)->whereHas('bom')
            ->with('bom.material')->orderBy('name')->get();
    }

    public static function specification(ProductionRequest $need): array
    {
        $order = $need->orderLine?->order;

        return $order?->current_agreement?->snapshot['specification'] ?? $order?->specification ?? [];
    }

    public static function differences(array $requested, ?array $standard): array
    {
        $result = [];
        foreach (self::FIELDS as $key => [$label]) {
            $actual = self::normalize($requested[$key] ?? '', $key);
            $expected = self::normalize($standard[$key] ?? '', $key);
            if ($actual === '' || $expected === '' || $actual !== $expected) {
                $result[] = $label;
            }
        }

        return $result;
    }

    public static function automatic(ProductionRequest $need, Collection $candidates): ?Item
    {
        $specification = self::specification($need);
        $matches = $candidates->filter(fn (Item $product) => $product->spesifikasi_bom
            && ! self::differences($specification, $product->spesifikasi_bom));

        return $matches->firstWhere('id', $need->orderLine?->order?->produk_acuan_id)
            ?? $matches->firstWhere('id', $specification['master_product_id'] ?? null)
            ?? ($matches->count() === 1 ? $matches->first() : null);
    }

    public static function mappedRates(array $specification, Collection $candidates): Collection
    {
        $mapping = ['material_item_id' => ['material', 'grammage', 'dimensions'], 'handle_item_id' => ['handle']];
        $rates = collect();
        foreach ($mapping as $mappingKey => $keys) {
            $id = (int) ($specification[$mappingKey] ?? 0);
            if (! $id) {
                continue;
            }
            $matching = $candidates->filter(function (Item $product) use ($keys, $specification, $mappingKey, $id) {
                $standard = $product->spesifikasi_bom ?? [];

                return (int) ($standard[$mappingKey] ?? 0) === $id && collect($keys)->every(fn ($key) =>
                    self::normalize($specification[$key] ?? '', $key) === self::normalize($standard[$key] ?? '', $key));
            })->flatMap(fn (Item $product) => $product->bom->where('material_id', $id))
                ->unique(fn ($rate) => [(float) $rate->per_unit, (float) $rate->cadangan_persen]);
            if ($matching->count() === 1 && $matching->first()->material?->active) {
                $rates->put($id, $matching->first());
            }
        }

        return $rates;
    }

    public static function fingerprint(Item $product): string
    {
        return hash('sha256', json_encode([$product->id, $product->spesifikasi_bom, $product->bom->sortBy('material_id')->values()
            ->map(fn ($line) => [$line->material_id, $line->per_unit, $line->cadangan_persen, $line->catatan, $line->material->unit])]));
    }

    public static function normalize(string $value, string $key): string
    {
        $value = Str::lower(Str::squish($value));

        if ($key !== 'dimensions') {
            return $value;
        }

        $value = preg_replace('/\s*[×x]\s*/u', 'x', $value);
        $value = preg_replace_callback('/\d+[.,]\d+/', fn ($number) => rtrim(rtrim(str_replace(',', '.', $number[0]), '0'), '.'), $value);

        return preg_match('/^\d+(?:\.\d+)?x\d+(?:\.\d+)?x\d+(?:\.\d+)?(?:\s*cm)?$/', $value)
            ? preg_replace('/\s*cm$/', '', $value).' cm' : $value;
    }
}

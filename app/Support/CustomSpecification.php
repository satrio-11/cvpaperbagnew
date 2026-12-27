<?php

namespace App\Support;

use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CustomSpecification
{
    public const OPTIONS = ['material', 'grammage', 'dimensions', 'handle', 'finishing'];

    public static function variants(): Collection
    {
        return MaterialRecommendation::candidates()->filter(fn ($product) => $product->spesifikasi_bom
            && $product->bom->every(fn ($line) => $line->material?->active)
            && collect(self::OPTIONS)->every(fn ($key) => filled($product->spesifikasi_bom[$key] ?? null)))
            ->map(function ($product) {
                $spec = $product->spesifikasi_bom;
                $ids = $product->bom->pluck('material_id')->map(fn ($id) => (int) $id)->all();

                return [
                    'product_id' => $product->id,
                    'labels' => Arr::only($spec, self::OPTIONS),
                    'values' => self::values($spec),
                    'material_item_id' => in_array((int) ($spec['material_item_id'] ?? 0), $ids, true) ? (int) $spec['material_item_id'] : null,
                    'handle_item_id' => in_array((int) ($spec['handle_item_id'] ?? 0), $ids, true) ? (int) $spec['handle_item_id'] : null,
                    'bom_material_ids' => $ids,
                ];
            })->values();
    }

    public static function values(array $spec): array
    {
        $result = [];
        foreach (self::OPTIONS as $key) {
            $result[$key] = MaterialRecommendation::normalize((string) ($spec[$key] ?? ''), $key);
        }

        return $result;
    }

    public static function snapshot(array $submitted, ?int $reference, ?array $previous = null): array
    {
        $values = self::values($submitted);
        if ($previous && self::values($previous) === $values) {
            return array_replace($previous, ['print' => Str::squish($submitted['print'])]);
        }

        $matches = self::variants()->where('values', '===', $values);
        if ($matches->isEmpty()) {
            throw ValidationException::withMessages(['specification.material' =>
                'Kombinasi bahan, gramatur, ukuran, tali, dan finishing belum tersedia pada master BOM aktif. Hubungi Kepala Produksi.']);
        }

        $variant = $matches->firstWhere('product_id', $reference) ?? $matches->first();
        $linked = $variant['product_id'] === $reference || $matches->count() === 1;

        return array_replace($variant['labels'], [
            'grammage' => (int) $variant['labels']['grammage'],
            'dimensions' => $values['dimensions'],
            'print' => Str::squish($submitted['print']),
            'master_product_id' => $linked ? $variant['product_id'] : null,
            'material_item_id' => $linked ? $variant['material_item_id'] : null,
            'handle_item_id' => $linked ? $variant['handle_item_id'] : null,
            'bom_material_ids' => $linked ? $variant['bom_material_ids'] : [],
        ]);
    }
}

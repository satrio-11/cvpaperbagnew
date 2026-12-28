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

    public const CATEGORY_TEMPLATES = [
        'paper' => ['code' => 'TPL-BOM-PAPERBAG', 'label' => 'Paperbag', 'name' => 'BOM Kategori · Paperbag'],
        'packaging' => ['code' => 'TPL-BOM-BOX', 'label' => 'Box & kemasan', 'name' => 'BOM Kategori · Box & kemasan'],
        'fabric' => ['code' => 'TPL-BOM-SPUNBOND', 'label' => 'Tas spunbond / kain', 'name' => 'BOM Kategori · Tas spunbond / kain'],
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

    public static function categoryTemplates(): Collection
    {
        return Item::where('kind', 'bom_template')->with('bom.material')->orderBy('code')->get();
    }

    public static function specification(ProductionRequest $need): array
    {
        $order = $need->orderLine?->order;
        $spec = $order?->current_agreement?->snapshot['specification'] ?? $order?->specification ?? [];
        if (empty($spec) && $need->item) {
            $spec = array_filter([
                'material' => $need->item->spesifikasi_bom['material'] ?? $need->item->material,
                'grammage' => $need->item->spesifikasi_bom['grammage'] ?? null,
                'dimensions' => $need->item->spesifikasi_bom['dimensions'] ?? $need->item->dimensions,
                'print' => $need->item->spesifikasi_bom['print'] ?? null,
                'handle' => $need->item->spesifikasi_bom['handle'] ?? null,
                'finishing' => $need->item->spesifikasi_bom['finishing'] ?? null,
            ], fn ($v) => $v !== null && $v !== '');
        }

        return $spec;
    }

    public static function categoryFor(ProductionRequest $need, array $spec = []): ?string
    {
        $item = $need->item;
        $ref = $need->orderLine?->order?->referenceProduct;
        $categories = array_merge(
            $item?->catalog_metadata['categories'] ?? [],
            $ref?->catalog_metadata['categories'] ?? []
        );

        foreach (Item::CATALOG_GROUPS as $key => $group) {
            if (array_intersect($group['categories'], $categories)) {
                return $key;
            }
        }

        $haystack = Str::lower(trim(($spec['material'] ?? '').' '.($item?->name ?? '').' '.($item?->material ?? '')));
        if (Str::contains($haystack, ['box', 'kotak', 'hampers', 'duplex', 'corrugated', 'e-flute', 'karton'])) {
            return 'packaging';
        }
        if (Str::contains($haystack, ['spunbond', 'furing', 'kain', 'kanvas', 'blacu', 'tote'])) {
            return 'fabric';
        }
        if (Str::contains($haystack, ['paperbag', 'tas kertas', 'kraft', 'ivory', 'art paper', 'art carton'])) {
            return 'paper';
        }

        return null;
    }

    public static function isAmbiguousMaterial(?string $material): bool
    {
        if (! $material) {
            return false;
        }

        return str_contains($material, '/');
    }

    public static function needsHandle(array $spec, ?string $category): bool
    {
        if ($category === 'packaging') {
            return false;
        }
        $handle = Str::lower(Str::squish((string) ($spec['handle'] ?? '')));
        if ($handle === '') {
            // Default to true for paper/fabric when handle is unspecified (preserves legacy Paperbag 3-QC expectations)
            return true;
        }

        return ! Str::contains($handle, ['tanpa tali', 'tidak ada', 'none', 'tanpa pegangan']) && ! in_array($handle, ['-', '—'], true);
    }

    public static function needsPrint(array $spec): bool
    {
        $print = Str::lower(Str::squish((string) ($spec['print'] ?? '')));
        if ($print === '') {
            return true;
        }

        return ! Str::contains($print, ['polos', 'tanpa cetak', 'tidak ada cetak', 'tanpa sablon']) && ! in_array($print, ['-', '—'], true);
    }

    public static function filterApplicableLines(Collection $lines, array $spec, ?string $category): Collection
    {
        $useHandle = self::needsHandle($spec, $category);
        $usePrint = self::needsPrint($spec);

        return $lines->filter(function ($line) use ($useHandle, $usePrint) {
            $name = Str::lower(($line->material?->name ?? '').' '.($line->catatan ?? ''));
            if (! $useHandle && Str::contains($name, ['tali', 'pegangan', 'handle', 'hanya jika menggunakan tali'])) {
                return false;
            }
            if (! $usePrint && Str::contains($name, ['tinta', 'sablon', 'hanya jika cetak'])) {
                return false;
            }

            return true;
        })->values();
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
        if (self::isAmbiguousMaterial($specification['material'] ?? null)) {
            return null;
        }
        $reference = $need->orderLine?->order?->produk_acuan_id;
        if ($reference) {
            $product = $candidates->firstWhere('id', $reference);

            return $product && ! self::differences($specification, $product->spesifikasi_bom) ? $product : null;
        }

        $matches = $candidates->filter(fn (Item $product) => $product->spesifikasi_bom
            && ! self::differences($specification, $product->spesifikasi_bom));

        return $matches->count() === 1 ? $matches->first() : null;
    }

    public static function resolve(ProductionRequest $need, Collection $candidates, $explicitReferenceId = null, bool $manual = false): array
    {
        $spec = self::specification($need);
        $category = self::categoryFor($need, $spec);
        $ambiguous = self::isAmbiguousMaterial($spec['material'] ?? null);

        if ($manual) {
            return [
                'bom' => null,
                'source' => null,
                'source_label' => null,
                'is_estimate' => false,
                'differences' => [],
                'ambiguous_material' => $ambiguous,
                'category' => $category,
                'applicable_lines' => collect(),
            ];
        }

        // Priority 1: Explicit reference selected by user on SPK form
        if ($explicitReferenceId) {
            $picked = $candidates->firstWhere('id', (int) $explicitReferenceId)
                ?? self::categoryTemplates()->firstWhere('id', (int) $explicitReferenceId);
            if ($picked) {
                $isTemplate = $picked->kind === 'bom_template';
                $diffs = (! $isTemplate && $need->type === 'custom')
                    ? self::differences($spec, $picked->spesifikasi_bom)
                    : [];

                return [
                    'bom' => $picked,
                    'source' => $isTemplate ? 'category' : 'reference',
                    'source_label' => $isTemplate
                        ? ($picked->name)
                        : 'BOM produk acuan',
                    'is_estimate' => $isTemplate || ! empty($diffs),
                    'differences' => $diffs,
                    'ambiguous_material' => $ambiguous,
                    'category' => $category,
                    'applicable_lines' => self::filterApplicableLines($picked->bom, $spec, $category),
                ];
            }
        }

        // Priority 1 (implicit): Exact product BOM (e.g. Restock or product with its own BOM)
        if ($need->item && $need->item->bom()->exists()) {
            $item = $need->item->loadMissing('bom.material');

            return [
                'bom' => $item,
                'source' => 'product',
                'source_label' => 'BOM produk',
                'is_estimate' => false,
                'differences' => [],
                'ambiguous_material' => $ambiguous,
                'category' => $category,
                'applicable_lines' => self::filterApplicableLines($item->bom, $spec, $category),
            ];
        }

        // Priority 2: Reference / exact-spec matching product BOM
        $autoProduct = $need->type === 'custom' ? self::automatic($need, $candidates) : null;
        if ($autoProduct) {
            return [
                'bom' => $autoProduct,
                'source' => 'reference',
                'source_label' => 'BOM produk acuan',
                'is_estimate' => false,
                'differences' => [],
                'ambiguous_material' => $ambiguous,
                'category' => $category,
                'applicable_lines' => self::filterApplicableLines($autoProduct->bom, $spec, $category),
            ];
        }

        // Priority 3: Category BOM template (only when available in DB)
        if ($category && isset(self::CATEGORY_TEMPLATES[$category])) {
            $tplCode = self::CATEGORY_TEMPLATES[$category]['code'];
            $template = Item::where('kind', 'bom_template')
                ->where('code', $tplCode)
                ->whereHas('bom')
                ->with('bom.material')
                ->first();
            if ($template) {
                return [
                    'bom' => $template,
                    'source' => 'category',
                    'source_label' => 'BOM kategori '.self::CATEGORY_TEMPLATES[$category]['label'],
                    'is_estimate' => true,
                    'differences' => [],
                    'ambiguous_material' => $ambiguous,
                    'category' => $category,
                    'applicable_lines' => self::filterApplicableLines($template->bom, $spec, $category),
                ];
            }
        }

        return [
            'bom' => null,
            'source' => null,
            'source_label' => null,
            'is_estimate' => false,
            'differences' => [],
            'ambiguous_material' => $ambiguous,
            'category' => $category,
            'applicable_lines' => collect(),
        ];
    }

    public static function fingerprint(Item $product): string
    {
        return hash('sha256', json_encode([$product->id, $product->spesifikasi_bom, $product->bom->sortBy('material_id')->values()
            ->map(fn ($line) => [$line->material_id, $line->per_unit, $line->cadangan_persen, $line->catatan, $line->material->unit])]));
    }

    private static function normalize(string $value, string $key): string
    {
        $value = Str::lower(Str::squish($value));

        return $key === 'dimensions' ? preg_replace('/\s*[×x]\s*/u', 'x', $value) : $value;
    }
}

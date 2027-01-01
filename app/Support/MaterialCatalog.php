<?php

namespace App\Support;

use App\Models\Item;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MaterialCatalog
{
    public const GROUPS = [
        'kertas' => 'Kertas dan karton',
        'kain' => 'Kain',
        'tali' => 'Tali dan pegangan',
        'perekat' => 'Perekat',
        'pendukung' => 'Bahan pendukung',
    ];

    /**
     * Structured material types connecting Master Bahan Baku, Custom dropdowns, and Category BOMs.
     *
     * @var array<string, array{group: string, category: string, unit: string, prefix: string, code_prefix: string, has_grammage: bool, is_primary: bool}>
     */
    public const TYPES = [
        'Kraft cokelat' => ['group' => 'kertas', 'category' => 'paper', 'unit' => 'lembar', 'prefix' => 'Kertas Kraft', 'code_prefix' => 'BB-KRF', 'has_grammage' => true, 'is_primary' => true],
        'Kraft putih' => ['group' => 'kertas', 'category' => 'paper', 'unit' => 'lembar', 'prefix' => 'Kertas Kraft Putih', 'code_prefix' => 'BB-KRP', 'has_grammage' => true, 'is_primary' => true],
        'Art Paper' => ['group' => 'kertas', 'category' => 'paper', 'unit' => 'lembar', 'prefix' => 'Kertas Art Paper', 'code_prefix' => 'BB-ART', 'has_grammage' => true, 'is_primary' => true],
        'Art Carton' => ['group' => 'kertas', 'category' => 'paper', 'unit' => 'lembar', 'prefix' => 'Kertas Art Carton', 'code_prefix' => 'BB-ACT', 'has_grammage' => true, 'is_primary' => true],
        'Ivory' => ['group' => 'kertas', 'category' => 'paper', 'unit' => 'lembar', 'prefix' => 'Kertas Ivory', 'code_prefix' => 'BB-IVR', 'has_grammage' => true, 'is_primary' => true],
        'Duplex' => ['group' => 'kertas', 'category' => 'packaging', 'unit' => 'lembar', 'prefix' => 'Karton Duplex', 'code_prefix' => 'BB-DPX', 'has_grammage' => true, 'is_primary' => true],
        'Kardus gelombang' => ['group' => 'kertas', 'category' => 'packaging', 'unit' => 'lembar', 'prefix' => 'Kardus Gelombang', 'code_prefix' => 'BB-KDG', 'has_grammage' => true, 'is_primary' => true],
        'Spunbond' => ['group' => 'kain', 'category' => 'fabric', 'unit' => 'meter', 'prefix' => 'Kain Spunbond', 'code_prefix' => 'BB-SPN', 'has_grammage' => true, 'is_primary' => true],
        'Furing' => ['group' => 'kain', 'category' => 'fabric', 'unit' => 'meter', 'prefix' => 'Kain Furing', 'code_prefix' => 'BB-FUR', 'has_grammage' => true, 'is_primary' => true],
        'Tali kertas pilin' => ['group' => 'tali', 'category' => 'paper', 'unit' => 'meter', 'prefix' => 'Tali kertas pilin', 'code_prefix' => 'BB-TAL', 'has_grammage' => false, 'is_primary' => false],
        'Tali kur' => ['group' => 'tali', 'category' => 'paper', 'unit' => 'meter', 'prefix' => 'Tali kur', 'code_prefix' => 'BB-TKR', 'has_grammage' => false, 'is_primary' => false],
        'Tali serut' => ['group' => 'tali', 'category' => 'fabric', 'unit' => 'meter', 'prefix' => 'Tali serut', 'code_prefix' => 'BB-TSR', 'has_grammage' => false, 'is_primary' => false],
        'Pita satin' => ['group' => 'tali', 'category' => 'paper', 'unit' => 'meter', 'prefix' => 'Pita satin', 'code_prefix' => 'BB-PTA', 'has_grammage' => false, 'is_primary' => false],
        'Pegangan spunbond' => ['group' => 'tali', 'category' => 'fabric', 'unit' => 'meter', 'prefix' => 'Pegangan spunbond', 'code_prefix' => 'BB-PGS', 'has_grammage' => false, 'is_primary' => false],
        'Lem paperbag' => ['group' => 'perekat', 'category' => 'all', 'unit' => 'kg', 'prefix' => 'Lem paperbag', 'code_prefix' => 'BB-LEM', 'has_grammage' => false, 'is_primary' => false],
        'Lem box' => ['group' => 'perekat', 'category' => 'all', 'unit' => 'kg', 'prefix' => 'Lem box', 'code_prefix' => 'BB-LBX', 'has_grammage' => false, 'is_primary' => false],
        'Benang jahit' => ['group' => 'pendukung', 'category' => 'fabric', 'unit' => 'roll', 'prefix' => 'Benang jahit', 'code_prefix' => 'BB-BNG', 'has_grammage' => false, 'is_primary' => false],
        'Laminasi glossy' => ['group' => 'pendukung', 'category' => 'all', 'unit' => 'meter', 'prefix' => 'Plastik laminasi glossy', 'code_prefix' => 'BB-LMG', 'has_grammage' => false, 'is_primary' => false],
        'Laminasi doff' => ['group' => 'pendukung', 'category' => 'all', 'unit' => 'meter', 'prefix' => 'Plastik laminasi doff', 'code_prefix' => 'BB-LMD', 'has_grammage' => false, 'is_primary' => false],
        'Tinta cetak' => ['group' => 'pendukung', 'category' => 'all', 'unit' => 'liter', 'prefix' => 'Tinta cetak offset', 'code_prefix' => 'BB-TNT', 'has_grammage' => false, 'is_primary' => false],
        'Penguat alas' => ['group' => 'pendukung', 'category' => 'all', 'unit' => 'lembar', 'prefix' => 'Karton penguat alas', 'code_prefix' => 'BB-ALS', 'has_grammage' => false, 'is_primary' => false],
    ];

    public static function isLegacyAmbiguous(Item $item): bool
    {
        $metaType = trim((string) ($item->catalog_metadata['material_type'] ?? ''));
        if ($metaType !== '' && isset(self::TYPES[$metaType]) && ! str_contains((string) $item->name, '/')) {
            return false;
        }
        $raw = trim((string) ($item->material ?: $item->name));

        return str_contains($raw, '/') && ! isset(self::TYPES[$raw]);
    }

    public static function typeOf(Item $item): ?string
    {
        $metaType = trim((string) ($item->catalog_metadata['material_type'] ?? ''));
        if ($metaType !== '' && isset(self::TYPES[$metaType])) {
            return $metaType;
        }
        if (self::isLegacyAmbiguous($item)) {
            return null;
        }
        $haystack = Str::lower(trim(($item->material ?? '').' '.$item->name));
        if (Str::contains($haystack, ['kraft putih'])) {
            return 'Kraft putih';
        }
        if (Str::contains($haystack, ['kraft'])) {
            return 'Kraft cokelat';
        }
        if (Str::contains($haystack, ['art carton'])) {
            return 'Art Carton';
        }
        if (Str::contains($haystack, ['art paper'])) {
            return 'Art Paper';
        }
        if (Str::contains($haystack, ['ivory'])) {
            return 'Ivory';
        }
        if (Str::contains($haystack, ['duplex'])) {
            return 'Duplex';
        }
        if (Str::contains($haystack, ['kardus gelombang', 'corrugated', 'e-flute'])) {
            return 'Kardus gelombang';
        }
        if (Str::contains($haystack, ['spunbond'])) {
            return Str::contains($haystack, ['pegangan', 'handle']) ? 'Pegangan spunbond'
                : (Str::contains($haystack, ['benang']) ? 'Benang jahit' : 'Spunbond');
        }
        if (Str::contains($haystack, ['furing'])) {
            return 'Furing';
        }
        if (Str::contains($haystack, ['tali kertas', 'pilin'])) {
            return 'Tali kertas pilin';
        }
        if (Str::contains($haystack, ['tali kur'])) {
            return 'Tali kur';
        }
        if (Str::contains($haystack, ['tali serut'])) {
            return 'Tali serut';
        }
        if (Str::contains($haystack, ['pita satin', 'pita'])) {
            return 'Pita satin';
        }
        if (Str::contains($haystack, ['lem box'])) {
            return 'Lem box';
        }
        if (Str::contains($haystack, ['lem'])) {
            return 'Lem paperbag';
        }
        if (Str::contains($haystack, ['benang'])) {
            return 'Benang jahit';
        }
        if (Str::contains($haystack, ['laminasi glossy'])) {
            return 'Laminasi glossy';
        }
        if (Str::contains($haystack, ['laminasi doff'])) {
            return 'Laminasi doff';
        }
        if (Str::contains($haystack, ['tinta'])) {
            return 'Tinta cetak';
        }
        if (Str::contains($haystack, ['penguat alas'])) {
            return 'Penguat alas';
        }

        return null;
    }

    public static function grammageOf(Item $item): ?int
    {
        $metaGsm = $item->catalog_metadata['grammage'] ?? null;
        if (is_numeric($metaGsm) && (int) $metaGsm > 0) {
            return (int) $metaGsm;
        }
        if (preg_match('/(\d{2,3})\s*gsm/i', $item->name.' '.($item->material ?? ''), $m)) {
            return (int) $m[1];
        }

        return null;
    }

    public static function groupOf(Item $item): string
    {
        $metaGroup = $item->catalog_metadata['material_group'] ?? null;
        if (is_string($metaGroup) && isset(self::GROUPS[$metaGroup])) {
            return $metaGroup;
        }
        $type = self::typeOf($item);

        return $type ? self::TYPES[$type]['group'] : 'pendukung';
    }

    public static function defaultName(string $type, ?int $grammage = null): string
    {
        $def = self::TYPES[$type] ?? null;
        $prefix = $def['prefix'] ?? $type;
        if ($def && $def['has_grammage'] && $grammage) {
            return $prefix.' '.$grammage.' gsm';
        }

        return $prefix;
    }

    public static function nextCode(string $type, ?int $grammage = null): string
    {
        $def = self::TYPES[$type] ?? null;
        $prefix = $def['code_prefix'] ?? 'BB';
        if ($def && $def['has_grammage'] && $grammage) {
            $candidate = $prefix.'-'.$grammage;
            if (! Item::where('code', $candidate)->exists()) {
                return $candidate;
            }
        }
        $seq = 1;
        do {
            $candidate = $prefix.'-'.str_pad((string) $seq, 2, '0', STR_PAD_LEFT);
            $seq++;
        } while (DB::table('barang')->where('code', $candidate)->exists());

        return $candidate;
    }

    /**
     * Build live Custom specification options from active Master Bahan Baku.
     * Out-of-stock registered materials remain selectable for Custom orders!
     *
     * @return array<string, array<int, int>>
     */
    public static function customGrammages(): array
    {
        $map = [];
        $items = Item::where('kind', 'material')->where('active', true)->orderBy('name')->get();
        foreach ($items as $item) {
            if (self::isLegacyAmbiguous($item)) {
                continue;
            }
            $type = self::typeOf($item);
            if (! $type || ! self::TYPES[$type]['is_primary']) {
                continue;
            }
            $gsm = self::grammageOf($item);
            if (! $gsm) {
                continue;
            }
            $map[$type] ??= [];
            if (! in_array($gsm, $map[$type], true)) {
                $map[$type][] = $gsm;
            }
        }
        foreach ($map as &$gsms) {
            sort($gsms);
        }

        return $map;
    }

    /**
     * Returns full metadata per material type for cascading Category -> Material -> Grammage UI.
     *
     * @return array<string, array{category: string, group: string, has_grammage: bool, grammages: array<int, int>}>
     */
    public static function customTypeMeta(): array
    {
        $grammages = self::customGrammages();
        $meta = [];
        foreach ($grammages as $type => $gsms) {
            $def = self::TYPES[$type];
            $meta[$type] = [
                'category' => $def['category'],
                'group' => $def['group'],
                'has_grammage' => $def['has_grammage'],
                'grammages' => $gsms,
            ];
        }

        return $meta;
    }

    /**
     * Strict lookup of active registered master material matching type + grammage.
     * Never substitutes a different material type (e.g., never Duplex for Ivory),
     * while normalizing known legacy synonyms ("Karton tebal" -> Duplex, "E-Flute" -> Kardus gelombang).
     */
    public static function resolveTypeAlias(?string $materialText): ?string
    {
        $needle = Str::lower(Str::squish((string) $materialText));
        if ($needle === '') {
            return null;
        }
        if (str_contains($needle, '/') && ! Str::contains($needle, ['hardboard', 'karton tebal', 'spunbond / furing'])) {
            return null;
        }
        foreach (self::TYPES as $typeName => $def) {
            if (! $def['is_primary']) {
                continue;
            }
            $lowerType = Str::lower($typeName);
            if ($needle === $lowerType || Str::contains($needle, $lowerType)) {
                return $typeName;
            }
        }

        return match (true) {
            Str::contains($needle, ['kraft putih']) => 'Kraft putih',
            Str::contains($needle, ['kraft']) => 'Kraft cokelat',
            Str::contains($needle, ['art carton']) => 'Art Carton',
            Str::contains($needle, ['art paper']) => 'Art Paper',
            Str::contains($needle, ['ivory', 'ivori']) => 'Ivory',
            Str::contains($needle, ['kardus', 'corrugated', 'e-flute']) => 'Kardus gelombang',
            Str::contains($needle, ['duplex', 'karton tebal', 'hardboard']) => 'Duplex',
            Str::contains($needle, ['spunbond']) => 'Spunbond',
            Str::contains($needle, ['furing']) => 'Furing',
            default => null,
        };
    }

    public static function findPrimary(?string $materialText, ?int $grammage): ?Item
    {
        $raw = trim((string) $materialText);
        if ($raw === '') {
            return null;
        }
        $targetType = self::resolveTypeAlias($raw);
        if (! $targetType) {
            return null;
        }
        if (! $grammage && preg_match('/(\d{2,3})\s*gsm/i', $raw, $m)) {
            $grammage = (int) $m[1];
        }

        $candidates = Item::where('kind', 'material')->where('active', true)->get()
            ->filter(fn (Item $item) => ! self::isLegacyAmbiguous($item) && self::typeOf($item) === $targetType);

        if ($grammage) {
            $exact = $candidates->first(fn (Item $item) => self::grammageOf($item) === $grammage);

            return $exact ?: null;
        }

        return $candidates->first();
    }

    /**
     * Active registered primary materials grouped by Kertas/Karton and Kain for Product Master dropdown.
     *
     * @return array<string, Collection<int, Item>>
     */
    public static function primaryMaterialOptions(): array
    {
        $items = Item::where('kind', 'material')->where('active', true)->orderBy('name')->get()
            ->filter(function (Item $item) {
                if (self::isLegacyAmbiguous($item)) {
                    return false;
                }
                $type = self::typeOf($item);

                return $type && (self::TYPES[$type]['is_primary'] ?? false);
            });

        $grouped = [];
        foreach (['kertas', 'kain'] as $gKey) {
            $rows = $items->filter(fn (Item $item) => self::groupOf($item) === $gKey)->values();
            if ($rows->isNotEmpty()) {
                $grouped[self::GROUPS[$gKey]] = $rows;
            }
        }

        return $grouped;
    }

    /**
     * Lookup exact registered handle material by handle description.
     */
    public static function findHandle(?string $handleText): ?Item
    {
        $h = Str::lower(Str::squish((string) $handleText));
        if ($h === '' || Str::contains($h, ['tanpa tali', 'tidak ada', 'none'])) {
            return null;
        }
        $target = match (true) {
            Str::contains($h, ['kertas', 'pilin']) => 'Tali kertas pilin',
            Str::contains($h, ['kur']) => 'Tali kur',
            Str::contains($h, ['serut']) => 'Tali serut',
            Str::contains($h, ['pita', 'satin']) => 'Pita satin',
            Str::contains($h, ['spunbond', 'furing']) => 'Pegangan spunbond',
            default => null,
        };
        if (! $target) {
            return null;
        }

        return Item::where('kind', 'material')->where('active', true)->get()
            ->first(fn (Item $item) => self::typeOf($item) === $target);
    }

    /**
     * Lookup finishing lamination or print ink material by type name.
     */
    public static function findByType(string $typeName): ?Item
    {
        return Item::where('kind', 'material')->where('active', true)->get()
            ->first(fn (Item $item) => ! self::isLegacyAmbiguous($item) && self::typeOf($item) === $typeName);
    }

    /**
     * Helper to filter material collection by group key for Master Bahan Baku list.
     */
    public static function filterByGroup(Collection $items, ?string $group): Collection
    {
        if (! $group || ! isset(self::GROUPS[$group])) {
            return $items;
        }

        return $items->filter(fn (Item $item) => self::groupOf($item) === $group)->values();
    }
}

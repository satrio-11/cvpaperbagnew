<?php

namespace App\Support;

use App\Models\Item;
use Illuminate\Support\Arr;

final class CatalogReferenceSpec
{
    public const DEFAULT_HANDLES = [
        'Tanpa tali',
        'Tali kertas pilin',
        'Tali kur',
        'Tali pita satin',
        'Tali serut',
        'Tali spunbond / pegangan furing',
    ];

    public const DEFAULT_PRINT_TYPES = [
        'Polos',
        'Cetak logo',
        'Cetak offset',
        'Sablon',
        'Motif / tematik',
        'Cetak custom',
    ];

    public const DEFAULT_PRINT_COLORS = [
        '1 warna',
        '2 warna',
        'Full color',
        'Hitam putih',
        'Tanpa cetak',
    ];

    /**
     * Realistic paper/packaging materials and their standard grammage (gsm) options.
     *
     * @var array<string, array<int, int>>
     */
    public const MATERIAL_GRAMMAGES = [
        'Kraft cokelat' => [125, 150, 200, 250, 300],
        'Kraft putih' => [125, 150, 200, 250],
        'Ivory' => [210, 230, 250, 270, 300, 350],
        'Art Carton' => [210, 230, 260, 310, 350],
        'Art Paper' => [120, 150],
        'Duplex' => [230, 250, 270, 310, 350, 400],
        'Karton corrugated E-Flute (Box)' => [250, 300, 350, 400],
        'Hardboard / Karton tebal (Box)' => [300, 350, 400, 500],
        'Spunbond / Furing' => [60, 75, 100],
    ];

    public const DEFAULT_FINISHINGS = [
        'Tanpa laminasi',
        'Laminasi doff',
        'Laminasi glossy',
        'Die-cut & lem rapi',
        'Lipat & press rapi',
        'Jahit / press spunbond',
    ];

    /**
     * Returns ['specification' => array<string, string|int>, 'source' => 'master'|'partial'|'template', 'uses_handle' => bool, 'category' => string].
     * Saved master/BOM values always take precedence over category templates.
     */
    public static function forItem(Item $product): array
    {
        $saved = array_replace(
            array_filter($product->only(['material', 'dimensions']), fn ($v) => is_string($v) && trim($v) !== ''),
            array_filter(
                Arr::only($product->spesifikasi_bom ?? [], array_keys(MaterialRecommendation::FIELDS)),
                fn ($v) => $v !== null && trim((string) $v) !== ''
            )
        );

        $category = self::categoryFor($product);
        $usesHandle = self::usesHandle($product);

        if (count($saved) === count(MaterialRecommendation::FIELDS)) {
            $spec = $saved;
            $source = 'master';
        } else {
            $template = self::templateFor($product);
            $spec = array_replace($template, $saved);
            $source = empty($saved) ? 'template' : 'partial';
        }

        if (! $usesHandle && empty($saved['handle'])) {
            $spec['handle'] = 'Tanpa tali';
        }

        $dims = self::parseDimensions($spec['dimensions'] ?? '');
        $print = self::parsePrint($spec['print'] ?? '');

        return [
            'specification' => $spec,
            'fields' => $spec + $dims + $print,
            'source' => $source,
            'category' => $category,
            'uses_handle' => $usesHandle,
        ];
    }

    public static function categoryFor(Item $product): string
    {
        $name = mb_strtolower($product->name);
        $categories = $product->catalog_metadata['categories'] ?? [];

        if (in_array('box-custom', $categories, true)
            || in_array('box-ready-stock', $categories, true)
            || str_contains($name, 'kotak')
            || str_contains($name, 'box')
            || str_contains($name, 'keranjang')
            || str_contains($name, 'parsel')) {
            return 'box';
        }

        if (in_array('spunbond-ready-stock', $categories, true)
            || str_contains($name, 'spunbond')
            || str_contains($name, 'furing')) {
            return 'spunbond';
        }

        return 'paperbag';
    }

    public static function usesHandle(Item $product): bool
    {
        $handle = mb_strtolower(trim((string) ($product->spesifikasi_bom['handle'] ?? '')));
        if ($handle === 'tanpa tali') {
            return false;
        }

        return self::categoryFor($product) !== 'box';
    }

    /**
     * @return array{length_cm: string, width_cm: string, height_cm: string}
     */
    public static function parseDimensions(?string $dimensions): array
    {
        $text = trim((string) $dimensions);
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*[×xX*]\s*(\d+(?:[.,]\d+)?)\s*[×xX*]\s*(\d+(?:[.,]\d+)?)/u', $text, $m)) {
            $norm = fn (string $v) => str_replace(',', '.', $v);

            return [
                'length_cm' => $norm($m[1]),
                'width_cm' => $norm($m[2]),
                'height_cm' => $norm($m[3]),
            ];
        }

        return ['length_cm' => '', 'width_cm' => '', 'height_cm' => ''];
    }

    /**
     * @return array{print_type: string, print_color: string}
     */
    public static function parsePrint(?string $print): array
    {
        $text = trim((string) $print);
        if ($text === '') {
            return ['print_type' => '', 'print_color' => ''];
        }
        $lower = mb_strtolower($text);

        if (str_contains($text, '—')) {
            [$type, $color] = array_pad(array_map('trim', explode('—', $text, 2)), 2, '');

            return ['print_type' => $type, 'print_color' => $color];
        }

        if (preg_match('/^(.+?)\s+(full\s*color|\d+\s*warna|hitam\s*putih)$/iu', $text, $m)) {
            return [
                'print_type' => trim($m[1]),
                'print_color' => trim($m[2]),
            ];
        }

        if ($lower === 'polos' || str_starts_with($lower, 'polos (')) {
            return ['print_type' => 'Polos', 'print_color' => 'Tanpa cetak'];
        }

        return ['print_type' => $text, 'print_color' => ''];
    }

    public static function formatDimensions($length, $width, $height): string
    {
        $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');

        return $fmt($length).' × '.$fmt($width).' × '.$fmt($height).' cm';
    }

    public static function formatPrint(string $type, ?string $color): string
    {
        $type = trim($type);
        $color = trim((string) $color);
        if ($color === '' || mb_strtolower($color) === 'tanpa cetak') {
            return $type;
        }

        return $type.' — '.$color;
    }

    private static function templateFor(Item $product): array
    {
        $name = mb_strtolower($product->name);
        $categories = $product->catalog_metadata['categories'] ?? [];
        $isBox = in_array('box-custom', $categories, true)
            || in_array('box-ready-stock', $categories, true)
            || str_contains($name, 'kotak')
            || str_contains($name, 'box')
            || str_contains($name, 'keranjang');
        $isSpunbond = in_array('spunbond-ready-stock', $categories, true)
            || str_contains($name, 'spunbond')
            || str_contains($name, 'furing');

        if ($isBox) {
            if (str_contains($name, 'pizza')) {
                return [
                    'material' => 'Karton corrugated E-Flute',
                    'grammage' => 300,
                    'dimensions' => '25 × 25 × 5 cm',
                    'print' => 'Cetak logo 1 warna',
                    'handle' => 'Tanpa tali',
                    'finishing' => 'Die-cut lipat kunci (tanpa laminasi)',
                ];
            }
            if (str_contains($name, 'parfum')) {
                return [
                    'material' => 'Ivory',
                    'grammage' => 300,
                    'dimensions' => '8 × 8 × 14 cm',
                    'print' => 'Cetak custom full color',
                    'handle' => 'Tanpa tali',
                    'finishing' => 'Laminasi doff & lem samping',
                ];
            }
            if (str_contains($name, 'bakpia')) {
                $dims = match (true) {
                    str_contains($name, 'isi 10') => '24 × 15 × 5 cm',
                    str_contains($name, 'isi 6') => '18 × 12 × 5 cm',
                    default => '14 × 10 × 5 cm',
                };

                return [
                    'material' => 'Duplex / Ivory',
                    'grammage' => 270,
                    'dimensions' => $dims,
                    'print' => 'Cetak motif / custom 1 warna',
                    'handle' => 'Tanpa tali',
                    'finishing' => 'Lipat kunci tanpa laminasi',
                ];
            }
            if (str_contains($name, 'parsel') || str_contains($name, 'keranjang')) {
                $dims = match (true) {
                    str_contains($name, 'besar') => '35 × 25 × 15 cm',
                    str_contains($name, 'kecil') => '22 × 16 × 10 cm',
                    default => '28 × 20 × 12 cm',
                };

                return [
                    'material' => 'Karton tebal',
                    'grammage' => 350,
                    'dimensions' => $dims,
                    'print' => 'Polos / motif custom',
                    'handle' => 'Tanpa tali',
                    'finishing' => 'Die-cut rakit & tekuk rapi',
                ];
            }
            if (str_contains($name, 'mika')) {
                return [
                    'material' => 'Ivory kombinasi mika bening',
                    'grammage' => 300,
                    'dimensions' => '20 × 12 × 10 cm',
                    'print' => 'Cetak custom 1 warna',
                    'handle' => 'Tanpa tali',
                    'finishing' => 'Jendela mika & lem samping',
                ];
            }
            if (str_contains($name, 'e-flute')) {
                return [
                    'material' => 'Karton corrugated E-Flute',
                    'grammage' => 350,
                    'dimensions' => '22 × 15 × 10 cm',
                    'print' => 'Cetak custom 1 warna',
                    'handle' => 'Tanpa tali',
                    'finishing' => 'Die-cut lipat standar',
                ];
            }
            if (str_contains($name, 'kraft')) {
                return [
                    'material' => 'Kraft Paper',
                    'grammage' => 275,
                    'dimensions' => '20 × 12 × 8 cm',
                    'print' => 'Polos / cetak logo 1 warna',
                    'handle' => 'Tanpa tali',
                    'finishing' => 'Die-cut lipat kunci',
                ];
            }

            return [
                'material' => 'Karton Kraft / Duplex',
                'grammage' => 310,
                'dimensions' => '20 × 15 × 10 cm',
                'print' => 'Polos / cetak 1 warna',
                'handle' => 'Tanpa tali',
                'finishing' => 'Die-cut lipat kunci',
            ];
        }

        if ($isSpunbond) {
            if (str_contains($name, 'serut')) {
                return [
                    'material' => 'Spunbond / furing',
                    'grammage' => 75,
                    'dimensions' => '25 × 10 × 32 cm',
                    'print' => 'Sablon 1 warna',
                    'handle' => 'Tali serut',
                    'finishing' => 'Jahit press / obras rapi',
                ];
            }
            if (str_contains($name, 'nasi')) {
                return [
                    'material' => 'Spunbond / furing',
                    'grammage' => 75,
                    'dimensions' => '22 × 22 × 25 cm',
                    'print' => 'Sablon 1 warna',
                    'handle' => 'Tali spunbond / pegangan furing',
                    'finishing' => 'Press rapi & alas lebar',
                ];
            }

            return [
                'material' => 'Spunbond / furing',
                'grammage' => 75,
                'dimensions' => '25 × 10 × 35 cm',
                'print' => 'Polos (opsi sablon 1 warna)',
                'handle' => 'Tali spunbond / pegangan furing',
                'finishing' => 'Jahit press rapi',
            ];
        }

        $isArtOrLaminated = str_contains($name, 'ivori')
            || str_contains($name, 'ap ')
            || str_contains($name, 'laminasi')
            || str_contains($name, 'berlapis');

        $dims = match (true) {
            str_contains($name, 'brownies') => '25 × 12 × 12 cm',
            str_contains($name, 'mug') => '12 × 10 × 14 cm',
            str_contains($name, 'kecil'), str_contains($name, 'tb 1'), str_contains($name, 'a1') => '18 × 8 × 24 cm',
            str_contains($name, 'medium'), str_contains($name, 'tb 2'), str_contains($name, 'asr 2'), str_contains($name, 'ap 2') => '22 × 10 × 28 cm',
            str_contains($name, 'tb 4'), str_contains($name, 'tb 5'), str_contains($name, 'tb 6'), str_contains($name, 'ap 4'), str_contains($name, 'ap 5') => '30 × 12 × 38 cm',
            default => '25 × 12 × 32 cm',
        };

        $print = match (true) {
            str_contains($name, 'polos') => 'Polos (opsi cetak logo 1 warna)',
            str_contains($name, 'batik') => 'Motif batik / cetak offset',
            str_contains($name, 'idulfitri'), str_contains($name, 'haji') => 'Motif tematik / cetak full color',
            preg_match('/motif|polkadot|bunga|daun|garis|zebra|merak|blueberry|bintik/', $name) === 1 => 'Motif / cetak offset',
            default => 'Cetak logo 1 warna',
        };

        $needsCord = $isArtOrLaminated || str_contains($name, 'model tutup');

        return [
            'material' => $isArtOrLaminated ? 'Art Paper / Ivory' : 'Kraft Paper',
            'grammage' => $isArtOrLaminated ? 210 : 150,
            'dimensions' => $dims,
            'print' => $print,
            'handle' => $needsCord ? 'Tali kur' : 'Tali kertas pilin',
            'finishing' => $isArtOrLaminated ? 'Laminasi glossy / doff' : 'Lipat & lem standar (tanpa laminasi)',
        ];
    }
}

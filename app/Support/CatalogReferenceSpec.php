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

    /**
     * Returns ['specification' => array<string, string|int>, 'source' => 'master'|'partial'|'template'].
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

        if (count($saved) === count(MaterialRecommendation::FIELDS)) {
            return ['specification' => $saved, 'source' => 'master'];
        }

        $template = self::templateFor($product);

        return [
            'specification' => array_replace($template, $saved),
            'source' => empty($saved) ? 'template' : 'partial',
        ];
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

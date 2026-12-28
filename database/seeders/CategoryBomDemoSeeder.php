<?php

namespace Database\Seeders;

use App\Models\Item;
use App\Support\MaterialRecommendation;
use Illuminate\Database\Seeder;

class CategoryBomDemoSeeder extends Seeder
{
    public function run(): void
    {
        $materialDefs = [
            ['code' => 'BB-ART-210', 'name' => 'Kertas Art Paper / Ivory 210 gsm', 'unit' => 'lembar', 'stock' => 450, 'minimum' => 300, 'target' => 800, 'material' => 'Art Paper / Ivory'],
            ['code' => 'BB-ART-150', 'name' => 'Kertas Art Paper 150 gsm', 'unit' => 'lembar', 'stock' => 1200, 'minimum' => 400, 'target' => 1500, 'material' => 'Art Paper'],
            ['code' => 'BB-KRF-125', 'name' => 'Kertas Kraft 125 gsm', 'unit' => 'lembar', 'stock' => 900, 'minimum' => 400, 'target' => 1200, 'material' => 'Kertas Kraft'],
            ['code' => 'BB-DPX-250', 'name' => 'Karton Duplex 250 gsm', 'unit' => 'lembar', 'stock' => 600, 'minimum' => 300, 'target' => 1000, 'material' => 'Duplex / Karton'],
            ['code' => 'BB-SPN-75', 'name' => 'Kain Spunbond 75 gsm', 'unit' => 'meter', 'stock' => 350, 'minimum' => 120, 'target' => 400, 'material' => 'Spunbond'],
            ['code' => 'BB-TKR-01', 'name' => 'Tali kur katun', 'unit' => 'meter', 'stock' => 800, 'minimum' => 250, 'target' => 1000, 'material' => 'Tali kur'],
            ['code' => 'BB-BNG-01', 'name' => 'Benang jahit spunbond', 'unit' => 'roll', 'stock' => 20, 'minimum' => 8, 'target' => 25, 'material' => 'Benang'],
        ];

        $materials = [];
        foreach ($materialDefs as $def) {
            $materials[$def['code']] = Item::firstOrCreate(
                ['code' => $def['code']],
                $def + ['kind' => 'material', 'active' => true, 'reserved' => 0]
            );
        }

        // Reuse existing demo materials if present
        foreach (['BB-KRF-150', 'BB-DPX-230', 'BB-TAL-01', 'BB-LEM-01'] as $existingCode) {
            $item = Item::where('code', $existingCode)->first();
            if ($item) {
                $materials[$existingCode] = $item;
            }
        }

        $templates = [
            'paper' => [
                'lines' => [
                    ['code' => 'BB-ART-210', 'per_unit' => 1.0, 'cadangan_persen' => 5, 'catatan' => 'Kertas utama (estimasi kategori Paperbag; sesuaikan gramatur dengan kesepakatan)'],
                    ['code' => 'BB-LEM-01', 'per_unit' => 0.005, 'cadangan_persen' => 5, 'catatan' => 'Perekat lipatan & alas'],
                    ['code' => 'BB-TKR-01', 'per_unit' => 0.85, 'cadangan_persen' => 5, 'catatan' => 'Hanya jika menggunakan tali'],
                ],
            ],
            'packaging' => [
                'lines' => [
                    ['code' => 'BB-DPX-250', 'per_unit' => 1.0, 'cadangan_persen' => 5, 'catatan' => 'Karton utama box/kemasan (sesuaikan gramatur dengan kesepakatan)'],
                    ['code' => 'BB-LEM-01', 'per_unit' => 0.008, 'cadangan_persen' => 5, 'catatan' => 'Perekat perakitan box'],
                ],
            ],
            'fabric' => [
                'lines' => [
                    ['code' => 'BB-SPN-75', 'per_unit' => 0.45, 'cadangan_persen' => 5, 'catatan' => 'Kain utama tas spunbond / furing'],
                    ['code' => 'BB-BNG-01', 'per_unit' => 0.01, 'cadangan_persen' => 5, 'catatan' => 'Benang jahit perakitan'],
                    ['code' => 'BB-TKR-01', 'per_unit' => 0.7, 'cadangan_persen' => 5, 'catatan' => 'Hanya jika menggunakan tali'],
                ],
            ],
        ];

        foreach ($templates as $category => $cfg) {
            $meta = MaterialRecommendation::CATEGORY_TEMPLATES[$category];
            $tpl = Item::firstOrCreate(
                ['code' => $meta['code']],
                [
                    'name' => $meta['name'],
                    'kind' => 'bom_template',
                    'unit' => 'pcs',
                    'active' => true,
                    'catalog_metadata' => ['bom_category' => $category, 'is_demo_template' => true],
                ]
            );

            if ($tpl->bom()->count() === 0) {
                $rows = [];
                foreach ($cfg['lines'] as $line) {
                    $mat = $materials[$line['code']] ?? null;
                    if (! $mat) {
                        continue;
                    }
                    $rows[] = [
                        'material_id' => $mat->id,
                        'per_unit' => $line['per_unit'],
                        'cadangan_persen' => $line['cadangan_persen'],
                        'catatan' => $line['catatan'],
                    ];
                }
                if (! empty($rows)) {
                    $tpl->bom()->createMany($rows);
                    $tpl->update(['bom_updated_at' => now()]);
                }
            }
        }
    }
}

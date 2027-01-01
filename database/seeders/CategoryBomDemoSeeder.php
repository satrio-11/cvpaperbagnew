<?php

namespace Database\Seeders;

use App\Models\Item;
use App\Models\User;
use App\Services\Ledger;
use App\Support\MaterialCatalog;
use App\Support\MaterialRecommendation;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CategoryBomDemoSeeder extends Seeder
{
    public function run(): void
    {
        $actor = User::whereIn('role', ['warehouse', 'admin'])->orderBy('id')->first();

        /**
         * Complete simulation materials per grammage (idempotent, separated from legacy BB-ART-210).
         * Initial stock is recorded ONLY through Ledger::move() for newly created items.
         * Selected items intentionally start at 0 stock to demonstrate Custom procurement flow.
         */
        $defs = [
            // Kraft cokelat (reuses BB-KRF-150 & BB-KRF-125 if present)
            ['code' => 'BB-KRF-100', 'type' => 'Kraft cokelat', 'grammage' => 100, 'stock' => 600, 'min' => 250, 'target' => 800],
            ['code' => 'BB-KRF-120', 'type' => 'Kraft cokelat', 'grammage' => 120, 'stock' => 500, 'min' => 250, 'target' => 800],
            ['code' => 'BB-KRF-150', 'type' => 'Kraft cokelat', 'grammage' => 150, 'stock' => 540, 'min' => 500, 'target' => 1000],
            ['code' => 'BB-KRF-200', 'type' => 'Kraft cokelat', 'grammage' => 200, 'stock' => 350, 'min' => 200, 'target' => 600],
            // Kraft putih
            ['code' => 'BB-KRP-150', 'type' => 'Kraft putih', 'grammage' => 150, 'stock' => 450, 'min' => 200, 'target' => 600],
            ['code' => 'BB-KRP-200', 'type' => 'Kraft putih', 'grammage' => 200, 'stock' => 300, 'min' => 150, 'target' => 500],
            // Art Paper (reuses BB-ART-150)
            ['code' => 'BB-ART-120', 'type' => 'Art Paper', 'grammage' => 120, 'stock' => 400, 'min' => 200, 'target' => 600],
            ['code' => 'BB-ART-150', 'type' => 'Art Paper', 'grammage' => 150, 'stock' => 1200, 'min' => 400, 'target' => 1500],
            ['code' => 'BB-ART-160', 'type' => 'Art Paper', 'grammage' => 160, 'stock' => 350, 'min' => 150, 'target' => 500],
            // Art Carton
            ['code' => 'BB-ACT-190', 'type' => 'Art Carton', 'grammage' => 190, 'stock' => 400, 'min' => 200, 'target' => 600],
            ['code' => 'BB-ACT-210', 'type' => 'Art Carton', 'grammage' => 210, 'stock' => 450, 'min' => 200, 'target' => 700],
            ['code' => 'BB-ACT-230', 'type' => 'Art Carton', 'grammage' => 230, 'stock' => 380, 'min' => 200, 'target' => 600],
            ['code' => 'BB-ACT-260', 'type' => 'Art Carton', 'grammage' => 260, 'stock' => 320, 'min' => 150, 'target' => 500],
            ['code' => 'BB-ACT-310', 'type' => 'Art Carton', 'grammage' => 310, 'stock' => 0, 'min' => 100, 'target' => 400],
            // Ivory (replaces ambiguous BB-ART-210 for NEW orders while keeping BB-ART-210 untouched)
            ['code' => 'BB-IVR-210', 'type' => 'Ivory', 'grammage' => 210, 'stock' => 500, 'min' => 250, 'target' => 800],
            ['code' => 'BB-IVR-230', 'type' => 'Ivory', 'grammage' => 230, 'stock' => 420, 'min' => 200, 'target' => 700],
            ['code' => 'BB-IVR-250', 'type' => 'Ivory', 'grammage' => 250, 'stock' => 400, 'min' => 200, 'target' => 700],
            ['code' => 'BB-IVR-300', 'type' => 'Ivory', 'grammage' => 300, 'stock' => 180, 'min' => 200, 'target' => 500],
            ['code' => 'BB-IVR-350', 'type' => 'Ivory', 'grammage' => 350, 'stock' => 0, 'min' => 100, 'target' => 400],
            // Duplex (reuses BB-DPX-230 & BB-DPX-250)
            ['code' => 'BB-DPX-230', 'type' => 'Duplex', 'grammage' => 230, 'stock' => 221.2, 'min' => 300, 'target' => 700],
            ['code' => 'BB-DPX-250', 'type' => 'Duplex', 'grammage' => 250, 'stock' => 600, 'min' => 300, 'target' => 1000],
            ['code' => 'BB-DPX-270', 'type' => 'Duplex', 'grammage' => 270, 'stock' => 360, 'min' => 200, 'target' => 600],
            ['code' => 'BB-DPX-300', 'type' => 'Duplex', 'grammage' => 300, 'stock' => 400, 'min' => 200, 'target' => 700],
            ['code' => 'BB-DPX-350', 'type' => 'Duplex', 'grammage' => 350, 'stock' => 0, 'min' => 150, 'target' => 500],
            // Kardus gelombang
            ['code' => 'BB-KDG-300', 'type' => 'Kardus gelombang', 'grammage' => 300, 'stock' => 250, 'min' => 120, 'target' => 400],
            ['code' => 'BB-KDG-350', 'type' => 'Kardus gelombang', 'grammage' => 350, 'stock' => 200, 'min' => 100, 'target' => 350],
            // Spunbond (reuses BB-SPN-75)
            ['code' => 'BB-SPN-50', 'type' => 'Spunbond', 'grammage' => 50, 'stock' => 250, 'min' => 100, 'target' => 350],
            ['code' => 'BB-SPN-60', 'type' => 'Spunbond', 'grammage' => 60, 'stock' => 280, 'min' => 100, 'target' => 350],
            ['code' => 'BB-SPN-75', 'type' => 'Spunbond', 'grammage' => 75, 'stock' => 350, 'min' => 120, 'target' => 400],
            ['code' => 'BB-SPN-80', 'type' => 'Spunbond', 'grammage' => 80, 'stock' => 220, 'min' => 100, 'target' => 300],
            ['code' => 'BB-SPN-100', 'type' => 'Spunbond', 'grammage' => 100, 'stock' => 150, 'min' => 80, 'target' => 250],
            // Furing
            ['code' => 'BB-FUR-75', 'type' => 'Furing', 'grammage' => 75, 'stock' => 200, 'min' => 80, 'target' => 300],
            // Tali & pegangan (reuses BB-TAL-01 & BB-TKR-01)
            ['code' => 'BB-TAL-01', 'type' => 'Tali kertas pilin', 'grammage' => null, 'stock' => 3000, 'min' => 500, 'target' => 4000],
            ['code' => 'BB-TKR-01', 'type' => 'Tali kur', 'grammage' => null, 'stock' => 800, 'min' => 250, 'target' => 1000],
            ['code' => 'BB-TSR-01', 'type' => 'Tali serut', 'grammage' => null, 'stock' => 400, 'min' => 150, 'target' => 600],
            ['code' => 'BB-PTA-01', 'type' => 'Pita satin', 'grammage' => null, 'stock' => 350, 'min' => 120, 'target' => 500],
            ['code' => 'BB-PGS-01', 'type' => 'Pegangan spunbond', 'grammage' => null, 'stock' => 300, 'min' => 100, 'target' => 450],
            // Perekat & pendukung (reuses BB-LEM-01 & BB-BNG-01)
            ['code' => 'BB-LEM-01', 'type' => 'Lem paperbag', 'grammage' => null, 'stock' => 25, 'min' => 10, 'target' => 40],
            ['code' => 'BB-LBX-01', 'type' => 'Lem box', 'grammage' => null, 'stock' => 18, 'min' => 8, 'target' => 30],
            ['code' => 'BB-BNG-01', 'type' => 'Benang jahit', 'grammage' => null, 'stock' => 20, 'min' => 8, 'target' => 25],
            ['code' => 'BB-LMG-01', 'type' => 'Laminasi glossy', 'grammage' => null, 'stock' => 200, 'min' => 60, 'target' => 300],
            ['code' => 'BB-LMD-01', 'type' => 'Laminasi doff', 'grammage' => null, 'stock' => 200, 'min' => 60, 'target' => 300],
            ['code' => 'BB-TNT-01', 'type' => 'Tinta cetak', 'grammage' => null, 'stock' => 15, 'min' => 5, 'target' => 25],
            ['code' => 'BB-ALS-01', 'type' => 'Penguat alas', 'grammage' => null, 'stock' => 450, 'min' => 150, 'target' => 600],
        ];

        $materials = [];
        foreach ($defs as $def) {
            $type = $def['type'];
            $metaDef = MaterialCatalog::TYPES[$type];
            $existing = Item::where('code', $def['code'])->first();
            if ($existing) {
                // Enrich metadata only — NEVER alter existing stock or historical name!
                $meta = array_merge($existing->catalog_metadata ?? [], [
                    'material_group' => $metaDef['group'],
                    'material_type' => $type,
                    'grammage' => $def['grammage'],
                    'is_demo_material' => true,
                ]);
                $existing->update([
                    'catalog_metadata' => $meta,
                    'material' => $existing->material ?: $type,
                ]);
                $materials[$def['code']] = $existing;

                continue;
            }

            $item = Item::create([
                'code' => $def['code'],
                'name' => MaterialCatalog::defaultName($type, $def['grammage']),
                'kind' => 'material',
                'unit' => $metaDef['unit'],
                'material' => $type,
                'stock' => 0,
                'reserved' => 0,
                'minimum' => $def['min'],
                'target' => $def['target'],
                'location' => 'Gudang utama',
                'active' => true,
                'catalog_metadata' => [
                    'material_group' => $metaDef['group'],
                    'material_type' => $type,
                    'grammage' => $def['grammage'],
                    'is_demo_material' => true,
                    'verification_status' => 'estimasi_simulasi',
                ],
            ]);

            if ($def['stock'] > 0 && $actor) {
                DB::transaction(function () use ($actor, $item, $def) {
                    Ledger::move(
                        $actor,
                        $item,
                        (float) $def['stock'],
                        'Saldo awal simulasi',
                        'AWAL-MAT-'.$def['code'],
                        'seed-material-'.strtolower($def['code']),
                        'Saldo awal simulasi Expo (bukan stok resmi perusahaan).'
                    );
                });
            }

            $materials[$def['code']] = $item->fresh();
        }

        // Preserve existing historical BB-KRF-125 metadata if present
        $krf125 = Item::where('code', 'BB-KRF-125')->first();
        if ($krf125) {
            $krf125->update([
                'catalog_metadata' => array_merge($krf125->catalog_metadata ?? [], [
                    'material_group' => 'kertas',
                    'material_type' => 'Kraft cokelat',
                    'grammage' => 125,
                    'is_demo_material' => true,
                ]),
            ]);
        }

        // Category BOM templates using clean, non-ambiguous default materials
        $templates = [
            'paper' => [
                'lines' => [
                    ['code' => 'BB-IVR-210', 'per_unit' => 1.0, 'cadangan_persen' => 5, 'catatan' => 'Bahan utama (estimasi kategori Paperbag; otomatis mengikuti jenis & gramatur pesanan)'],
                    ['code' => 'BB-LEM-01', 'per_unit' => 0.005, 'cadangan_persen' => 5, 'catatan' => 'Perekat lipatan & alas'],
                    ['code' => 'BB-TKR-01', 'per_unit' => 0.85, 'cadangan_persen' => 5, 'catatan' => 'Hanya jika menggunakan tali'],
                ],
            ],
            'packaging' => [
                'lines' => [
                    ['code' => 'BB-DPX-250', 'per_unit' => 1.0, 'cadangan_persen' => 5, 'catatan' => 'Karton utama box/kemasan (otomatis mengikuti jenis & gramatur pesanan)'],
                    ['code' => 'BB-LBX-01', 'per_unit' => 0.008, 'cadangan_persen' => 5, 'catatan' => 'Perekat perakitan box'],
                ],
            ],
            'fabric' => [
                'lines' => [
                    ['code' => 'BB-SPN-75', 'per_unit' => 0.45, 'cadangan_persen' => 5, 'catatan' => 'Kain utama tas spunbond / furing (otomatis mengikuti jenis & gramatur pesanan)'],
                    ['code' => 'BB-BNG-01', 'per_unit' => 0.01, 'cadangan_persen' => 5, 'catatan' => 'Benang jahit perakitan'],
                    ['code' => 'BB-PGS-01', 'per_unit' => 0.7, 'cadangan_persen' => 5, 'catatan' => 'Hanya jika menggunakan tali'],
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

            // Replace ambiguous BB-ART-210 on the template ONLY (never touching SPKs or orders!)
            $ambiguous = Item::where('code', 'BB-ART-210')->first();
            $ivr210 = $materials['BB-IVR-210'] ?? null;
            if ($category === 'paper' && $ambiguous && $ivr210) {
                $tpl->bom()->where('material_id', $ambiguous->id)->update(['material_id' => $ivr210->id]);
            }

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

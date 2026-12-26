<?php

namespace Database\Seeders;

use App\Models\Bom;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Ledger;
use App\Support\Access;
use App\Support\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TaskainMurahSeeder extends Seeder
{
    public static bool $replaceDemoProducts = false;

    public function run(): void
    {
        $path = base_path('docs/data/taskainmurah-dody-catalog.json');
        if (! is_file($path)) {
            throw new \RuntimeException('Berkas dataset tidak ditemukan: '.$path);
        }

        $payload = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $company = $payload['company_profile'] ?? [];
        $products = $payload['products'] ?? [];

        DB::transaction(function () use ($company, $products) {
            $names = [
                'sales' => 'Nadia Putri',
                'leader' => 'Budi Santoso',
                'assistant' => 'Maya Lestari',
                'production' => 'Arif Pratama',
                'operator' => 'Dimas Saputra',
                'qc' => 'Rina Wulandari',
                'warehouse' => 'Agus Setiawan',
                'clerk' => 'Fajar Hidayat',
                'admin' => 'Admin Sistem',
            ];

            $users = [];
            foreach (Access::ROLES as $role => $label) {
                $users[$role] = User::firstOrCreate(
                    ['email' => $role.'@paperbag.test'],
                    ['name' => $names[$role] ?? $label, 'role' => $role, 'password' => 'PaperbagDemo!2026', 'active' => true]
                );
            }

            Settings::put('company_name', $company['name'] ?? 'CV Paperbag Abadi · TasKainMurah.com');
            Settings::put('company_address', trim(($company['address'] ?? '').' · Telp/WA: '.($company['phone'] ?? '').' · Email: '.($company['email'] ?? ''), ' ·'));
            foreach (['deposit_percent' => 50, 'custom_price' => 4000, 'discount_percent' => 5, 'purchase_limit' => 0] as $key => $val) {
                if (Settings::get($key) === null) {
                    Settings::put($key, $val);
                }
            }

            if (self::$replaceDemoProducts) {
                Item::where('kind', 'product')
                    ->where('code', 'not like', 'TKM-%')
                    ->update(['active' => false, 'verification_status' => 'archived']);
            }

            $supplierRows = [
                ['name' => 'PT Kertas Nusantara', 'phone' => '0812-2701-1001', 'address' => 'Kawasan Industri Sentolo, Kulon Progo, DIY', 'notes' => 'Pemasok kertas Kraft, Art Paper, & Art Carton.'],
                ['name' => 'CV Sumber Kemasan Jogja', 'phone' => '0812-2701-1002', 'address' => 'Jl. Magelang Km 7, Sleman, DIY', 'notes' => 'Pemasok Duplex, karton E-Flute, dan lembar box/dos.'],
                ['name' => 'Supplier Kain Spunbond Nusantara', 'phone' => '0812-2701-1003', 'address' => 'Grogol, Sukoharjo, Jawa Tengah', 'notes' => 'Pemasok kain furing spunbond 75 gsm dan benang jahit.'],
                ['name' => 'Percetakan & Laminasi Sleman', 'phone' => '0812-2701-1004', 'address' => 'Trihanggo, Gamping, Sleman, DIY', 'notes' => 'Pemasok tali kur, tali kertas, laminasi, lem, dan mika.'],
            ];

            $suppliers = [];
            foreach ($supplierRows as $row) {
                $suppliers[] = Supplier::updateOrCreate(['name' => $row['name']], $row);
            }

            $materialSpecs = [
                ['BB-KRF-125', 'Kertas Kraft Coklat 125 gsm', 'lembar', 1400, 300, 1200, 850, 0, 'Rak Kertas A1'],
                ['BB-KRF-150', 'Kertas Kraft Coklat 150 gsm', 'lembar', 1800, 400, 1500, 1100, 0, 'Rak Kertas A2'],
                ['BB-AP-210', 'Kertas Art Paper 210 gsm', 'lembar', 900, 250, 800, 1850, 0, 'Rak Kertas B1'],
                ['BB-AC-260', 'Kertas Art Carton 260 gsm', 'lembar', 750, 200, 700, 2400, 0, 'Rak Kertas B2'],
                ['BB-DPX-250', 'Kertas Duplex 250 gsm', 'lembar', 1000, 300, 900, 1350, 1, 'Rak Karton C1'],
                ['BB-EFL-01', 'Lembaran Karton E-Flute', 'lembar', 500, 150, 450, 2900, 1, 'Rak Karton C2'],
                ['BB-SPB-75', 'Kain Spunbond / Furing 75 gsm', 'meter', 600, 150, 500, 6200, 2, 'Rak Kain D1'],
                ['BB-TAL-KR', 'Tali Kertas Pilin', 'meter', 4000, 600, 3000, 180, 3, 'Rak Aksesoris E1'],
                ['BB-TAL-KU', 'Tali Kur Nylon', 'meter', 3500, 500, 2500, 320, 3, 'Rak Aksesoris E2'],
                ['BB-LAM-01', 'Plastik Laminasi Glossy / Doff', 'lembar', 1200, 300, 1000, 420, 3, 'Rak Finishing F1'],
                ['BB-LEM-01', 'Lem Perekat Kemasan', 'kg', 40, 10, 35, 38000, 3, 'Rak Finishing F2'],
                ['BB-MIK-01', 'Lembar Mika Transparan', 'lembar', 450, 100, 400, 1650, 1, 'Rak Karton C3'],
            ];

            $materials = [];
            foreach ($materialSpecs as [$code, $name, $unit, $stock, $min, $target, $cost, $supplierIdx, $loc]) {
                $item = Item::updateOrCreate(
                    ['code' => $code],
                    [
                        'name' => $name,
                        'kind' => 'material',
                        'category' => 'Bahan Baku',
                        'unit' => $unit,
                        'minimum' => $min,
                        'target' => $target,
                        'cost_price' => $cost,
                        'supplier_id' => $suppliers[$supplierIdx]->id,
                        'location' => $loc,
                        'verification_status' => 'verified',
                    ]
                );

                if ((float) $item->stock === 0.0 && ! $item->movements()->exists()) {
                    Ledger::move($users['warehouse'], $item, $stock, 'Saldo awal', 'SALDO-AWAL-REAL', 'seed-real-mat-'.$code, 'Saldo awal simulasi bahan nyata');
                }
                $materials[$code] = $item->fresh();
            }

            foreach ([
                ['Rumah Bakpia Pathok 88', '0813-2800-8801', 'Jl. Karel Sasuit Tubun No. 45, Ngampilan, Yogyakarta'],
                ['Toko Batik Malioboro', '0813-2800-8802', 'Jl. Malioboro No. 112, Yogyakarta'],
                ['Roastery Kopi Merapi', '0813-2800-8803', 'Jl. Kaliurang Km 9, Sleman, DIY'],
                ['Catering Gudeg Yu Sari', '0813-2800-8804', 'Jl. Wijilan No. 18, Yogyakarta'],
                ['Pizza Nusantara Jogja', '0813-2800-8805', 'Jl. Seturan Raya No. 22, Depok, Sleman'],
                ['Oleh-Oleh Coklat Jogja', '0813-2800-8806', 'Jl. Tirtodipuran No. 10, Mantrijeron, Yogyakarta'],
            ] as [$cName, $cPhone, $cAddr]) {
                Customer::firstOrCreate(
                    ['name' => $cName],
                    ['phone' => $cPhone, 'address' => $cAddr, 'notes' => 'Pelanggan katalog TasKainMurah.com']
                );
            }

            $bomSeriesCount = 0;
            foreach ($products as $p) {
                $code = $p['suggested_code'];
                $category = $p['category'];
                $isActive = (bool) ($p['active_default'] ?? true);
                $price = (int) ($p['price_idr'] ?? 0);
                $defaultCost = $price > 0 ? (int) round($price * 0.58) : 0;

                $location = match ($category) {
                    'Box & Kemasan' => 'Rak Box & Kemasan',
                    'Spunbond / Furing' => 'Rak Tas Spunbond',
                    default => 'Rak Paperbag Ready',
                };

                $item = Item::updateOrCreate(
                    ['code' => $code],
                    [
                        'name' => $p['name'],
                        'kind' => 'product',
                        'category' => $category,
                        'unit' => 'pcs',
                        'material' => $p['suggested_material'],
                        'dimensions' => $p['dimensions'],
                        'weight_kg' => $p['weight_kg'],
                        'color' => $p['suggested_color'] ?? 'kraft',
                        'price' => $price,
                        'cost_price' => $defaultCost,
                        'minimum' => $isActive ? 60 : 0,
                        'target' => $isActive ? 200 : 0,
                        'location' => $location,
                        'active' => $isActive,
                        'verification_status' => $isActive ? 'verified' : 'staging',
                        'source_url' => $p['source_url'],
                    ]
                );

                if ($isActive && (float) $item->stock === 0.0 && ! $item->movements()->exists()) {
                    $initialQty = match ($category) {
                        'Box & Kemasan' => 140 + (((int) $p['seq'] * 17) % 160),
                        'Spunbond / Furing' => 160 + (((int) $p['seq'] * 19) % 140),
                        default => 120 + (((int) $p['seq'] * 23) % 240),
                    };
                    Ledger::move($users['warehouse'], $item, $initialQty, 'Saldo awal', 'SALDO-AWAL-REAL', 'seed-real-prod-'.$code, 'Saldo awal simulasi (situs publik hanya menampilkan instock)');
                }

                $bomLines = $this->bomLinesForProduct($p, $materials);
                if ($bomLines !== [] && ! $item->bom()->exists()) {
                    foreach ($bomLines as $line) {
                        Bom::create([
                            'item_id' => $item->id,
                            'material_id' => $line['material_id'],
                            'per_unit' => $line['per_unit'],
                            'cadangan_persen' => $line['cadangan_persen'],
                            'catatan' => $line['catatan'],
                        ]);
                    }
                    $item->update([
                        'bom_updated_at' => now(),
                        'cost_price' => (int) round(collect($bomLines)->sum(fn ($l) => $l['per_unit'] * (1 + $l['cadangan_persen'] / 100) * $l['cost'])),
                    ]);
                    $bomSeriesCount++;
                }
            }

            Settings::put('real_catalog_seeded', now()->toIso8601String());
            Settings::put('real_catalog_count', (string) count($products));
            $this->command?->info('TaskainMurahSeeder selesai: '.count($products).' produk, '.count($materials).' bahan baku, '.$bomSeriesCount.' BOM seri utama.');
        });
    }

    private function bomLinesForProduct(array $product, array $materials): array
    {
        $upper = Str::upper((string) $product['name']);
        $cat = (string) ($product['category'] ?? '');

        if ($cat === 'Spunbond / Furing' || Str::startsWith($upper, 'FURING')) {
            return [
                ['material_id' => $materials['BB-SPB-75']->id, 'per_unit' => 0.35, 'cadangan_persen' => 5, 'catatan' => 'Kain furing 75 gsm pola lipat', 'cost' => $materials['BB-SPB-75']->cost_price],
                ['material_id' => $materials['BB-LEM-01']->id, 'per_unit' => 0.004, 'cadangan_persen' => 2, 'catatan' => 'Benang/finishing jahit press', 'cost' => $materials['BB-LEM-01']->cost_price],
            ];
        }

        if ($cat === 'Box & Kemasan') {
            $baseCode = Str::contains($upper, ['PIZZA', 'E-FLUTE', 'KARTON']) ? 'BB-EFL-01' : (Str::contains($upper, 'MIKA') ? 'BB-MIK-01' : 'BB-DPX-250');

            return [
                ['material_id' => $materials[$baseCode]->id, 'per_unit' => 0.5, 'cadangan_persen' => 4, 'catatan' => 'Pola die-cut kotak kemasan', 'cost' => $materials[$baseCode]->cost_price],
                ['material_id' => $materials['BB-LEM-01']->id, 'per_unit' => 0.008, 'cadangan_persen' => 5, 'catatan' => 'Lem sudut & tutup kemasan', 'cost' => $materials['BB-LEM-01']->cost_price],
            ];
        }

        if (preg_match('/^(AP\d|AS\s|ASR\s)/', $upper)) {
            $paper = Str::contains($upper, 'AP') ? 'BB-AP-210' : 'BB-KRF-150';
            $rope = Str::contains($upper, 'AP') ? 'BB-TAL-KU' : 'BB-TAL-KR';
            $lines = [
                ['material_id' => $materials[$paper]->id, 'per_unit' => 0.5, 'cadangan_persen' => 4, 'catatan' => '2 pcs per lembar cetak', 'cost' => $materials[$paper]->cost_price],
                ['material_id' => $materials[$rope]->id, 'per_unit' => 0.65, 'cadangan_persen' => 5, 'catatan' => 'Sepasang tali jinjing', 'cost' => $materials[$rope]->cost_price],
            ];
            if (Str::contains($upper, 'AP')) {
                $lines[] = ['material_id' => $materials['BB-LAM-01']->id, 'per_unit' => 0.5, 'cadangan_persen' => 3, 'catatan' => 'Laminasi pelindung cetak', 'cost' => $materials['BB-LAM-01']->cost_price];
            }

            return $lines;
        }

        if (preg_match('/^TB/', $upper)) {
            return [
                ['material_id' => $materials['BB-KRF-125']->id, 'per_unit' => 0.45, 'cadangan_persen' => 4, 'catatan' => 'Pola paperbag kraft TB', 'cost' => $materials['BB-KRF-125']->cost_price],
                ['material_id' => $materials['BB-TAL-KR']->id, 'per_unit' => 0.6, 'cadangan_persen' => 5, 'catatan' => 'Tali kertas pilin standar', 'cost' => $materials['BB-TAL-KR']->cost_price],
            ];
        }

        return [];
    }
}

<?php

namespace Database\Seeders;

use App\Models\Item;
use App\Models\PriceProposal;
use App\Models\User;
use App\Services\CatalogImport;
use App\Services\Warehouse;
use App\Support\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CatalogDemoSeeder extends Seeder
{
    public function run(): void
    {
        $database = DB::connection();
        $allowedSqlite = $database->getDriverName() === 'sqlite'
            && (app()->environment('testing') || (app()->environment('local') && basename($database->getDatabaseName()) === 'demo.sqlite'));
        $allowedLocalMysql = $database->getDriverName() === 'mysql'
            && app()->environment('local')
            && $database->getDatabaseName() === 'cvpaperbagnew';
        if (! $allowedSqlite && ! $allowedLocalMysql) {
            throw new \RuntimeException('Katalog simulasi hanya untuk database demo lokal (demo.sqlite / cvpaperbagnew) atau pengujian.');
        }
        if (Settings::get('catalog_demo_v2_seeded')) {
            return;
        }
        DB::transaction(function () {
            $admin = User::where('email', 'admin@paperbag.test')->where('role', 'admin')->firstOrFail();
            $assistant = User::where('email', 'assistant@paperbag.test')->where('role', 'assistant')->firstOrFail();
            $leader = User::where('email', 'leader@paperbag.test')->where('role', 'leader')->firstOrFail();
            $warehouse = new Warehouse(User::where('email', 'warehouse@paperbag.test')->where('role', 'warehouse')->firstOrFail());
            $importer = new CatalogImport;
            $snapshot = $importer->read(base_path('docs/data/taskainmurah-catalog.snapshot.json'));
            $importer->apply($snapshot, $admin);
            $names = require __DIR__.'/data/taskainmurah-products.php';
            $disk = Storage::disk('local');
            $sourceIds = array_map(fn ($product) => 'taskainmurah:'.$product['source_product_id'], $snapshot['products']);
            $items = Item::whereIn('catalog_source_id', $sourceIds)->get()->keyBy('catalog_source_id');
            foreach ($snapshot['products'] as $index => $product) {
                $id = (int) $product['source_product_id'];
                $item = $items['taskainmurah:'.$id];
                $data = ['catalog_metadata' => array_replace($item->catalog_metadata, ['demo_data' => true])];
                if (isset($names[$id]) && $item->name === $product['name']) {
                    $data['name'] = $names[$id];
                }
                $photo = __DIR__.'/data/catalog-photos/'.$id.'.jpg';
                if ((! $item->photo_path || ! $disk->exists($item->photo_path)) && is_file($photo)) {
                    $path = 'catalog-demo/'.$id.'.jpg';
                    if (! $disk->put($path, file_get_contents($photo))) {
                        throw new \RuntimeException('Foto katalog demo '.$id.' gagal disimpan.');
                    }
                    $data['photo_path'] = $path;
                }
                $item->update($data);

                if ((int) $item->price === 0) {
                    $reason = $item->catalog_price
                        ? 'Harga acuan produk sesuai daftar tarif katalog.'
                        : 'Harga standar produk ditetapkan untuk penjualan.';
                    $price = (int) ($item->catalog_price ?? 1500);
                    $decidedAt = now();
                    $item->update(['price' => $price, 'price_verified_at' => $decidedAt]);
                    PriceProposal::create([
                        'item_id' => $item->id, 'previous_price' => 0, 'proposed_price' => $price,
                        'reason' => $reason, 'status' => 'approved', 'created_by' => $assistant->id,
                        'decided_by' => $leader->id, 'decided_at' => $decidedAt,
                    ]);
                }
                if (! $item->stock_verified_at) {
                    $warehouse->adjust($item, (float) $item->stock, max($item->stock, $item->reserved, 200 + ($index % 10) * 20),
                        'Stok awal produk sesuai pencatatan inventori gudang.', (string) Str::uuid());
                }
            }

            Item::where('kind', 'product')->whereNull('catalog_source_id')
                ->whereIn('code', ['PB-KRF-M', 'PB-WHT-M', 'PB-KRF-L', 'PB-NVY-P', 'PB-CRM-S', 'PB-WHT-S'])
                ->whereHas('movements', fn ($query) => $query->where('reference', 'AWAL-DEMO'))
                ->update(['active' => false]);
            Settings::put('catalog_demo_v2_seeded', now()->toIso8601String());
        });
    }
}

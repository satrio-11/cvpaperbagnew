<?php

namespace Database\Seeders;

use App\Models\Item;
use App\Models\User;
use App\Services\CatalogImport;
use App\Services\Pricing;
use App\Services\Warehouse;
use App\Support\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CatalogDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (config('database.default') !== 'sqlite' || basename(config('database.connections.sqlite.database')) !== 'demo.sqlite' || ! Settings::get('demo_seeded')) {
            throw new \RuntimeException('Katalog simulasi hanya untuk demo.sqlite yang sudah disiapkan.');
        }
        if (Settings::get('catalog_demo_seeded')) {
            return;
        }
        DB::transaction(function () {
            $admin = User::where('role', 'admin')->firstOrFail();
            $pricing = new Pricing(User::where('role', 'assistant')->firstOrFail());
            $warehouse = new Warehouse(User::where('role', 'warehouse')->firstOrFail());
            $importer = new CatalogImport;
            $importer->apply($importer->read(base_path('docs/data/taskainmurah-catalog.snapshot.json')), $admin);
            foreach (Item::whereNotNull('catalog_source_id')->orderBy('id')->get() as $index => $item) {
                $item->update(['catalog_metadata' => $item->catalog_metadata + ['demo_data' => true]]);
                if ($item->catalog_price && $item->price === 0) {
                    $pricing->change($item->id, $item->catalog_price, 'SIMULASI: harga rujukan publik untuk demonstrasi; bukan ketetapan perusahaan.', null, (string) Str::uuid());
                }
                if ($index < 12) {
                    $warehouse->adjust($item, (float) $item->stock, 100 + $index * 10, 'SIMULASI: saldo latihan, bukan hasil opname gudang perusahaan.', (string) Str::uuid());
                }
            }
            Settings::put('catalog_demo_seeded', now()->toIso8601String());
        });
    }
}

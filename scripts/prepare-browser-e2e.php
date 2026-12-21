<?php

use App\Models\Bom;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Ledger;
use App\Support\Settings;
use Database\Seeders\DemoSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$dir = base_path('artifacts/iscp-ui-'.date('YmdHis').'-'.bin2hex(random_bytes(3)));
File::ensureDirectoryExists($dir);
$db = $dir.'/testing.sqlite';
File::put($db, '');
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $db,
    'database.connections.sqlite.url' => null, 'filesystems.disks.local.root' => $dir.'/private']);
DB::purge('sqlite');
if (Artisan::call('migrate', ['--force' => true]) !== 0
    || Artisan::call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}
Settings::put('automated_test_fixture', 'ISCP_AUTOMATED_TEST');
$leader = User::where('role', 'warehouse')->first();
$spec = ['material' => 'Kraft Paper', 'grammage' => 150, 'dimensions' => '25 × 12 × 32 cm', 'print' => 'Logo 1 warna',
    'handle' => 'Tali kertas pilin', 'finishing' => 'Tanpa laminasi'];
$product = Item::create(['code' => 'E2E-PROD', 'name' => 'E2E Paperbag Kraft', 'kind' => 'product', 'unit' => 'pcs',
    'price' => 2500, 'minimum' => 120, 'target' => 200, 'spesifikasi_bom' => $spec]);
$material = Item::create(['code' => 'E2E-KRAFT', 'name' => 'E2E Kraft 150 gsm', 'kind' => 'material', 'unit' => 'lembar', 'minimum' => 220, 'target' => 1000]);
$stock = Item::create(['code' => 'KS-STOK', 'name' => 'Katalon Paperbag Siap Jual', 'kind' => 'product', 'unit' => 'pcs',
    'price' => 2500, 'minimum' => 30, 'target' => 200]);
$restock = Item::create(['code' => 'KS-RESTOCK', 'name' => 'Katalon Paperbag Restock', 'kind' => 'product', 'unit' => 'pcs',
    'price' => 2500, 'minimum' => 500, 'target' => 800]);
$supply = Item::create(['code' => 'KS-BAHAN', 'name' => 'Katalon Kertas Restock', 'kind' => 'material', 'unit' => 'lembar',
    'minimum' => 100, 'target' => 200, 'supplier_id' => Supplier::first()->id]);
DB::transaction(function () use ($leader, $product, $material, $stock) {
    Ledger::move($leader, $product, 200, 'Saldo awal', 'E2E', 'e2e-open-product');
    Ledger::move($leader, $material, 300, 'Saldo awal', 'E2E', 'e2e-open-material');
    Ledger::move($leader, $stock, 200, 'Saldo awal', 'KS', 'ks-open-product');
});
Bom::create(['item_id' => $product->id, 'material_id' => $material->id, 'per_unit' => 1.04]);
$restock->bom()->create(['material_id' => $supply->id, 'per_unit' => 0.5, 'cadangan_persen' => 5, 'catatan' => 'Dua potong bersih per lembar.']);
$fixture = ['database' => $db, 'product_id' => $product->id, 'material_id' => $material->id, 'customer_id' => Customer::first()->id, 'supplier_id' => Supplier::first()->id,
    'operator_id' => User::where('role', 'operator')->first()->id, 'proof' => $dir.'/private/demo/agreement-2.png', 'design' => $dir.'/private/demo/design-2.png',
    'private_storage' => $dir.'/private',
    'due_date' => today()->addDays(14)->toDateString(), 'today' => today()->toDateString()];
file_put_contents(base_path('artifacts/browser-fixture.json'), json_encode($fixture, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo $db.PHP_EOL;

<?php

use App\Models\Bom;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Ledger;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$dir = base_path('artifacts');
if (! is_dir($dir)) {
    mkdir($dir);
}$db = $dir.'/browser-e2e-'.date('YmdHis').'.sqlite';
$pdo = new PDO('sqlite:'.database_path('demo.sqlite'));
$stmt = $pdo->prepare('VACUUM INTO ?');
$stmt->execute([$db]);
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $db]);
DB::purge('sqlite');
$leader = User::where('role', 'warehouse')->first();
$product = Item::create(['code' => 'E2E-PROD', 'name' => 'E2E Paperbag Kraft', 'kind' => 'product', 'unit' => 'pcs', 'price' => 2500, 'minimum' => 120, 'target' => 200]);
$material = Item::create(['code' => 'E2E-KRAFT', 'name' => 'E2E Kraft 150 gsm', 'kind' => 'material', 'unit' => 'lembar', 'minimum' => 220, 'target' => 1000]);
DB::transaction(function () use ($leader, $product, $material) {
    Ledger::move($leader, $product, 200, 'Saldo awal', 'E2E', 'e2e-open-product');
    Ledger::move($leader, $material, 300, 'Saldo awal', 'E2E', 'e2e-open-material');
});
Bom::create(['item_id' => $product->id, 'material_id' => $material->id, 'per_unit' => 1.04]);
$fixture = ['database' => $db, 'product_id' => $product->id, 'material_id' => $material->id, 'customer_id' => Customer::first()->id, 'supplier_id' => Supplier::first()->id,
    'operator_id' => User::where('role', 'operator')->first()->id, 'proof' => storage_path('app/private/demo/agreement-2.png'), 'design' => storage_path('app/private/demo/design-2.png'),
    'due_date' => today()->addDays(14)->toDateString(), 'today' => today()->toDateString()];
file_put_contents($dir.'/browser-fixture.json', json_encode($fixture, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo $db.PHP_EOL;

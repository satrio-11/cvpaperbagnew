<?php

// Two independent processes against an isolated SQLite or explicitly named MySQL test database.
use App\Models\Customer;
use App\Models\Item;
use App\Models\Order;
use App\Models\PurchaseLine;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Ledger;
use App\Services\Sales;
use App\Services\Warehouse;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$mode = $argv[1] ?? 'parent';
function configureCheckDatabase(string $db): void
{
    if ($db === 'mysql') {
        if (config('database.default') !== 'mysql' || ! preg_match('/^iscp_final_test_[a-z0-9_]+$/', DB::connection()->getDatabaseName())) {
            throw new RuntimeException('MySQL test requires an isolated iscp_final_test_ database.');
        }
    } else {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $db]);
        DB::purge('sqlite');
    }
}
if (in_array($mode, ['worker', 'purchase-worker'], true)) {
    [$unused,$unused2,$db,$input,$actorId,$barrier] = $argv;
    configureCheckDatabase($db);
    while (! is_file($barrier)) {
        usleep(10000);
    }
    $actor = User::findOrFail($actorId);
    try {
        if ($mode === 'purchase-worker') {
            $data = json_decode(file_get_contents($input), true, flags: JSON_THROW_ON_ERROR);
            (new Warehouse($actor))->purchase($data, (string) Str::uuid());
            echo 'requested';
        } else {
            (new Sales($actor))->confirm(Order::findOrFail($input), (string) Str::uuid());
            echo 'allocated';
        }
    } catch (ValidationException $e) {
        echo $mode === 'purchase-worker' && str_contains($e->getMessage(), 'saran terbaru 0')
            ? 'duplicate_blocked' : 'stock_blocked';
    }
    exit;
}
function race(string $mode, string $db, array $inputs, int $userId, string $barrier): array
{
    DB::disconnect();
    $processes = [];
    foreach ($inputs as $input) {
        $process = proc_open([PHP_BINARY, __FILE__, $mode, $db, (string) $input, (string) $userId, $barrier],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
        $processes[] = [$process, $pipes];
    }
    file_put_contents($barrier, 'go');
    $results = [];
    foreach ($processes as [$process, $pipes]) {
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        $results[] = compact('out', 'err', 'code');
    }
    DB::reconnect();

    return $results;
}
$dir = base_path('artifacts/concurrency-'.date('YmdHis').'-'.bin2hex(random_bytes(2)));
mkdir($dir, 0777, true);
$db = $mode === '--mysql' ? 'mysql' : $dir.'/test.sqlite';
if ($db !== 'mysql') {
    touch($db);
}
configureCheckDatabase($db);
Artisan::call('migrate', ['--force' => true]);
$user = User::create(['name' => 'Concurrency Test', 'email' => 'concurrency@test.test', 'role' => 'sales', 'password' => 'unusable-test-password']);
$customer = Customer::create(['name' => 'Concurrency', 'address' => 'Test']);
$item = Item::create(['code' => 'CONCURRENT', 'name' => 'Stock race', 'kind' => 'product', 'price' => 2500]);
DB::transaction(fn () => Ledger::move($user, $item, 200, 'Opening', 'TEST', 'concurrent-opening'));
$sales = new Sales($user);
$orders = [];
foreach ([150, 100] as $qty) {
    $o = Order::find($sales->create(['type' => 'ready', 'customer_id' => $customer->id, 'address' => 'Test', 'delivery_method' => 'pickup', 'title' => 'Concurrent '.$qty,
        'due_date' => today()->addDay(), 'lines' => [['item_id' => $item->id, 'quantity' => $qty]]], (string) Str::uuid()));
    $sales->payment($o, ['amount' => $qty * 2500, 'method' => 'cash', 'reference' => 'TEST', 'notes' => 'Test receipt'], (string) Str::uuid(), true);
    $orders[] = $o;
}
$results = race('worker', $db, array_map(fn (Order $order) => $order->id, $orders), $user->id, $dir.'/stock-go');
$stock = $item->fresh();
$statuses = Order::whereIn('id', array_map(fn (Order $order) => $order->id, $orders))->pluck('status')->all();
$passed = count(array_filter($results, fn ($r) => $r['out'] === 'allocated')) === 1 && count(array_filter($results, fn ($r) => $r['out'] === 'stock_blocked')) === 1 && $stock->stock == 200 && $stock->reserved <= 200 && count(array_filter($statuses, fn ($s) => $s === 'confirmed')) === 1;

$head = User::create(['name' => 'Purchase Race', 'email' => 'concurrent-purchase@test.test', 'role' => 'warehouse', 'password' => 'unusable-test-password']);
$supplier = Supplier::create(['name' => 'Purchase Race Supplier']);
$material = Item::create(['code' => 'RACE-MATERIAL', 'name' => 'Purchase race', 'kind' => 'material', 'unit' => 'lembar', 'minimum' => 100, 'target' => 300]);
DB::transaction(fn () => Ledger::move($head, $material, 80, 'Opening', 'TEST', 'concurrent-material-opening'));
$purchaseInput = $dir.'/purchase.json';
file_put_contents($purchaseInput, json_encode(['supplier_id' => $supplier->id, 'reason' => 'Stok bahan rendah',
    'expected_date' => today()->addDay()->toDateString(), 'channel' => 'Email', 'recommendation_item_id' => $material->id,
    'lines' => [['item_id' => $material->id, 'quantity' => 220, 'unit_price' => 1000]]], JSON_THROW_ON_ERROR));
$purchaseResults = race('purchase-worker', $db, [$purchaseInput, $purchaseInput], $head->id, $dir.'/purchase-go');
$lines = PurchaseLine::where('item_id', $material->id)->get();
$purchaseStatus = array_column($purchaseResults, 'out');
sort($purchaseStatus);
$purchasePassed = $purchaseStatus === ['duplicate_blocked', 'requested'] && $lines->count() === 1
    && (float) $lines->first()->quantity === 220.0 && $material->fresh()->available === 80.0;
$passed = $passed && $purchasePassed;
$report = ['passed' => $passed, 'processes' => $results, 'stock' => $stock->stock, 'reserved' => $stock->reserved, 'available' => $stock->available,
    'statuses' => $statuses, 'database' => $db, 'purchase_race' => ['passed' => $purchasePassed, 'processes' => $purchaseResults, 'lines' => $lines->count()]];
file_put_contents(base_path('artifacts/concurrency-'.($db === 'mysql' ? 'mysql' : 'sqlite').'-result.json'), json_encode($report, JSON_PRETTY_PRINT));
echo json_encode($report, JSON_PRETTY_PRINT).PHP_EOL;
exit($passed ? 0 : 1);

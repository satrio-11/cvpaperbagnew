<?php

// Isolated SQLite file and two independent PHP processes; never uses demo.sqlite.
use App\Models\Customer;
use App\Models\Item;
use App\Models\Order;
use App\Models\User;
use App\Services\Ledger;
use App\Services\Sales;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$mode = $argv[1] ?? 'parent';
if ($mode === 'worker') {
    [$unused,$unused2,$db,$orderId,$actorId,$barrier] = $argv;
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $db]);
    DB::purge('sqlite');
    while (! is_file($barrier)) {
        usleep(10000);
    }
    try {
        (new Sales(User::findOrFail($actorId)))->confirm(Order::findOrFail($orderId), (string) Str::uuid());
        echo 'allocated';
    } catch (ValidationException $e) {
        echo 'stock_blocked';
    }
    exit;
}
$dir = base_path('artifacts/concurrency-'.date('YmdHis').'-'.bin2hex(random_bytes(2)));
mkdir($dir, 0777, true);
$db = $dir.'/test.sqlite';
touch($db);
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $db]);
DB::purge('sqlite');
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
    $sales->payment($o, ['amount' => $qty * 2500, 'method' => 'cash', 'reference' => 'TEST', 'notes' => 'Test receipt'], (string) Str::uuid());
    $sales->verify($o->payments()->first(), true, (string) Str::uuid());
    $orders[] = $o;
}
DB::disconnect();
$barrier = $dir.'/go';
$processes = [];
foreach ($orders as $o) {
    $pipes = [];
    $process = proc_open([PHP_BINARY, __FILE__, 'worker', $db, (string) $o->id, (string) $user->id, $barrier], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
    $processes[] = [$process, $pipes];
}
file_put_contents($barrier, 'go');
$results = [];
foreach ($processes as [$process,$pipes]) {
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);
    $results[] = compact('out', 'err', 'code');
}
DB::reconnect();
$stock = $item->fresh();
$statuses = Order::pluck('status')->all();
$passed = count(array_filter($results, fn ($r) => $r['out'] === 'allocated')) === 1 && count(array_filter($results, fn ($r) => $r['out'] === 'stock_blocked')) === 1 && $stock->stock == 200 && $stock->reserved <= 200 && count(array_filter($statuses, fn ($s) => $s === 'confirmed')) === 1;
$report = ['passed' => $passed, 'processes' => $results, 'stock' => $stock->stock, 'reserved' => $stock->reserved, 'available' => $stock->available, 'statuses' => $statuses, 'database' => $db];
file_put_contents(base_path('artifacts/concurrency-result.json'), json_encode($report, JSON_PRETTY_PRINT));
echo json_encode($report, JSON_PRETTY_PRINT).PHP_EOL;
exit($passed ? 0 : 1);

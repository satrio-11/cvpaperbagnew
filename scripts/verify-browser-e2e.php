<?php

use App\Models\Item;
use App\Models\Order;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\WorkOrder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$fixture = json_decode(file_get_contents(base_path('artifacts/browser-fixture.json')), true);
$result = json_decode(file_get_contents(base_path('artifacts/browser-e2e-result.json')), true);
if (! ($result['passed'] ?? false)) {
    fwrite(STDERR, 'Browser scenario has not passed.');
    exit(1);
}
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $fixture['database'],
    'database.connections.sqlite.url' => null]);
DB::purge('sqlite');
$ready = Order::find(basename($result['ready']['path']));
$custom = Order::find(basename($result['custom']['path']));
$work = WorkOrder::with('materials', 'stages.submissions')->find(basename($result['work']));
$restock = WorkOrder::find(basename($result['restockWork']));
$exception = Order::findOrFail(basename($result['exception']['path']));
$product = Item::find($fixture['product_id']);
$material = Item::find($fixture['material_id']);
$po = PurchaseOrder::with('lines.receipts')->where('work_order_id', $work->id)->first();
$checks = [
    'ready_completed' => $ready->status === 'completed' && $ready->paid === 250000 && $ready->lines->sum('delivered') === 100,
    'custom_completed' => $custom->status === 'completed' && $custom->paid === 2000000 && $custom->outstanding === 0 && $custom->lines->sum('delivered') === 500,
    'sales_confirms_financial_transactions' => collect([$ready, $custom, $exception])->flatMap(fn ($order) => $order->payments)
        ->every(fn ($payment) => $payment->status === 'verified' && $payment->verified_by === $payment->created_by
            && $payment->creator->role === 'sales' && $payment->verified_at !== null),
    'refund_is_traced_separately' => $exception->status === 'cancelled' && $exception->paid === 0
        && $exception->payments()->where('kind', 'refund')->where('amount', 62500)->count() === 1,
    'historical_pending_remains_pending' => Order::where('title', 'Kemasan buket Bloom Florist')->firstOrFail()->payments()->where('status', 'pending')->count() === 1,
    'custom_stock_zero' => $custom->lines->first()->item->stock == 0 && $custom->lines->first()->item->reserved == 0,
    'unique_final_qc_500' => $work->final_passed === 500 && $work->stages->first()->passed === 500 && $work->stages->first()->submissions->sum('quantity') === 520,
    'material_30' => $material->stock == 30,
    'material_reconciled' => $work->materials->first()->issued == 520 && $work->materials->first()->returned == 10 && $work->materials->first()->consumed == 500 && $work->materials->first()->waste == 10,
    'supplier_obligation_10' => $po->lines->first()->quantity - $po->lines->first()->accepted == 10 && $po->lines->first()->receipts->sum('returned') == 10,
    'restock_completed' => $restock->status === 'closed' && $restock->received === 100 && $restock->productionRequest->order_line_id === null,
    'ready_stock_200' => $product->stock == 200 && $product->reserved == 0,
    'all_ledgers_consistent' => Item::all()->every(fn ($i) => round($i->stock - StockMovement::where('item_id', $i->id)->sum('quantity'), 3) == 0),
    'all_reservations_consistent' => Item::all()->every(fn ($i) => round($i->reserved - DB::table('reservations')->where('item_id', $i->id)->sum('quantity'), 3) == 0),
];
$report = ['passed' => ! in_array(false, $checks, true), 'checks' => $checks, 'product' => ['physical' => $product->stock, 'allocated' => $product->reserved], 'material' => $material->stock, 'custom_paid' => $custom->paid];
file_put_contents(base_path('artifacts/browser-e2e-database.json'), json_encode($report, JSON_PRETTY_PRINT));
echo json_encode($report, JSON_PRETTY_PRINT).PHP_EOL;
exit($report['passed'] ? 0 : 1);

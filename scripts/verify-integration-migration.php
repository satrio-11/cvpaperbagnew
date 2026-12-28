<?php

// Always creates a disposable SQLite database. Never migrates the configured working database.
use App\Models\Item;
use App\Models\MaterialRequirement;
use App\Models\ProductionRequest;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Ledger;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$directory = base_path('artifacts/integration-migration-'.date('YmdHis').'-'.bin2hex(random_bytes(3)));
mkdir($directory, 0777, true);
$database = $directory.'/test.sqlite';
touch($database);
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $database, 'database.connections.sqlite.url' => null]);
DB::purge('sqlite');
$baseline = array_values(array_filter(glob(base_path('database/migrations/*.php')), fn ($path) => basename($path) < '2026_12_26_000070'));
$migrate = function (array $options = []): void {
    if (Artisan::call('migrate', $options + ['--force' => true]) !== 0) {
        throw new RuntimeException(Artisan::output());
    }
};
$migrate(['--path' => $baseline, '--realpath' => true]);
$actor = User::create(['name' => 'Aktor historis uji', 'email' => 'migration@example.test', 'role' => 'warehouse', 'password' => 'unusable-test-password']);
$operator = User::create(['name' => 'Operator historis uji', 'email' => 'migration-operator@example.test', 'role' => 'operator', 'password' => 'unusable-test-password']);
$item = Item::create(['code' => 'LEGACY-MAT', 'name' => 'Bahan historis', 'kind' => 'material', 'unit' => 'lembar']);
$product = Item::create(['code' => 'LEGACY-PROD', 'name' => 'Produk historis', 'kind' => 'product', 'price' => 1000]);
$request = ProductionRequest::create(['number' => 'LEGACY-RST', 'type' => 'restock', 'item_id' => $product->id, 'quantity' => 10, 'due_date' => today()]);
$work = WorkOrder::create(['number' => 'LEGACY-SPK', 'production_request_id' => $request->id, 'operator_id' => $operator->id, 'quantity' => 10,
    'start_date' => today(), 'due_date' => today(), 'quality_standard' => 'Standar historis', 'status' => 'closed', 'created_by' => $actor->id]);
$material = MaterialRequirement::create(['work_order_id' => $work->id, 'item_id' => $item->id, 'quantity' => 5, 'issued' => 5, 'consumed' => 5]);
DB::transaction(function () use ($actor, $item) {
    Ledger::move($actor, $item, 100, 'Saldo awal', 'LEGACY', 'legacy-open');
    Ledger::move($actor, $item, -5, 'Pengeluaran lama', 'LEGACY-SPK', 'legacy-issue');
});
$snapshot = function (): array {
    return ['items' => DB::table('items')->count(), 'users' => DB::table('users')->count(), 'works' => DB::table('work_orders')->count(),
        'requirements' => DB::table('material_requirements')->count(), 'movements' => DB::table('stock_movements')->count(),
        'balances' => DB::table('items')->orderBy('id')->get(['id', 'stock', 'reserved'])->toJson(),
        'material' => DB::table('material_requirements')->first(['quantity', 'issued', 'consumed', 'returned', 'waste'])];
};
$before = $snapshot();
$baselineMigrations = DB::table('migrations')->count();
DB::disconnect('sqlite');
copy($database, $directory.'/before.sqlite');
DB::reconnect('sqlite');
$migrate();
$addedMigrations = DB::table('migrations')->count() - $baselineMigrations;
$after = $snapshot();
$foreignKeys = DB::select('PRAGMA foreign_key_check');
$unchanged = json_encode($before) === json_encode($after);
$legacy = ! WorkOrder::findOrFail($work->id)->requires_material_receipt && DB::table('material_transfer_receipts')->count() === 0;
if ($addedMigrations < 1 || Artisan::call('migrate:rollback', ['--step' => $addedMigrations, '--force' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}
$rolledBack = ! Schema::hasTable('schedule_slots') && ! Schema::hasColumn('items', 'catalog_source_id')
    && json_encode($snapshot()) === json_encode($before);
$migrate();
$restored = new PDO('sqlite:'.$directory.'/before.sqlite');
$backupReadable = (int) $restored->query('SELECT COUNT(*) FROM items')->fetchColumn() === $before['items']
    && (float) $restored->query('SELECT stock FROM items WHERE code = \'LEGACY-MAT\'')->fetchColumn() === 95.0;
$report = ['passed' => $unchanged && $legacy && $rolledBack && $backupReadable && count($foreignKeys) === 0,
    'existing_data_unchanged' => $unchanged, 'no_fabricated_legacy_receipts' => $legacy, 'rollback_preserved_existing_data' => $rolledBack,
    'sqlite_backup_restored_and_readable' => $backupReadable, 'foreign_key_errors' => count($foreignKeys), 'before' => $before, 'after' => $after];
file_put_contents(base_path('artifacts/integration-migration-result.json'), json_encode($report, JSON_PRETTY_PRINT));
echo json_encode($report, JSON_PRETTY_PRINT).PHP_EOL;
exit($report['passed'] ? 0 : 1);

<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\Order;
use App\Models\PurchaseOrder;
use App\Models\ScheduleResource;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\DailyCapacity;
use App\Services\Ledger;
use App\Services\MaterialDeliveryService;
use App\Services\MaterialHandover;
use App\Services\Production;
use App\Services\Sales;
use App\Services\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class TableRenameIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private const EXPECTED_RENAMES = [
        'users' => 'pengguna',
        'customers' => 'pelanggan',
        'suppliers' => 'pemasok',
        'items' => 'barang',
        'boms' => 'standar_bahan_bom',
        'price_proposals' => 'riwayat_harga',
        'orders' => 'pesanan',
        'order_lines' => 'detail_pesanan',
        'agreements' => 'kesepakatan_custom',
        'order_revisions' => 'revisi_pesanan',
        'payments' => 'pembayaran',
        'reservations' => 'alokasi_stok',
        'shipments' => 'penyerahan',
        'shipment_lines' => 'detail_penyerahan',
        'production_requests' => 'kebutuhan_produksi',
        'work_orders' => 'spk_produksi',
        'schedule_slots' => 'jadwal_produksi',
        'schedule_resources' => 'lini_produksi',
        'schedule_allocations' => 'alokasi_jadwal_produksi',
        'stages' => 'tahap_produksi',
        'production_daily_logs' => 'log_produksi_harian',
        'production_log_allocations' => 'alokasi_log_produksi',
        'qc_submissions' => 'pengajuan_qc',
        'qc_inspections' => 'pemeriksaan_qc',
        'material_requirements' => 'kebutuhan_bahan_spk',
        'material_additions' => 'tambahan_bahan_spk',
        'material_deliveries' => 'pengiriman_bahan',
        'material_delivery_items' => 'detail_pengiriman_bahan',
        'material_transfers' => 'serah_bahan',
        'material_transfer_lines' => 'detail_serah_bahan',
        'material_transfer_receipts' => 'penerimaan_serah_bahan',
        'material_returns' => 'pengembalian_bahan',
        'material_return_lines' => 'detail_pengembalian_bahan',
        'material_return_receipts' => 'penerimaan_pengembalian_bahan',
        'output_handovers' => 'serah_hasil_produksi',
        'output_receipts' => 'penerimaan_hasil_produksi',
        'purchase_orders' => 'pesanan_pembelian',
        'purchase_lines' => 'detail_pembelian',
        'purchase_receipts' => 'penerimaan_pembelian',
        'stock_movements' => 'mutasi_persediaan',
        'settings' => 'pengaturan',
        'interdivision_notifications' => 'notifikasi_antardivisi',
        'audit_events' => 'jejak_audit',
        'operations' => 'token_operasi',
    ];

    private const INFRA_TABLES = [
        'migrations',
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
        'sessions',
        'password_reset_tokens',
    ];

    public function test_all_business_tables_are_renamed_and_infrastructure_tables_preserved(): void
    {
        foreach (self::EXPECTED_RENAMES as $old => $new) {
            $this->assertFalse(Schema::hasTable($old), "Old table '{$old}' should not exist.");
            $this->assertTrue(Schema::hasTable($new), "New table '{$new}' should exist.");
        }

        foreach (self::INFRA_TABLES as $infra) {
            $this->assertTrue(Schema::hasTable($infra), "Infrastructure table '{$infra}' must be preserved.");
        }
    }

    public function test_migration_stops_and_reports_collision_without_mutating_tables(): void
    {
        $migration = require database_path('migrations/2027_01_01_000010_rename_business_tables_to_erd.php');

        // Rollback cleanly to old names first
        $migration->down();
        $this->assertTrue(Schema::hasTable('orders'));
        $this->assertFalse(Schema::hasTable('pesanan'));

        // Simulate collision: create 'pesanan' while 'orders' exists
        Schema::create('pesanan', function ($t) {
            $t->id();
        });

        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('orders <-> pesanan');
            $migration->up();
        } finally {
            Schema::dropIfExists('pesanan');
            $this->assertTrue(Schema::hasTable('orders'), 'Collision must leave original tables untouched.');
            $migration->up();
        }
    }

    public function test_core_flows_work_end_to_end_on_renamed_tables(): void
    {
        $users = [];
        foreach (['sales', 'warehouse', 'clerk', 'assistant', 'production', 'operator', 'qc'] as $role) {
            $users[$role] = User::create([
                'name' => 'Uji '.$role,
                'email' => $role.'@rename-test.test',
                'role' => $role,
                'password' => 'password1234',
                'active' => true,
            ]);
        }

        // Login works on 'pengguna' table
        $this->post('/login', ['email' => 'sales@rename-test.test', 'password' => 'password1234'])
            ->assertRedirect('/');
        $this->actingAs($users['sales'])->get('/')->assertOk();

        $customer = Customer::create(['name' => 'Pelanggan Uji', 'phone' => '08123456', 'address' => 'Jl. Uji No. 1']);
        $supplier = Supplier::create(['name' => 'Pemasok Uji', 'phone' => '08987654']);
        $product = Item::create(['code' => 'PRD-UJI', 'name' => 'Paperbag Uji', 'kind' => 'product', 'unit' => 'pcs', 'price' => 3000, 'active' => true]);
        $material = Item::create(['code' => 'MAT-UJI', 'name' => 'Kraft Uji', 'kind' => 'material', 'unit' => 'lembar', 'minimum' => 10, 'target' => 100, 'active' => true]);
        ScheduleResource::create(['name' => 'Lini Uji', 'notes' => 'Lini pengujian', 'daily_capacity' => 1000, 'overtime_limit' => 200, 'active' => true]);

        DB::transaction(function () use ($users, $product, $material) {
            Ledger::move($users['warehouse'], $product, 50, 'Saldo awal', 'INIT', (string) Str::uuid());
            Ledger::move($users['warehouse'], $material, 200, 'Saldo awal', 'INIT', (string) Str::uuid());
        });

        // 1. Ready stock -> penyerahan
        $salesSvc = new Sales($users['sales']);
        $readyId = $salesSvc->create([
            'type' => 'ready',
            'customer_id' => $customer->id,
            'delivery_method' => 'pickup',
            'address' => '',
            'ongkos_kirim' => 0,
            'lines' => [['item_id' => $product->id, 'quantity' => 5]],
        ], (string) Str::uuid());
        $ready = Order::findOrFail($readyId);
        $salesSvc->payment($ready, ['amount' => 15000, 'method' => 'cash', 'reference' => 'RS-1', 'proof_path' => 'payments/a.png'], (string) Str::uuid(), true);
        $salesSvc->confirm($ready->fresh(), (string) Str::uuid());
        (new Warehouse($users['clerk']))->ship($ready->fresh(), [
            'recipient' => 'Penerima Uji',
            'lines' => [['line_id' => $ready->lines()->sole()->id, 'quantity' => 5]],
        ], (string) Str::uuid());
        $this->assertDatabaseHas('pesanan', ['id' => $readyId, 'status' => 'completed']);
        $this->assertDatabaseCount('penyerahan', 1);

        // 2. Custom -> SPK -> Pengiriman Bahan -> Serah Bahan -> QC -> STH
        $customId = $salesSvc->create([
            'type' => 'custom',
            'customer_id' => $customer->id,
            'title' => 'Tas Custom Uji',
            'delivery_method' => 'pickup',
            'address' => '',
            'ongkos_kirim' => 0,
            'due_date' => now()->addDays(10)->toDateString(),
            'quantity' => 10,
            'unit_price' => 5000,
            'specification' => [
                'material' => 'Kraft cokelat', 'grammage' => 150, 'dimensions' => '20x10x25 cm',
                'print' => 'Sablon', 'color' => 'Hitam', 'handle' => 'Tali kur', 'finishing' => 'Lipat rapi',
            ],
        ], (string) Str::uuid());
        $custom = Order::findOrFail($customId);
        $salesSvc->agreement($custom, ['channel' => 'WhatsApp', 'contact' => '081', 'agreed_at' => now()->subMinute()->toDateTimeString(), 'proof_path' => 'agreements/a.png'], (string) Str::uuid());
        $salesSvc->payment($custom->fresh(), ['amount' => 25000, 'method' => 'transfer', 'reference' => 'DP-1', 'proof_path' => 'payments/dp.png'], (string) Str::uuid(), true);
        $salesSvc->confirm($custom->fresh(), (string) Str::uuid());

        $need = $custom->fresh()->lines()->sole()->productionRequest;
        $resource = ScheduleResource::firstOrFail();
        $plan = DailyCapacity::plan($resource, 10, DailyCapacity::nextWorkingDay($resource, today()), 'paperbag', false, null, 'custom');
        $workId = (new Production($users['production']))->issue($need, [
            'quantity' => 10,
            'operator_id' => $users['operator']->id,
            'start_date' => $plan['start_date']->toDateString(),
            'due_date' => $plan['ready_estimate']->toDateString(),
            'material_due_date' => $plan['material_due_date']->toDateString(),
            'priority' => 'normal',
            'quality_standard' => 'Standar Uji',
            'materials' => [['item_id' => $material->id, 'quantity' => 12]],
            'stages' => ['Potong & persiapan', 'Finishing pelipat', 'Sebelum packing'],
        ], (string) Str::uuid());
        $work = WorkOrder::with('stages')->findOrFail($workId);
        $this->assertDatabaseHas('alokasi_jadwal_produksi', ['work_order_id' => $work->id]);

        $delivId = (new MaterialDeliveryService($users['warehouse']))->schedule([
            'scheduled_date' => MaterialDeliveryService::nextWorkingDay(today())->toDateString(),
            'scheduled_time' => '09:00',
            'assigned_to' => $users['clerk']->id,
            'work_order_ids' => [$work->id],
        ], (string) Str::uuid());
        $delivery = \App\Models\MaterialDelivery::with('items')->findOrFail($delivId);
        (new MaterialDeliveryService($users['clerk']))->dispatch(
            $delivery,
            $delivery->items->map(fn ($di) => ['delivery_item_id' => $di->id, 'quantity' => (float) $di->planned_quantity])->all(),
            ['notes' => 'Kirim lengkap'],
            (string) Str::uuid()
        );
        $transfer = \App\Models\MaterialTransfer::with('lines')->where('material_delivery_id', $delivId)->sole();
        (new MaterialHandover($users['operator']))->receive($transfer->lines->sole(), 12, 'Diterima utuh', (string) Str::uuid());

        $opSvc = new Production($users['operator']);
        $qcSvc = new Production($users['qc']);
        foreach ($work->stages()->orderBy('position')->get() as $st) {
            $opSvc->start($st, (string) Str::uuid());
            $opSvc->submit($st->fresh(), 10, null, 'Selesai tahap', (string) Str::uuid());
            if ($st->requires_qc) {
                $qcSvc->inspect($st->submissions()->sole(), ['passed' => 10, 'failed' => 0, 'bukti_qc_path' => 'qc/a.png'], (string) Str::uuid());
            }
        }
        (new Production($users['production']))->handoverOutput($work->fresh(), 10, 'STH siap', (string) Str::uuid(), null, 'handover/a.png');
        (new Warehouse($users['clerk']))->receiveOutput($work->fresh(), 10, 'Diterima gudang', (string) Str::uuid());
        $this->assertDatabaseHas('spk_produksi', ['id' => $work->id, 'received' => 10]);

        // 3. Pembelian & penerimaan
        $poId = (new Warehouse($users['warehouse']))->purchase([
            'supplier_id' => $supplier->id,
            'expected_date' => now()->addDays(2)->toDateString(),
            'reason' => 'Stok tambahan uji',
            'supply_override' => 'Kebutuhan uji',
            'channel' => 'WhatsApp',
            'lines' => [['item_id' => $material->id, 'quantity' => 20, 'unit_price' => 1000]],
        ], (string) Str::uuid());
        $po = PurchaseOrder::with('lines')->findOrFail($poId);
        (new Warehouse($users['assistant']))->reviewPurchase($po, true, 'Setuju', (string) Str::uuid());
        (new Warehouse($users['assistant']))->contactSupplier($po->fresh(), ['channel' => 'WhatsApp'], true, (string) Str::uuid());
        (new Warehouse($users['clerk']))->receivePurchase($po->lines->sole(), ['accepted' => 20, 'rejected' => 0, 'notes' => 'Lolos'], (string) Str::uuid());
        $this->assertDatabaseHas('pesanan_pembelian', ['id' => $po->id, 'status' => 'completed']);
        $this->assertDatabaseCount('penerimaan_pembelian', 1);
    }
}

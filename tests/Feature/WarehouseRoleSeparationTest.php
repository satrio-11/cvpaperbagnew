<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\MaterialRequirement;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\OutputHandover;
use App\Models\ProductionRequest;
use App\Models\Stage;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Production;
use App\Services\Sales;
use App\Services\Warehouse;
use App\Support\SampleDeliveryProof;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WarehouseRoleSeparationTest extends TestCase
{
    use RefreshDatabase;

    private array $users = [];
    private Item $product;
    private Item $material;
    private WorkOrder $work;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['sales', 'warehouse', 'clerk', 'production', 'operator', 'qc', 'assistant', 'leader', 'admin'] as $role) {
            $this->users[$role] = User::factory()->create([
                'name' => 'User '.ucfirst($role),
                'role' => $role,
                'active' => true,
            ]);
        }

        $this->product = Item::create([
            'code' => 'PRD-TEST-01',
            'name' => 'Paperbag Restock Uji',
            'kind' => 'product',
            'unit' => 'pcs',
            'price' => 5000,
            'stock' => 10,
            'reserved' => 0,
            'minimum' => 5,
            'target' => 50,
            'active' => true,
        ]);

        $this->material = Item::create([
            'code' => 'BB-TEST-01',
            'name' => 'Kertas Kraft 150 gsm',
            'kind' => 'material',
            'unit' => 'lembar',
            'stock' => 500,
            'reserved' => 0,
            'minimum' => 100,
            'target' => 400,
            'active' => true,
        ]);

        $need = ProductionRequest::create([
            'number' => 'KEB-RBAC-01',
            'type' => 'restock',
            'item_id' => $this->product->id,
            'quantity' => 20,
            'due_date' => today()->addDays(5),
            'reason' => 'Uji pemisahan kewenangan Gudang',
        ]);

        $this->work = WorkOrder::create([
            'number' => 'SPK-RBAC-01',
            'production_request_id' => $need->id,
            'quantity' => 20,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today(),
            'due_date' => today()->addDays(5),
            'quality_standard' => 'Standar mutu uji',
            'priority' => 'normal',
            'status' => 'running',
            'created_by' => $this->users['production']->id,
            'requires_material_receipt' => true,
        ]);

        MaterialRequirement::create([
            'work_order_id' => $this->work->id,
            'item_id' => $this->material->id,
            'quantity' => 20,
            'initial_quantity' => 20,
            'issued' => 20,
        ]);

        $stage = Stage::create([
            'work_order_id' => $this->work->id,
            'name' => 'Sebelum packing',
            'position' => 1,
            'is_final' => true,
            'requires_qc' => true,
            'started_at' => now(),
        ]);

        $stage->submissions()->create([
            'quantity' => 20,
            'reviewed' => 20,
            'passed' => 20,
            'failed' => 0,
            'notes' => 'Hasil QC uji lengkap',
            'submitted_by' => $this->users['operator']->id,
        ]);
    }

    public function test_warehouse_head_is_read_only_on_operational_executions_and_sth_receipt(): void
    {
        $head = $this->users['warehouse'];

        // Head can still monitor Barang masuk / keluar & SPK read-only, WITHOUT confirm buttons
        $this->actingAs($head)->get(route('warehouse.tasks', ['group' => 'in', 'tab' => 'produksi']))
            ->assertOk()
            ->assertSee('SPK-RBAC-01')
            ->assertSee('Menunggu pengajuan')
            ->assertDontSee('dialog-wh-sth-'.$this->work->id, false);

        $this->actingAs($head)->get(route('production.show', $this->work))
            ->assertForbidden();

        // Head is STRICTLY FORBIDDEN on backend execution routes
        $this->actingAs($head)->post(route('warehouse.output', $this->work), [
            'use_sample_proof' => '1', 'operation_token' => (string) Str::uuid(),
            'quantity' => 10,
            'notes' => 'Percobaan ilegal Kepala Gudang',
        ])->assertForbidden();

        $matReq = $this->work->materials()->firstOrFail();
        $this->actingAs($head)->post(route('transfers.prepare', $matReq), [
            'operation_token' => (string) Str::uuid(),
            'quantity' => 5,
        ])->assertForbidden();

        $this->actingAs($head)->post(route('warehouse.material', [$matReq, 'issue']), [
            'use_sample_proof' => '1', 'operation_token' => (string) Str::uuid(),
            'quantity' => 5,
        ])->assertForbidden();

        // Production Head also CANNOT confirm STH receipt on behalf of Gudang
        $this->actingAs($this->users['production'])->post(route('warehouse.output', $this->work), [
            'use_sample_proof' => '1', 'operation_token' => (string) Str::uuid(),
            'quantity' => 10,
            'notes' => 'Percobaan ilegal Kepala Produksi',
        ])->assertForbidden();
    }

    public function test_clerk_receives_sth_only_after_production_issues_it_and_prevents_duplicates(): void
    {
        $clerk = $this->users['clerk'];
        $prodHead = new Production($this->users['production']);

        // Before STH issued: clerk sees Menunggu STH and backend rejects receipt
        $this->actingAs($clerk)->get(route('warehouse.tasks', ['group' => 'in', 'tab' => 'produksi']))
            ->assertOk()
            ->assertSee('Menunggu pengajuan')
            ->assertDontSee('dialog-wh-sth-'.$this->work->id, false);

        try {
            (new Warehouse($clerk))->receiveOutput($this->work, 10, 'Belum ada STH', (string) Str::uuid());
            $this->fail('Receipt without STH must fail.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('belum menerbitkan dokumen serah hasil', implode(' ', $e->errors()['operation'] ?? []));
        }

        // Production Head issues STH for 12 pcs (partial of 18 passed)
        $sthId = $prodHead->handoverOutput($this->work, 12, 'Batch pertama siap diserahkan', (string) Str::uuid());
        $sth = OutputHandover::findOrFail($sthId);

        // Clerk now sees STH and direct Konfirmasi penerimaan button on Barang masuk -> Hasil produksi
        $this->actingAs($clerk)->get(route('warehouse.tasks', ['group' => 'in', 'tab' => 'produksi']))
            ->assertOk()
            ->assertSee($sth->number)
            ->assertSee('Konfirmasi penerimaan')
            ->assertSee('dialog-wh-sth-'.$this->work->id, false);

        // Cannot exceed STH qty (15 > 12)
        try {
            (new Warehouse($clerk))->receiveOutput($this->work, 15, 'Melebihi STH', (string) Str::uuid());
            $this->fail('Receipt exceeding STH qty must fail.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('belum menerbitkan dokumen serah hasil', implode(' ', $e->errors()['operation'] ?? []));
        }

        // Warehouse Head sees Lihat STH read-only (no confirm button!)
        $this->actingAs($this->users['warehouse'])->get(route('warehouse.tasks', ['group' => 'in', 'tab' => 'produksi']))
            ->assertOk()
            ->assertSee($sth->number)
            ->assertSee('Lihat surat')
            ->assertDontSee('dialog-wh-sth-'.$this->work->id, false);

        // Clerk confirms 12 pcs (idempotent with same operation_token)
        $token = (string) Str::uuid();
        $this->actingAs($clerk)->post(route('warehouse.output', $this->work), [
            'use_sample_proof' => '1', 'operation_token' => $token,
            'quantity' => 12,
            'notes' => 'Diterima fisik 12 pcs baik',
        ])->assertRedirect();

        $this->assertSame(22.0, (float) $this->product->fresh()->stock);
        $this->assertSame(12, $this->work->fresh()->received);

        // Retry with same token MUST NOT double-increment stock
        $this->actingAs($clerk)->post(route('warehouse.output', $this->work), [
            'use_sample_proof' => '1', 'operation_token' => $token,
            'quantity' => 12,
            'notes' => 'Diterima fisik 12 pcs baik',
        ])->assertRedirect();

        $this->assertSame(22.0, (float) $this->product->fresh()->stock);
        $this->assertSame(12, $this->work->fresh()->received);

        // Clerk CANNOT manage master items, procurement creation, stock limits, or reports
        $this->actingAs($clerk)->get(route('master.index', 'items'))->assertForbidden();
        $this->actingAs($clerk)->get(route('purchases.create'))->assertForbidden();
        $this->actingAs($clerk)->get(route('reports', ['module' => 'inventory']))->assertForbidden();
        $this->actingAs($clerk)->post(route('inventory.action', [$this->material, 'limits']), [
            'operation_token' => (string) Str::uuid(),
            'minimum' => 50,
            'target' => 200,
        ])->assertForbidden();
    }

    public function test_clerk_receiving_custom_sth_allocates_stock_to_customer_order(): void
    {
        $customer = Customer::create(['name' => 'Pelanggan Custom Uji', 'address' => 'Jl. Uji']);
        $customItem = Item::create([
            'code' => 'CUS-RBAC-01',
            'name' => 'Custom Bag Uji',
            'kind' => 'custom',
            'unit' => 'pcs',
            'stock' => 0,
            'reserved' => 0,
            'active' => true,
        ]);
        $order = Order::create([
            'number' => 'SO-RBAC-01',
            'type' => 'custom',
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'address' => 'Jl. Uji',
            'delivery_method' => 'pickup',
            'title' => 'Custom Bag Uji',
            'status' => 'confirmed',
            'confirmed_at' => now(),
            'due_date' => today()->addDays(7),
            'total' => 500000,
            'deposit_percent' => 50,
            'created_by' => $this->users['sales']->id,
        ]);
        $line = OrderLine::create([
            'order_id' => $order->id,
            'item_id' => $customItem->id,
            'name' => $customItem->name,
            'quantity' => 10,
            'unit_price' => 50000,
        ]);
        $need = ProductionRequest::create([
            'number' => 'KEB-CUS-RBAC',
            'type' => 'custom',
            'order_line_id' => $line->id,
            'item_id' => $customItem->id,
            'quantity' => 10,
            'due_date' => today()->addDays(7),
        ]);
        $work = WorkOrder::create([
            'number' => 'SPK-CUS-RBAC',
            'production_request_id' => $need->id,
            'quantity' => 10,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today(),
            'due_date' => today()->addDays(7),
            'quality_standard' => 'Standar mutu custom',
            'priority' => 'normal',
            'status' => 'running',
            'created_by' => $this->users['production']->id,
            'requires_material_receipt' => true,
        ]);
        $stage = Stage::create([
            'work_order_id' => $work->id,
            'name' => 'Sebelum packing',
            'position' => 1,
            'is_final' => true,
            'requires_qc' => true,
            'started_at' => now(),
        ]);
        $stage->submissions()->create([
            'quantity' => 10,
            'reviewed' => 10,
            'passed' => 10,
            'failed' => 0,
            'notes' => 'Lolos semua',
            'submitted_by' => $this->users['operator']->id,
        ]);

        (new Production($this->users['production']))->handoverOutput($work, 10, 'Custom selesai 10 pcs', (string) Str::uuid());
        (new Warehouse($this->users['clerk']))->receiveOutput($work, 10, 'Diterima Gudang 10 pcs', (string) Str::uuid());

        $this->assertSame(10.0, (float) $customItem->fresh()->stock);
        $this->assertSame(10.0, (float) $customItem->fresh()->reserved);
        $this->assertSame(0.0, (float) $customItem->fresh()->available);
    }

    public function test_pickup_proof_hides_auth_buttons_from_clerk_and_outbound_history_is_accessible(): void
    {
        $customer = Customer::create([
            'name' => 'Studio Ruang Uji',
            'phone' => '08123456789',
            'address' => 'Jl. Pengambilan',
        ]);
        $sales = new Sales($this->users['sales']);
        $orderId = $sales->create([
            'type' => 'ready',
            'customer_id' => $customer->id,
            'delivery_method' => 'pickup',
            'title' => 'Order Pickup Riwayat Uji',
            'lines' => [['item_id' => $this->product->id, 'quantity' => 5]],
        ], (string) Str::uuid());
        $order = Order::findOrFail($orderId);

        $sales->payment($order, [
            'amount' => $order->total,
            'kind' => 'receipt',
            'method' => 'cash',
            'reference' => 'NOTA-'.$order->id,
            'notes' => 'Dana uji diterima.',
        ], (string) Str::uuid(), true);
        $sales->confirm($order->fresh(), (string) Str::uuid());
        $sales->issuePickupAuthorization($order->fresh(), (string) Str::uuid());

        // Petugas Gudang & Kepala Gudang do NOT see Cetak otorisasi pengambilan / PDF pengambilan buttons
        $this->actingAs($this->users['clerk'])->get(route('orders.show', $order))
            ->assertOk()
            ->assertDontSee('Cetak otorisasi pengambilan')
            ->assertDontSee('PDF pengambilan');

        $this->actingAs($this->users['warehouse'])->get(route('orders.show', $order))
            ->assertOk()
            ->assertDontSee('Cetak otorisasi pengambilan')
            ->assertDontSee('PDF pengambilan');

        // Admin Penjualan still sees Cetak otorisasi pengambilan / PDF pengambilan
        $this->actingAs($this->users['sales'])->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Cetak otorisasi pengambilan')
            ->assertSee('PDF pengambilan');

        // SampleDeliveryProof PNG renders cleanly with 3 signature blocks (Admin Penjualan + Petugas Gudang + Pelanggan)
        $png = SampleDeliveryProof::forOrderDispatch(
            $order->fresh('creator'),
            'Studio Ruang Uji',
            null,
            [['name' => $this->product->name, 'specs' => [], 'qty' => 5, 'unit' => 'pcs']],
            $this->users['clerk']->name
        );
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($png, 0, 8));

        // Clerk dispatches pickup order with sample proof -> completed order moves to Outbound Riwayat
        config(['app.demo_mode' => true]);
        $this->actingAs($this->users['clerk'])->post(route('warehouse.ship', $order), [
            'operation_token' => (string) Str::uuid(),
            'recipient' => 'Studio Ruang Uji',
            'use_sample_proof' => '1',
            'lines' => [['line_id' => $order->lines()->sole()->id, 'quantity' => 5]],
        ])->assertSessionHasNoErrors();

        $shipment = $order->fresh()->shipments()->sole();
        $this->actingAs($this->users['clerk'])->get(route('documents.show', ['delivery', $shipment->id]))
            ->assertOk()
            ->assertSee('Admin Penjualan')
            ->assertSee('Petugas Gudang')
            ->assertSee('Pelanggan atau perwakilan');

        $aktifResponse = $this->actingAs($this->users['clerk'])->get(route('warehouse.tasks', ['group' => 'out', 'tab' => 'pelanggan', 'sub' => 'aktif']));
        $aktifResponse->assertOk()->assertSee('0 pesanan')->assertSee('Tidak ada pesanan yang sesuai');
        $this->assertStringNotContainsString($order->number, explode('<footer', $aktifResponse->getContent())[0]);

        $this->actingAs($this->users['clerk'])->get(route('warehouse.tasks', ['group' => 'out', 'tab' => 'pelanggan', 'sub' => 'riwayat']))
            ->assertOk()
            ->assertSee($shipment->number)
            ->assertSee($order->number)
            ->assertSee('Studio Ruang Uji')
            ->assertSee('Lihat bukti');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InterdivisionNotification;
use App\Models\Item;
use App\Models\MaterialTransfer;
use App\Models\MaterialTransferLine;
use App\Models\MaterialTransferReceipt;
use App\Models\Order;
use App\Models\ProductionRequest;
use App\Models\PurchaseOrder;
use App\Models\Stage;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Ledger;
use App\Services\MaterialHandover;
use App\Services\Production;
use App\Services\Sales;
use App\Services\Warehouse;
use App\Support\Access;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MaterialHandoverComprehensiveTest extends TestCase
{
    use RefreshDatabase;

    private array $users = [];

    private Customer $customer;

    private Supplier $supplier;

    private Item $product;

    private Item $paper;

    private Item $glue;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['app.demo_mode' => true, 'app.expo_quick_login' => true]);

        foreach (Access::ROLES as $role => $label) {
            $this->users[$role] = User::create([
                'name' => $label,
                'email' => $role.'@handover.test',
                'role' => $role,
                'password' => 'PaperbagDemo!2026',
                'active' => true,
            ]);
        }

        $this->customer = Customer::create(['name' => 'Pelanggan Uji STB', 'address' => 'Jl. Uji No. 1']);
        $this->supplier = Supplier::create(['name' => 'Supplier Kertas Uji']);
        $this->product = Item::create(['code' => 'PRD-UJI-01', 'name' => 'Tas Kraft Uji', 'kind' => 'product', 'unit' => 'pcs', 'price' => 4000]);
        $this->paper = Item::create(['code' => 'BHN-KFT-01', 'name' => 'Kertas Kraft 150', 'kind' => 'material', 'unit' => 'lembar', 'minimum' => 10, 'target' => 500]);
        $this->glue = Item::create(['code' => 'BHN-LEM-01', 'name' => 'Lem Paperbag', 'kind' => 'material', 'unit' => 'kg', 'minimum' => 1, 'target' => 20]);

        foreach (['custom_price' => 4000, 'discount_percent' => 5, 'deposit_percent' => 50] as $k => $v) {
            Settings::put($k, $v);
        }
    }

    private function token(): string
    {
        return (string) Str::uuid();
    }

    private function seedMaterialStock(float $paperQty, float $glueQty): void
    {
        DB::transaction(function () use ($paperQty, $glueQty) {
            if ($paperQty > 0) {
                Ledger::move($this->users['clerk'], $this->paper, $paperQty, 'Saldo awal', 'INIT-KFT', $this->token());
            }
            if ($glueQty > 0) {
                Ledger::move($this->users['clerk'], $this->glue, $glueQty, 'Saldo awal', 'INIT-LEM', $this->token());
            }
        });
    }

    private function issueCustomWork(int $qty = 100, float $paperNeed = 105, float $glueNeed = 0.5): WorkOrder
    {
        $sales = new Sales($this->users['sales']);
        $orderId = $sales->create([
            'type' => 'custom',
            'customer_id' => $this->customer->id,
            'title' => 'Pesanan Custom Uji '.$qty,
            'delivery_method' => 'pickup',
            'due_date' => today()->addDays(10)->toDateString(),
            'quantity' => $qty,
            'unit_price' => 4000,
            'specification' => [
                'material' => 'Kraft',
                'grammage' => 150,
                'dimensions' => '20x10x30',
                'print' => 'Logo 1 warna',
                'handle' => 'Tali pilin',
                'finishing' => 'Tanpa laminasi',
            ],
        ], $this->token());
        $order = Order::findOrFail($orderId);
        Storage::put('agreement-test.png', 'Bukti persetujuan simulasi');
        $sales->agreement($order, [
            'channel' => 'WhatsApp',
            'contact' => 'Pelanggan Uji',
            'agreed_at' => now()->toDateTimeString(),
            'proof_path' => 'agreement-test.png',
        ], $this->token());
        $sales->payment($order, [
            'kind' => 'receipt',
            'amount' => $order->confirmation_amount,
            'method' => 'transfer',
            'reference' => 'TRX-'.Str::random(6),
            'notes' => 'DP diterima.',
        ], $this->token(), true);
        $sales->confirm($order->fresh(), $this->token());

        $need = $order->lines()->sole()->productionRequest;
        $workId = (new Production($this->users['production']))->issue($need, [
            'quantity' => $qty,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today()->toDateString(),
            'due_date' => today()->addDays(4)->toDateString(),
            'priority' => 'normal',
            'quality_standard' => 'Sesuai standar.',
            'materials' => [
                ['item_id' => $this->paper->id, 'quantity' => $paperNeed],
                ['item_id' => $this->glue->id, 'quantity' => $glueNeed],
            ],
            'stages' => Stage::QC_CHECKPOINTS,
        ], $this->token());

        return WorkOrder::with(['materials.item', 'stages'])->findOrFail($workId);
    }

    private function issueRestockWork(int $qty = 50, float $paperNeed = 50, float $glueNeed = 0.25): WorkOrder
    {
        $reqId = (new Warehouse($this->users['warehouse']))->restock($this->product, $qty, 'Restock uji', $this->token());
        $need = ProductionRequest::findOrFail($reqId);
        $workId = (new Production($this->users['production']))->issue($need, [
            'quantity' => $qty,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today()->toDateString(),
            'due_date' => today()->addDays(2)->toDateString(),
            'priority' => 'normal',
            'quality_standard' => 'Sesuai standar.',
            'materials' => [
                ['item_id' => $this->paper->id, 'quantity' => $paperNeed],
                ['item_id' => $this->glue->id, 'quantity' => $glueNeed],
            ],
            'stages' => Stage::QC_CHECKPOINTS,
        ], $this->token());

        return WorkOrder::with(['materials.item', 'stages'])->findOrFail($workId);
    }

    public function test_custom_and_restock_spk_with_sufficient_stock_complete_handover_notifications_and_block_early_start(): void
    {
        $this->seedMaterialStock(300, 10);

        $customWork = $this->issueCustomWork(100, 105, 0.5);
        $restockWork = $this->issueRestockWork(50, 50, 0.25);

        // SPK creation did NOT deduct physical stock and notified clerk + warehouse head once per SPK
        $this->assertEquals(300, $this->paper->fresh()->stock);
        $this->assertEquals(10, $this->glue->fresh()->stock);
        $this->assertSame(1, InterdivisionNotification::where('user_id', $this->users['clerk']->id)->where('event_key', 'spk_issued')->where('subject_id', $customWork->id)->count());
        $this->assertSame(1, InterdivisionNotification::where('user_id', $this->users['warehouse']->id)->where('event_key', 'spk_issued')->where('subject_id', $customWork->id)->count());

        // Warehouse tasks page displays exact redesigned Kebutuhan columns & readiness badge
        $this->actingAs($this->users['warehouse'])
            ->get(route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan']))
            ->assertOk()
            ->assertSee('Produk &amp; nomor SPK', false)
            ->assertSee('<th>Jenis bahan</th>', false)
            ->assertSee('<th>Tenggat</th>', false)
            ->assertSee('<th>Status</th>', false)
            ->assertSee('Siap dijadwalkan')
            ->assertSee('Buat jadwal kirim');

        // Operator CANNOT start production before materials are issued & received
        $firstStage = $customWork->stages->first();
        $this->actingAs($this->users['operator'])
            ->post(route('stages.action', [$firstStage, 'start']), ['operation_token' => $this->token()])
            ->assertSessionHasErrors('operation');

        // Clerk issues all Custom SPK materials in one click -> stock reduces once, SPK still waiting receipt
        $lines = $customWork->materials->map(fn ($m) => ['requirement_id' => $m->id, 'quantity' => (float) $m->initial_remaining])->values()->all();
        $this->actingAs($this->users['clerk'])
            ->post(route('warehouse.work.issue', $customWork), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'lines' => $lines,
                'notes' => 'Diserahkan lengkap untuk Custom SPK.',
            ])
            ->assertRedirect();

        $this->assertEquals(195, $this->paper->fresh()->stock);
        $this->assertEquals(9.5, $this->glue->fresh()->stock);
        $this->assertSame('materials', $customWork->fresh()->status);

        // Operator STILL cannot start before confirming receipt
        $this->actingAs($this->users['operator'])
            ->post(route('stages.action', [$firstStage, 'start']), ['operation_token' => $this->token()])
            ->assertSessionHasErrors('operation');

        // Operator sees "Konfirmasi terima bahan" and confirms full receipt without deducting stock again
        $transfer = MaterialTransfer::where('work_order_id', $customWork->id)->sole();
        $this->assertSame('Menunggu konfirmasi penerimaan', $transfer->label);

        $this->actingAs($this->users['operator'])
            ->get(route('production.show', $customWork))
            ->assertOk()
            ->assertSee('Konfirmasi penerimaan');

        $receiveToken = $this->token();
        $receivePayload = [
            'use_sample_proof' => '1', 'operation_token' => $receiveToken,
            'lines' => $transfer->lines->map(fn ($l) => ['line_id' => $l->id, 'quantity' => (float) $l->remaining])->values()->all(),
            'notes' => 'Diterima lengkap di meja produksi.',
        ];
        $this->actingAs($this->users['operator'])
            ->post(route('transfers.receive-all', $transfer), $receivePayload)
            ->assertRedirect(route('transfers.show', $transfer));

        // Duplicate receipt with same token is idempotent and does not double-count receipts
        $this->actingAs($this->users['operator'])
            ->post(route('transfers.receive-all', $transfer), $receivePayload)
            ->assertRedirect(route('transfers.show', $transfer));
        $this->assertSame(2, MaterialTransferReceipt::count());

        // Second receipt attempt with NEW token after full receipt is rejected (prevent over-receipt)
        $this->actingAs($this->users['operator'])
            ->post(route('transfers.receive-all', $transfer), array_replace($receivePayload, ['use_sample_proof' => '1', 'operation_token' => $this->token()]))
            ->assertSessionHasErrors('operation');

        $this->assertSame('Bahan lengkap', $transfer->fresh('lines.receipts')->label);
        $this->assertSame('ready', $customWork->fresh()->status);
        $this->assertEquals(195, $this->paper->fresh()->stock);
        $this->assertEquals(9.5, $this->glue->fresh()->stock);

        // Production Head received materials_ready notification once
        $this->assertSame(1, InterdivisionNotification::where('user_id', $this->users['production']->id)
            ->where('event_key', 'materials_ready')->where('subject_id', $customWork->id)->count());

        // Operator can now start production!
        $this->actingAs($this->users['operator'])
            ->post(route('stages.action', [$firstStage, 'start']), ['operation_token' => $this->token()])
            ->assertRedirect();
        $this->assertSame('running', $customWork->fresh()->status);

        // Restock SPK also succeeds through the same one-click handover flow
        $restockLines = $restockWork->materials->map(fn ($m) => ['requirement_id' => $m->id, 'quantity' => (float) $m->initial_remaining])->values()->all();
        $this->actingAs($this->users['clerk'])
            ->post(route('warehouse.work.issue', $restockWork), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'lines' => $restockLines,
            ])
            ->assertRedirect();
        $restockTransfer = MaterialTransfer::where('work_order_id', $restockWork->id)->sole();
        $this->actingAs($this->users['operator'])
            ->post(route('transfers.receive-all', $restockTransfer), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'lines' => $restockTransfer->lines->map(fn ($l) => ['line_id' => $l->id, 'quantity' => (float) $l->remaining])->values()->all(),
                'notes' => 'Restock diterima lengkap.',
            ])
            ->assertRedirect(route('transfers.show', $restockTransfer));
        $this->assertSame('ready', $restockWork->fresh()->status);
        $this->assertEquals(145, $this->paper->fresh()->stock);
    }

    public function test_shortage_partial_issue_procurement_remainder_issue_and_discrepancy_flow(): void
    {
        // Only 40 paper & 0.5 glue in stock, SPK needs 100 paper & 0.5 glue
        $this->seedMaterialStock(40, 0.5);
        $work = $this->issueCustomWork(100, 100, 0.5);

        // Shortage notification sent to warehouse head
        $this->assertTrue(InterdivisionNotification::where('user_id', $this->users['warehouse']->id)
            ->where('event_key', 'material_shortage')->where('subject_id', $work->id)->exists());

        // Tasks page shows "Bahan kurang"
        $this->actingAs($this->users['clerk'])
            ->get(route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan']))
            ->assertOk()
            ->assertSee('Bahan kurang')
            ->assertSee('Kurang 60 lembar');

        $paperReq = $work->materials->firstWhere('item_id', $this->paper->id);
        $glueReq = $work->materials->firstWhere('item_id', $this->glue->id);

        // Over-issuing beyond available stock is rejected
        $this->actingAs($this->users['clerk'])
            ->post(route('warehouse.work.issue', $work), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'lines' => [
                    ['requirement_id' => $paperReq->id, 'quantity' => 50],
                    ['requirement_id' => $glueReq->id, 'quantity' => 0.5],
                ],
            ])
            ->assertSessionHasErrors('operation');
        $this->assertEquals(40, $this->paper->fresh()->stock);

        // Partial issue of available 40 paper + 0.5 glue succeeds -> status becomes "Diserahkan sebagian"
        $this->actingAs($this->users['clerk'])
            ->post(route('warehouse.work.issue', $work), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'lines' => [
                    ['requirement_id' => $paperReq->id, 'quantity' => 40],
                    ['requirement_id' => $glueReq->id, 'quantity' => 0.5],
                ],
                'notes' => 'Serah sebagian sambil tunggu PO.',
            ])
            ->assertRedirect();

        $this->assertEquals(0, $this->paper->fresh()->stock);
        $this->assertSame(60.0, $paperReq->fresh()->initial_remaining);

        // Warehouse tasks page now shows "Diserahkan sebagian" & remaining 60 lembar
        $this->actingAs($this->users['clerk'])
            ->get(route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan']))
            ->assertOk()
            ->assertSee('Diserahkan sebagian');

        // Operator receives partial STB -> partial receive & transit discrepancy test
        $transfer1 = MaterialTransfer::where('work_order_id', $work->id)->sole();
        $paperLine1 = $transfer1->lines->firstWhere('material_requirement_id', $paperReq->id);
        $glueLine1 = $transfer1->lines->firstWhere('material_requirement_id', $glueReq->id);

        // Receive 38 of 40 paper (2 discrepancy) and 0.5 of 0.5 glue
        $this->actingAs($this->users['operator'])
            ->post(route('transfers.receive-all', $transfer1), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'lines' => [
                    ['line_id' => $paperLine1->id, 'quantity' => 38],
                    ['line_id' => $glueLine1->id, 'quantity' => 0.5],
                ],
                'notes' => '2 lembar kertas rusak di perjalanan.',
            ])
            ->assertRedirect(route('transfers.show', $transfer1));

        $this->assertSame('Diterima sebagian', $transfer1->fresh('lines.receipts')->label);
        // Resolve 2 lembar discrepancy as waste
        $this->actingAs($this->users['production'])
            ->post(route('transfers.discrepancy', $paperLine1), [
                'operation_token' => $this->token(),
                'quantity' => 2,
                'disposition' => 'waste',
                'reason' => 'Terlipat basah saat transit ke meja produksi.',
            ])
            ->assertRedirect(route('transfers.show', $transfer1));
        $this->assertSame('Selesai dengan selisih transit', $transfer1->fresh('lines.receipts')->label);
        $this->assertEquals(0, $this->paper->fresh()->stock);

        // Warehouse Head creates PO for remaining 60 lembar -> requirement still stays open ("Menunggu bahan" / "Bahan kurang")
        $whSvc = new Warehouse($this->users['warehouse']);
        $poId = $whSvc->purchase([
            'supplier_id' => $this->supplier->id,
            'work_order_id' => $work->id,
            'expected_date' => today()->addDays(2)->toDateString(),
            'reason' => 'Tutup kekurangan 60 lembar kertas SPK.',
            'channel' => 'WhatsApp',
            'lines' => [['item_id' => $this->paper->id, 'quantity' => 60, 'unit_price' => 1000]],
        ], $this->token());
        $po = PurchaseOrder::findOrFail($poId);
        (new Warehouse($this->users['assistant']))->reviewPurchase($po, true, 'Disetujui.', $this->token());
        (new Warehouse($this->users['assistant']))->contactSupplier($po->fresh(), ['channel' => 'WhatsApp'], true, $this->token());

        // PO ordered does NOT fulfill SPK material requirement yet
        $this->assertSame(60.0, $paperReq->fresh()->initial_remaining);
        $this->assertSame('materials', $work->fresh()->status);

        // Clerk receives 60 lembar from supplier -> then clerk continues handing over remaining 60 to the SAME SPK
        $poLine = $po->lines()->sole();
        (new Warehouse($this->users['clerk']))->receivePurchase($poLine, ['accepted' => 60, 'rejected' => 0, 'notes' => 'Diterima baik.'], $this->token());
        $this->assertEquals(60, $this->paper->fresh()->stock);

        $this->actingAs($this->users['clerk'])
            ->post(route('warehouse.work.issue', $work), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'lines' => [['requirement_id' => $paperReq->id, 'quantity' => 60]],
                'notes' => 'Penyerahan sisa kebutuhan setelah PO tiba.',
            ])
            ->assertRedirect();
        $this->assertEquals(0, $this->paper->fresh()->stock);
        $this->assertSame(0.0, $paperReq->fresh()->initial_remaining);

        // Operator confirms remaining 60 lembar -> SPK becomes ready
        $transfer2 = MaterialTransfer::where('work_order_id', $work->id)->where('id', '!=', $transfer1->id)->sole();
        $this->actingAs($this->users['operator'])
            ->post(route('transfers.receive-all', $transfer2), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'lines' => [['line_id' => $transfer2->lines()->sole()->id, 'quantity' => 60]],
                'notes' => 'Sisa 60 lembar diterima lengkap.',
            ])
            ->assertRedirect(route('transfers.show', $transfer2));

        $this->assertSame('Bahan lengkap', $transfer2->fresh('lines.receipts')->label);
        // Because 2 sheets were resolved as transit waste/loss, SPK stays at 'materials' until 2 transit replacement sheets are issued & received
        $this->assertSame('materials', $work->fresh()->status);

        // Request 2 transit replacement sheets, seed 2 sheets from stock, issue & receive -> SPK becomes 'ready'
        $this->seedMaterialStock(2, 0);
        $firstStage = $work->stages->first();
        $this->actingAs($this->users['production'])
            ->post(route('production.material.request', $work), [
                'operation_token' => $this->token(),
                'item_id' => $this->paper->id,
                'quantity' => 2,
                'stage_id' => $firstStage->id,
                'reason' => 'transit',
                'notes' => 'Pengganti 2 lembar rusak transit.',
            ])
            ->assertRedirect();

        $addition = \App\Models\MaterialAddition::where('material_requirement_id', $paperReq->id)->sole();
        $this->actingAs($this->users['clerk'])
            ->post(route('warehouse.material.addition', $addition), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'quantity' => 2,
                'notes' => 'Pengganti transit diserahkan.',
            ])
            ->assertRedirect();

        $transfer3 = MaterialTransfer::where('work_order_id', $work->id)->latest('id')->first();
        $this->actingAs($this->users['operator'])
            ->post(route('transfers.receive-all', $transfer3), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'lines' => [['line_id' => $transfer3->lines()->sole()->id, 'quantity' => 2]],
                'notes' => '2 lembar pengganti transit diterima lengkap.',
            ])
            ->assertRedirect(route('transfers.show', $transfer3));

        $this->assertSame('ready', $work->fresh()->status);
    }

    public function test_unavail_stock_multiple_spks_and_backend_rbac_guards(): void
    {
        // Case: Zero stock -> "Bahan kurang" and no issue button enabled
        $work1 = $this->issueRestockWork(40, 40, 0.2);
        $this->actingAs($this->users['clerk'])
            ->get(route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan']))
            ->assertOk()
            ->assertSee('Bahan kurang')
            ->assertDontSee('dialog-issue-work-'.$work1->id, false);

        // Seed 60 paper & 1 glue, create second SPK needing 40 paper & 0.2 glue (total demand 80 > 60 stock)
        $this->seedMaterialStock(60, 1);
        $work2 = $this->issueRestockWork(40, 40, 0.2);

        // Backend RBAC: Kepala Gudang CANNOT issue/dispatch materials
        $req1 = $work1->materials->firstWhere('item_id', $this->paper->id);
        $this->actingAs($this->users['warehouse'])
            ->post(route('warehouse.work.issue', $work1), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'lines' => [['requirement_id' => $req1->id, 'quantity' => 40]],
            ])
            ->assertForbidden();

        // Backend RBAC: Operator CANNOT issue materials or adjust warehouse stock
        $this->actingAs($this->users['operator'])
            ->post(route('warehouse.work.issue', $work1), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'lines' => [['requirement_id' => $req1->id, 'quantity' => 40]],
            ])
            ->assertForbidden();
        $this->actingAs($this->users['operator'])
            ->post(route('inventory.action', [$this->paper, 'adjust']), [
                'operation_token' => $this->token(),
                'baseline' => 60,
                'counted' => 100,
                'reason' => 'Percobaan ilegal operator.',
            ])
            ->assertForbidden();

        // Clerk issues 40 paper to SPK 1 -> stock drops to 20 -> SPK 2 cannot pull 40 (> remaining 20)
        $this->actingAs($this->users['clerk'])
            ->post(route('warehouse.work.issue', $work1), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'lines' => $work1->materials->map(fn ($m) => ['requirement_id' => $m->id, 'quantity' => (float) $m->initial_remaining])->values()->all(),
            ])
            ->assertRedirect();
        $this->assertEquals(20, $this->paper->fresh()->stock);

        $req2 = $work2->materials->firstWhere('item_id', $this->paper->id);
        $this->actingAs($this->users['clerk'])
            ->post(route('warehouse.work.issue', $work2), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'lines' => [['requirement_id' => $req2->id, 'quantity' => 40]],
            ])
            ->assertSessionHasErrors('operation');
        $this->assertEquals(20, $this->paper->fresh()->stock);
    }
}

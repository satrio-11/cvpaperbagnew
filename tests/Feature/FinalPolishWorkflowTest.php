<?php

namespace Tests\Feature;

use App\Models\Agreement;
use App\Models\Bom;
use App\Models\Customer;
use App\Models\InterdivisionNotification;
use App\Models\Item;
use App\Models\Order;
use App\Models\ProductionRequest;
use App\Models\PurchaseOrder;
use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use App\Models\Stage;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Ledger;
use App\Services\MaterialHandover;
use App\Services\MaterialReturnService;
use App\Services\Production;
use App\Services\Sales;
use App\Services\Scheduling;
use App\Services\Warehouse;
use App\Support\Access;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FinalPolishWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private array $users = [];

    private Customer $customer;

    private Supplier $supplier;

    private Item $sheet;

    private Item $product;

    private ScheduleResource $resourceA;

    private ScheduleResource $resourceB;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        foreach (Access::ROLES as $role => $label) {
            $this->users[$role] = User::create([
                'name' => $label,
                'email' => $role.'@paperbag.test',
                'role' => $role,
                'password' => 'PaperbagDemo!2026',
            ]);
        }

        $this->resourceA = ScheduleResource::create(['name' => 'Antrean Lini Utama', 'notes' => 'Lini produksi utama']);
        $this->resourceB = ScheduleResource::create(['name' => 'Antrean Lini Dua', 'notes' => 'Lini produksi kedua']);

        $this->customer = Customer::create(['name' => 'PT Maju Kemas', 'address' => 'Jl. Merdeka No. 10']);
        $this->supplier = Supplier::create(['name' => 'PT Kertas Sejahtera', 'phone' => '08123456789']);
        $this->sheet = Item::create(['code' => 'BHN-POL', 'name' => 'Kraft Polos', 'kind' => 'material', 'unit' => 'lembar']);
        $this->product = Item::create([
            'code' => 'PRD-POL',
            'name' => 'Paperbag Polos Ready',
            'kind' => 'product',
            'price' => 3000,
            'active' => true,
        ]);

        Bom::create(['item_id' => $this->product->id, 'material_id' => $this->sheet->id, 'per_unit' => 1.0, 'cadangan_persen' => 10]);

        DB::transaction(function () {
            Ledger::move($this->users['warehouse'], $this->sheet, 1000, 'Saldo awal bahan uji', 'OPEN', 'open-sheet-pol');
            Ledger::move($this->users['warehouse'], $this->product, 100, 'Saldo awal produk uji', 'OPEN', 'open-prod-pol');
        });

        Settings::put('custom_price', 4000);
        Settings::put('discount_percent', 5);
        Settings::put('deposit_percent', 50);
    }

    private function token(): string
    {
        return (string) Str::uuid();
    }

    private function customSpec(): array
    {
        return [
            'material' => 'Kraft Coklat 150gr',
            'dimensions' => '25 x 10 x 30 cm',
            'print' => '1 warna hitam',
            'handle' => 'Tali kraft twisted',
            'finishing' => 'Lipat atas',
            'grammage' => 150,
        ];
    }

    public function test_sales_revision_flows_and_refund_cap_regression(): void
    {
        $sales = new Sales($this->users['sales']);
        $scheduling = new Scheduling($this->users['production']);
        $production = new Production($this->users['production']);

        // 1. Draft Custom Revision: version increments, old proof retained, unlinked slot cancelled, draft design cleared, confirm blocked until new agreement
        $customId = $sales->create([
            'type' => 'custom',
            'customer_id' => $this->customer->id,
            'title' => 'Paperbag Toko Kopi',
            'due_date' => today()->addDays(10)->toDateString(),
            'quantity' => 50,
            'unit_price' => 4000,
            'specification' => $this->customSpec(),
            'delivery_method' => 'pickup',
        ], $this->token());
        $custom = Order::findOrFail($customId);

        $this->actingAs($this->users['sales'])
            ->post(route('orders.design', $custom), [
                'design' => UploadedFile::fake()->image('draf-v1.png', 200, 200),
                'version' => 1,
            ])->assertRedirect();

        $slotV1Id = (new Scheduling($this->users['production']))->propose([
            'schedule_resource_id' => $this->resourceA->id,
            'order_id' => $custom->id,
            'start_date' => today()->addDay()->toDateString(),
            'end_date' => today()->addDays(4)->toDateString(),
            'material_due_date' => today()->toDateString(),
            'reason' => 'Slot versi 1 pesanan custom',
        ], $this->token());
        $slotV1 = ScheduleSlot::findOrFail($slotV1Id);
        $this->assertSame('confirmed', $slotV1->status);

        $sales->agreement($custom->fresh(), [
            'channel' => 'WhatsApp',
            'contact' => '08123456',
            'agreed_at' => now()->subMinute()->toDateTimeString(),
            'proof_path' => UploadedFile::fake()->image('sepakat-v1.png', 150, 150)->store('agreements'),
        ], $this->token());
        $v1AgreementId = $custom->fresh()->current_agreement->id;

        // Revise draft Custom -> v2
        $newSpec = $this->customSpec();
        $newSpec['print'] = '2 warna emas & hitam';
        $this->actingAs($this->users['sales'])
            ->post(route('orders.action', ['order' => $custom, 'action' => 'revise']), [
                'operation_token' => $this->token(),
                'reason' => 'Pelanggan menambah warna cetak sebelum pengesahan',
                'specification' => $newSpec,
                'quantity' => 60,
                'unit_price' => 4000,
                'due_date' => today()->addDays(12)->toDateString(),
            ])->assertRedirect();

        $custom->refresh();
        $this->assertSame(2, (int) $custom->version);
        $this->assertNull($custom->draft_design_path);
        $this->assertNull($custom->current_agreement);
        $this->assertSame('cancelled', $slotV1->fresh()->status);
        $this->assertTrue(Agreement::whereKey($v1AgreementId)->exists());

        // Pay DP 50% (120,000), confirm must fail before v2 agreement & slot
        $sales->payment($custom, [
            'amount' => 120000,
            'kind' => 'receipt',
            'method' => 'transfer',
            'reference' => 'DP-CUSTOM-V2',
        ], $this->token(), true);

        try {
            $sales->confirm($custom->fresh(), $this->token());
            $this->fail('Pengesahan v2 tanpa kesepakatan baru seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        // Complete v2 slot & agreement -> confirm order -> issue SPK -> Live Custom revision holds work & blocks acceptance until old SPK closed
        $slotV2Id = (new Scheduling($this->users['production']))->propose([
            'schedule_resource_id' => $this->resourceA->id,
            'order_id' => $custom->id,
            'start_date' => today()->addDay()->toDateString(),
            'end_date' => today()->addDays(5)->toDateString(),
            'material_due_date' => today()->toDateString(),
            'reason' => 'Slot versi 2 pesanan custom',
        ], $this->token());
        $this->assertSame('confirmed', ScheduleSlot::findOrFail($slotV2Id)->status);
        $sales->agreement($custom->fresh(), [
            'channel' => 'WhatsApp',
            'contact' => '08123456',
            'agreed_at' => now()->subMinute()->toDateTimeString(),
            'proof_path' => UploadedFile::fake()->image('sepakat-v2.png', 150, 150)->store('agreements'),
        ], $this->token());
        $sales->confirm($custom->fresh(), $this->token());

        $need = ProductionRequest::where('type', 'custom')->whereHas('orderLine', fn ($q) => $q->where('order_id', $custom->id))->firstOrFail();
        $workId = $production->issue($need, [
            'quantity' => 60,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today()->addDay()->toDateString(),
            'due_date' => today()->addDays(5)->toDateString(),
            'priority' => 'normal',
            'quality_standard' => 'Sesuai kesepakatan v2.',
            'materials' => [['item_id' => $this->sheet->id, 'quantity' => 66]],
        ], $this->token());
        $work = WorkOrder::findOrFail($workId);

        $this->actingAs($this->users['sales'])
            ->post(route('orders.action', ['order' => $custom, 'action' => 'request-revision']), [
                'operation_token' => $this->token(),
                'reason' => 'Pelanggan meminta perubahan ukuran setelah SPK terbit',
                'specification' => $newSpec,
                'quantity' => 60,
                'unit_price' => 4000,
                'due_date' => today()->addDays(15)->toDateString(),
            ])->assertRedirect();

        $custom->refresh();
        $this->assertSame('revision', $custom->status);
        $this->assertSame(120000, (int) $custom->paid);
        $this->assertTrue($work->fresh()->isHeld());

        // Warehouse material dispatch blocked while order status === 'revision'
        $mat = $work->materials()->sole();
        try {
            (new MaterialHandover($this->users['clerk']))->prepare($mat, 66, 'Coba kirim saat revisi', $this->token());
            $this->fail('Pengeluaran bahan baru seharusnya ditahan selama revisi Custom belum diputuskan.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        // Kepala Produksi cannot approve revision while open SPK exists
        $revision = $custom->revisions()->latest('id')->firstOrFail();
        try {
            $production->decideRevision($revision, true, 'Mencoba menerima saat SPK belum tutup', $this->token());
            $this->fail('Penerimaan revisi seharusnya ditolak sebelum SPK lama ditutup.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        // 2. Ready Stock: paid and confirmed order keeps its terms and pickup authorization + Refund capped by net paid
        $readyId = $sales->create([
            'type' => 'ready',
            'customer_id' => $this->customer->id,
            'title' => 'Order Ready Ambil Sendiri',
            'due_date' => today()->addDays(4)->toDateString(),
            'delivery_method' => 'pickup',
            'lines' => [['item_id' => $this->product->id, 'quantity' => 10]],
        ], $this->token());
        $ready = Order::findOrFail($readyId);
        $sales->payment($ready, [
            'amount' => 30000,
            'kind' => 'receipt',
            'method' => 'cash',
            'reference' => 'LUNAS-READY-01',
        ], $this->token(), true);
        $sales->confirm($ready->fresh(), $this->token());
        $sales->issuePickupAuthorization($ready->fresh(), $this->token());
        $this->assertNotNull($ready->fresh()->pickupAuthorization());

        $this->actingAs($this->users['sales'])
            ->post(route('orders.action', ['order' => $ready, 'action' => 'revise-shipping']), [
                'operation_token' => $this->token(),
                'delivery_method' => 'delivery',
                'address' => 'Jl. Pengantaran Baru No. 88',
                'ongkos_kirim' => 50000,
                'disetujui_pelanggan' => '1',
                'reason' => 'Pelanggan berubah pikiran minta diantar armada perusahaan',
            ])->assertSessionHasErrors('operation');

        $ready->refresh();
        $this->assertSame('pickup', $ready->delivery_method);
        $this->assertSame(30000, (int) $ready->total);
        $this->assertSame(0, (int) $ready->outstanding);
        $this->assertNotNull($ready->pickupAuthorization());

        // Refund capped by net paid on draft order + cancel
        $draftReadyId = $sales->create([
            'type' => 'ready',
            'customer_id' => $this->customer->id,
            'title' => 'Order Batal & Refund',
            'due_date' => today()->addDays(5)->toDateString(),
            'delivery_method' => 'pickup',
            'lines' => [['item_id' => $this->product->id, 'quantity' => 40]],
        ], $this->token());
        $draftReady = Order::findOrFail($draftReadyId);
        $sales->payment($draftReady, [
            'amount' => 100000,
            'kind' => 'receipt',
            'method' => 'transfer',
            'reference' => 'DP-BATAL-01',
        ], $this->token(), true);

        try {
            $sales->payment($draftReady->fresh(), [
                'amount' => 120000,
                'kind' => 'refund',
                'method' => 'transfer',
                'reference' => 'REFUND-LEBIH-01',
                'notes' => 'Uji batas saldo bersih',
            ], $this->token(), true);
            $this->fail('Refund melebihi saldo bersih harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        $sales->payment($draftReady->fresh(), [
            'amount' => 100000,
            'kind' => 'refund',
            'method' => 'transfer',
            'reference' => 'REFUND-PAS-01',
            'notes' => 'Pengembalian penuh karena batal',
        ], $this->token(), true);
        $sales->cancel($draftReady->fresh(), 'Pelanggan membatalkan sebelum produksi', $this->token());
        $this->assertSame('cancelled', $draftReady->fresh()->status);
        $this->assertSame(0, (int) $draftReady->fresh()->paid);
    }

    public function test_order_timeline_and_interdivision_notifications_and_role_isolation(): void
    {
        $sales = new Sales($this->users['sales']);
        $scheduling = new Scheduling($this->users['production']);
        $production = new Production($this->users['production']);
        $operator = new Production($this->users['operator']);
        $qc = new Production($this->users['qc']);
        $warehouse = new Warehouse($this->users['clerk']);
        $handover = new MaterialHandover($this->users['clerk']);

        // 1. Custom order confirmation triggers custom_confirmed notification to production
        $orderId = $sales->create([
            'type' => 'custom',
            'customer_id' => $this->customer->id,
            'title' => 'Paperbag Timeline & Notif',
            'due_date' => today()->addDays(7)->toDateString(),
            'quantity' => 40,
            'unit_price' => 4000,
            'specification' => $this->customSpec(),
            'delivery_method' => 'delivery',
            'address' => 'Jl. Pelanggan No. 5',
            'ongkos_kirim' => 20000,
        ], $this->token());
        $order = Order::findOrFail($orderId);

        $slotId = (new Scheduling($this->users['production']))->propose([
            'schedule_resource_id' => $this->resourceA->id,
            'order_id' => $order->id,
            'start_date' => today()->toDateString(),
            'end_date' => today()->addDays(4)->toDateString(),
            'material_due_date' => today()->toDateString(),
            'reason' => 'Slot timeline end-to-end',
        ], $this->token());
        $this->assertSame('confirmed', ScheduleSlot::findOrFail($slotId)->status);
        $sales->agreement($order->fresh(), [
            'channel' => 'WhatsApp',
            'contact' => '08111',
            'agreed_at' => now()->subMinute()->toDateTimeString(),
            'proof_path' => UploadedFile::fake()->image('agree.png', 120, 120)->store('agreements'),
        ], $this->token());
        $sales->payment($order->fresh(), [
            'amount' => 180000,
            'kind' => 'receipt',
            'method' => 'transfer',
            'reference' => 'FULL-TIMELINE-01',
        ], $this->token(), true);
        $sales->confirm($order->fresh(), $this->token());

        $this->assertTrue(InterdivisionNotification::where('user_id', $this->users['production']->id)
            ->where('event_key', 'custom_confirmed')->where('subject_id', $order->id)->exists());

        // 2. SPK issue & addition trigger notifications to warehouse & clerk
        $need = ProductionRequest::whereHas('orderLine', fn ($q) => $q->where('order_id', $order->id))->firstOrFail();
        $workId = $production->issue($need, [
            'quantity' => 40,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today()->toDateString(),
            'due_date' => today()->addDays(4)->toDateString(),
            'priority' => 'normal',
            'quality_standard' => 'Sesuai standar QC 3 titik.',
            'materials' => [['item_id' => $this->sheet->id, 'quantity' => 40]],
        ], $this->token());
        $work = WorkOrder::findOrFail($workId);
        $mat = $work->materials()->sole();

        $this->assertTrue(InterdivisionNotification::where('user_id', $this->users['warehouse']->id)
            ->where('event_key', 'spk_issued')->where('subject_id', $work->id)->exists());
        $this->assertTrue(InterdivisionNotification::where('user_id', $this->users['clerk']->id)
            ->where('event_key', 'spk_issued')->where('subject_id', $work->id)->exists());

        // 3. Warehouse STB dispatch triggers notification to operator & production
        $transferId = $handover->prepare($mat, 40, 'Kirim STB 40', $this->token());
        $handover->dispatch(\App\Models\MaterialTransfer::findOrFail($transferId), $this->token());
        $this->assertTrue(InterdivisionNotification::where('user_id', $this->users['operator']->id)
            ->where('event_key', 'stb_dispatched')->exists());

        // Receive STB full
        $line = \App\Models\MaterialTransferLine::where('material_transfer_id', $transferId)->sole();
        (new MaterialHandover($this->users['operator']))->receive($line, 40, 'Lengkap 40 lembar', $this->token());

        // 4. Operator progresses non-QC stages & submits first QC stage -> notifies qc; QC proposes scrap -> notifies production
        $pelipat = $work->stages()->where('name', Stage::QC_CHECKPOINTS[0])->sole();
        $penali = $work->stages()->where('name', Stage::QC_CHECKPOINTS[1])->sole();
        $packing = $work->stages()->where('name', Stage::QC_CHECKPOINTS[2])->sole();
        foreach ($work->stages()->orderBy('position')->get() as $st) {
            if (! $st->requires_qc) {
                $operator->start($st, $this->token());
                $operator->submit($st->fresh(), 40, null, 'Selesai '.$st->name, $this->token());
            }
        }
        $operator->start($pelipat, $this->token());
        $operator->submit($pelipat->fresh(), 40, null, 'Setoran pelipat 40 pcs', $this->token());
        $this->assertTrue(InterdivisionNotification::where('user_id', $this->users['qc']->id)
            ->where('event_key', 'qc_submitted')->exists());

        $sub1 = $pelipat->submissions()->latest('id')->firstOrFail();
        $qc->inspect($sub1, ['passed' => 38, 'failed' => 2, 'defect' => 'Lipatan miring', 'cause' => 'proses'], $this->token());
        $qc->proposeScrap($sub1->fresh(), 2, 'Kertas sobek tidak layak rework', $this->token());
        $this->assertTrue(InterdivisionNotification::where('user_id', $this->users['production']->id)
            ->where('event_key', 'scrap_proposed')->exists());

        // Production rejects scrap back to rework, finishes rework & remaining QC stages -> creates STH & SRB -> notifies warehouse & clerk
        $production->decideScrap($sub1->fresh(), false, 'Coba perbaiki lipatan', $this->token());
        $operator->submit($pelipat->fresh(), 2, $sub1->id, 'Rework pelipat 2 pcs', $this->token());
        $qc->inspect($pelipat->submissions()->latest('id')->firstOrFail(), ['passed' => 2, 'failed' => 0], $this->token());
        $operator->start($penali, $this->token());
        $operator->submit($penali->fresh(), 40, null, 'Setor penali', $this->token());
        $qc->inspect($penali->submissions()->latest('id')->firstOrFail(), ['passed' => 40, 'failed' => 0], $this->token());
        $operator->start($packing, $this->token());
        $operator->submit($packing->fresh(), 40, null, 'Setor sebelum packing', $this->token());
        $qc->inspect($packing->submissions()->latest('id')->firstOrFail(), ['passed' => 40, 'failed' => 0], $this->token());

        $handoverId = $operator->handoverOutput($work->fresh(), 40, 'STH lengkap 40 pcs', $this->token());
        $this->assertTrue(InterdivisionNotification::where('user_id', $this->users['warehouse']->id)
            ->where('event_key', 'sth_issued')->exists());
        $warehouse->receiveOutput($work->fresh(), 40, 'Terima STH 40 pcs', $this->token());

        // Request SRB return -> notifies warehouse
        $operator->reconcile($mat->fresh(), 38, 0, $this->token());
        (new MaterialReturnService($this->users['operator']))->requestReturn($work->fresh(), [['material_requirement_id' => $mat->id, 'quantity' => 2]], 'Sisa kraft 2 lembar', $this->token());
        $this->assertTrue(InterdivisionNotification::where('user_id', $this->users['warehouse']->id)
            ->where('event_key', 'srb_requested')->exists());

        // Petugas Gudang (clerk) ships order -> notifies sales; Kepala Gudang is blocked
        $orderLine = $order->fresh()->lines->sole();
        (new Warehouse($this->users['clerk']))->ship($order->fresh(), [
            'recipient' => 'Budi Santoso',
            'reference' => 'SJ-TIMELINE-01',
            'lines' => [['line_id' => $orderLine->id, 'quantity' => 40]],
        ], $this->token());
        $this->assertTrue(InterdivisionNotification::where('user_id', $this->users['sales']->id)
            ->where('event_key', 'shipment_dispatched')->exists());

        // Verify notification open marks read & redirects, other user gets 403
        $salesNotif = InterdivisionNotification::where('user_id', $this->users['sales']->id)->whereNull('read_at')->firstOrFail();
        $this->actingAs($this->users['production'])
            ->get(route('notifications.open', $salesNotif))
            ->assertForbidden();
        $this->actingAs($this->users['sales'])
            ->get(route('notifications.open', $salesNotif))
            ->assertRedirect();
        $this->assertNotNull($salesNotif->fresh()->read_at);

        // Mark all read for warehouse
        $this->actingAs($this->users['warehouse'])
            ->post(route('notifications.read-all'))
            ->assertRedirect();
        $this->assertSame(0, InterdivisionNotification::where('user_id', $this->users['warehouse']->id)->whereNull('read_at')->count());

        // Verify Order Timeline appears on orders.show for sales (5 langkah) & production (5 langkah produksi, tanpa pembayaran)
        $this->actingAs($this->users['sales'])
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Pelacakan pesanan')
            ->assertSee('40/40 pcs siap di Gudang')
            ->assertDontSee('STB');

        $this->actingAs($this->users['production'])
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Pelacakan pesanan')
            ->assertSee('40/40 pcs lolos final')
            ->assertSee('40/40 pcs diterima Gudang')
            ->assertDontSee('Rp180.000');
    }

    public function test_deadline_alerts_and_production_efficiency_report(): void
    {
        $sales = new Sales($this->users['sales']);
        $production = new Production($this->users['production']);
        $operator = new Production($this->users['operator']);
        $qc = new Production($this->users['qc']);
        $handover = new MaterialHandover($this->users['clerk']);
        $warehouse = new Warehouse($this->users['clerk']);

        // 1. Overdue Order + Sent PO + SPK material shortfall & deadlines
        $overdueOrderId = $sales->create([
            'type' => 'ready',
            'customer_id' => $this->customer->id,
            'title' => 'Pesanan Telat Uji',
            'due_date' => today()->subDays(2)->toDateString(),
            'delivery_method' => 'pickup',
            'lines' => [['item_id' => $this->product->id, 'quantity' => 5]],
        ], $this->token());
        $overdueOrder = Order::findOrFail($overdueOrderId);

        $po = PurchaseOrder::create([
            'number' => 'PO-LATE-01',
            'supplier_id' => $this->supplier->id,
            'status' => 'ordered',
            'expected_date' => today()->subDay(),
            'total' => 50000,
            'reason' => 'Stok kurang mendesak',
            'created_by' => $this->users['warehouse']->id,
            'sent_at' => now()->subDays(3),
        ]);
        $po->lines()->create(['item_id' => $this->sheet->id, 'quantity' => 50, 'unit_price' => 1000, 'accepted' => 0]);

        // Restock SPK with BOM (50 pcs -> BOM std 55 lembar, initial 55) for FPY + Rework + BOM + Schedule Efficiency test
        $req = ProductionRequest::create([
            'number' => 'RST-EFF-01',
            'type' => 'restock',
            'item_id' => $this->product->id,
            'quantity' => 50,
            'due_date' => today()->addDay()->toDateString(),
        ]);
        $workId = $production->issue($req, [
            'quantity' => 50,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today()->toDateString(),
            'due_date' => today()->addDays(2)->toDateString(),
            'schedule_resource_id' => $this->resourceA->id,
            'material_due_date' => today()->toDateString(),
            'priority' => 'high',
            'quality_standard' => 'Sesuai BOM dan 3 titik QC.',
            'bom_item_id' => $this->product->id,
            'materials' => [['item_id' => $this->sheet->id, 'quantity' => 55, 'cadangan_persen' => 10]],
        ], $this->token());
        $work = WorkOrder::findOrFail($workId);

        // Before materials arrive, SPK due in 2 days + material_due_date today appear in list & detail + Dashboard priorities
        $this->actingAs($this->users['sales'])
            ->get(route('orders.index'))
            ->assertOk()
            ->assertSee('Terlambat 2 hr');

        $this->actingAs($this->users['warehouse'])
            ->get(route('purchases.index'))
            ->assertOk()
            ->assertSee('Terlambat 1 hr');

        $this->actingAs($this->users['warehouse'])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('melewati perkiraan tiba');

        $this->actingAs($this->users['production'])
            ->get(route('production.index'))
            ->assertOk()
            ->assertSee('Bahan hari ini')
            ->assertDontSee('Tenggat 2 hr lagi');
        $this->get(route('production.show', $work))
            ->assertOk()
            ->assertSee('Tenggat 2 hr lagi');

        // Run SPK through all stages with 45 first-pass + 5 fail -> 5 rework pass -> BOM consumed=50, waste=2 -> close on time
        $mat = $work->materials()->sole();
        $transferId = $handover->prepare($mat, 55, 'STB eff', $this->token());
        $handover->dispatch(\App\Models\MaterialTransfer::findOrFail($transferId), $this->token());
        (new MaterialHandover($this->users['operator']))->receive(\App\Models\MaterialTransferLine::where('material_transfer_id', $transferId)->sole(), 55, 'Terima STB', $this->token());

        foreach ($work->stages()->orderBy('position')->get() as $st) {
            if (! $st->requires_qc) {
                $operator->start($st, $this->token());
                $operator->submit($st->fresh(), 50, null, 'Selesai '.$st->name, $this->token());
            }
        }
        $pelipat = $work->stages()->where('name', Stage::QC_CHECKPOINTS[0])->sole();
        $penali = $work->stages()->where('name', Stage::QC_CHECKPOINTS[1])->sole();
        $packing = $work->stages()->where('name', Stage::QC_CHECKPOINTS[2])->sole();

        $operator->start($pelipat, $this->token());
        $operator->submit($pelipat->fresh(), 50, null, 'Setor pelipat', $this->token());
        $subPelipat = $pelipat->submissions()->sole();
        $qc->inspect($subPelipat, ['passed' => 45, 'failed' => 5, 'defect' => 'Tekukan kurang rapat', 'cause' => 'proses'], $this->token());
        $operator->submit($pelipat->fresh(), 5, $subPelipat->id, 'Rework 5 pcs', $this->token());
        $qc->inspect($pelipat->submissions()->latest('id')->firstOrFail(), ['passed' => 5, 'failed' => 0], $this->token());

        $operator->start($penali, $this->token());
        $operator->submit($penali->fresh(), 50, null, 'Setor penali', $this->token());
        $qc->inspect($penali->submissions()->sole(), ['passed' => 50, 'failed' => 0], $this->token());

        $operator->start($packing, $this->token());
        $operator->submit($packing->fresh(), 50, null, 'Setor packing', $this->token());
        $qc->inspect($packing->submissions()->sole(), ['passed' => 50, 'failed' => 0], $this->token());

        $sthId = $operator->handoverOutput($work->fresh(), 50, 'STH lengkap eff', $this->token());
        $warehouse->receiveOutput($work->fresh(), 50, 'Gudang terima 50 pcs', $this->token());
        $operator->reconcile($mat->fresh(), 50, 2, $this->token());
        $retId = (new MaterialReturnService($this->users['operator']))->requestReturn($work->fresh(), [['material_requirement_id' => $mat->id, 'quantity' => 3]], 'Retur sisa 3 lembar', $this->token());
        (new MaterialReturnService($this->users['clerk']))->receiveReturn(\App\Models\MaterialReturnLine::where('material_return_id', $retId)->sole(), 3, 'Gudang terima retur 3', $this->token());
        $production->close($work->fresh(), 'Tutup SPK tepat waktu untuk laporan efisiensi', $this->token());

        // Across 3 QC stages: initial checked = 50 + 50 + 50 = 150; initial passed = 45 + 50 + 50 = 145 (96.7%); rework = 5 pcs
        $this->actingAs($this->users['production'])
            ->get(route('reports', ['module' => 'efficiency', 'from' => today()->subDay()->toDateString(), 'to' => today()->addDay()->toDateString()]))
            ->assertOk()
            ->assertSee('Efisiensi Produksi')
            ->assertSee('96,7%')
            ->assertSee('5 rework')
            ->assertSee('Tepat waktu')
            ->assertSee('50 pakai + 2 waste + 0 transit lembar');

        $this->actingAs($this->users['leader'])
            ->get(route('reports', ['module' => 'efficiency', 'print' => 1, 'from' => today()->subDay()->toDateString(), 'to' => today()->addDay()->toDateString()]))
            ->assertOk()
            ->assertSee('First-Pass Yield QC');

        $this->actingAs($this->users['production'])
            ->get(route('reports', ['module' => 'efficiency', 'export' => 'csv', 'from' => today()->subDay()->toDateString(), 'to' => today()->addDay()->toDateString()]))
            ->assertOk()
            ->assertDownload();

        $this->actingAs($this->users['sales'])
            ->get(route('reports', ['module' => 'efficiency']))
            ->assertForbidden();
    }
}

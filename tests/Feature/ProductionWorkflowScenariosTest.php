<?php

namespace Tests\Feature;

use App\Models\Agreement;
use App\Models\Bom;
use App\Models\Customer;
use App\Models\Item;
use App\Models\MaterialAddition;
use App\Models\MaterialRequirement;
use App\Models\MaterialTransfer;
use App\Models\MaterialTransferLine;
use App\Models\Order;
use App\Models\OutputHandover;
use App\Models\ProductionDailyLog;
use App\Models\ProductionLogAllocation;
use App\Models\ProductionRequest;
use App\Models\QcSubmission;
use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use App\Models\Stage;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Ledger;
use App\Services\MaterialHandover;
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

class ProductionWorkflowScenariosTest extends TestCase
{
    use RefreshDatabase;

    private array $users = [];

    private User $operatorOther;

    private Customer $customer;

    private Item $sheet;

    private Item $cord;

    private Item $product;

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
        $this->operatorOther = User::create([
            'name' => 'Operator Cadangan',
            'email' => 'operator2@paperbag.test',
            'role' => 'operator',
            'password' => 'PaperbagDemo!2026',
        ]);

        ScheduleResource::create(['name' => 'Lini Produksi Utama', 'notes' => 'Kapasitas harian standar CV Paperbag Abadi.']);

        $this->customer = Customer::create([
            'name' => 'Toko Rahasia PII',
            'phone' => '081234567890',
            'address' => 'Jl.Rahasia Pelanggan No.99',
        ]);

        $this->sheet = Item::create([
            'code' => 'BHN-KRAFT150',
            'name' => 'Kertas Kraft 150 gsm',
            'kind' => 'material',
            'unit' => 'lembar',
        ]);

        $this->cord = Item::create([
            'code' => 'BHN-TALI',
            'name' => 'Tali Kertas Ulir',
            'kind' => 'material',
            'unit' => 'buah',
        ]);

        $this->product = Item::create([
            'code' => 'PRD-ACUAN-M',
            'name' => 'Paperbag Kraft 20x8x25',
            'kind' => 'product',
            'dimensions' => '20 x 8 x 25 cm',
            'material' => 'Kraft',
            'price' => 3500,
            'minimum' => 100,
            'target' => 500,
            'active' => true,
            'spesifikasi_bom' => [
                'material' => 'Kraft',
                'grammage' => '150',
                'dimensions' => '20 x 8 x 25 cm',
                'print' => 'Logo 1 warna',
                'handle' => 'Tali ulir',
                'finishing' => 'Lipat rapi',
            ],
        ]);

        Bom::create(['item_id' => $this->product->id, 'material_id' => $this->sheet->id, 'per_unit' => 1.04, 'cadangan_persen' => 5, 'catatan' => '1,04 lbr + 5%']);
        Bom::create(['item_id' => $this->product->id, 'material_id' => $this->cord->id, 'per_unit' => 2, 'cadangan_persen' => 5, 'catatan' => '2 tali per tas + 5%']);

        DB::transaction(function () {
            Ledger::move($this->users['warehouse'], $this->sheet, 2000, 'Saldo awal kertas', 'OPEN', 'open-sheet');
            Ledger::move($this->users['warehouse'], $this->cord, 2000, 'Saldo awal tali', 'OPEN', 'open-cord');
            Ledger::move($this->users['warehouse'], $this->product, 100, 'Saldo awal produk', 'OPEN', 'open-prod');
        });

        Settings::put('custom_price', 4000);
        Settings::put('discount_percent', 5);
        Settings::put('deposit_percent', 50);
    }

    private function token(): string
    {
        return (string) Str::uuid();
    }

    private function sales(): Sales
    {
        return new Sales($this->users['sales']);
    }

    private function production(): Production
    {
        return new Production($this->users['production']);
    }

    private function operator(?User $user = null): Production
    {
        return new Production($user ?? $this->users['operator']);
    }

    private function qc(): Production
    {
        return new Production($this->users['qc']);
    }

    private function warehouse(): Warehouse
    {
        return new Warehouse($this->users['clerk']);
    }

    private function createCustomConfirmedOrder(int $quantity = 500, ?ScheduleSlot &$slot = null, int $offsetDays = 0): Order
    {
        $orderId = $this->sales()->create([
            'type' => 'custom',
            'customer_id' => $this->customer->id,
            'title' => 'Paperbag Custom '.$quantity,
            'delivery_method' => 'pickup',
            'address' => $this->customer->address,
            'due_date' => today()->addDays($offsetDays + 10)->toDateString(),
            'quantity' => $quantity,
            'unit_price' => 4000,
            'produk_acuan_id' => $this->product->id,
            'specification' => [
                'material' => 'Kraft',
                'grammage' => 150,
                'dimensions' => '20 x 8 x 25 cm',
                'print' => 'Logo 1 warna',
                'handle' => 'Tali ulir',
                'finishing' => 'Lipat rapi',
            ],
        ], $this->token());
        $order = Order::findOrFail($orderId);

        $slotId = (new Scheduling($this->users['production']))->propose([
            'order_id' => $order->id,
            'schedule_resource_id' => ScheduleResource::first()->id,
            'start_date' => today()->addDays($offsetDays)->toDateString(),
            'end_date' => today()->addDays($offsetDays + 3)->toDateString(),
            'material_due_date' => today()->addDays($offsetDays)->toDateString(),
            'reason' => 'Jadwal produksi Custom utama',
        ], $this->token());
        $slot = ScheduleSlot::findOrFail($slotId);
        $this->assertSame('confirmed', $slot->status);

        $designFile = UploadedFile::fake()->image('desain-custom.jpg', 400, 900)->store('designs');
        Storage::put('proofs/agree.png', 'bukti-kesepakatan-rahasia');
        $this->sales()->agreement($order, [
            'channel' => 'WhatsApp',
            'contact' => $this->customer->phone,
            'agreed_at' => now(),
            'proof_path' => 'proofs/agree.png',
            'design_path' => $designFile,
        ], $this->token());

        Storage::put('payments/dp.jpg', 'bukti-transfer-rahasia');
        $this->sales()->payment($order, [
            'amount' => $order->total,
            'kind' => 'receipt',
            'method' => 'transfer',
            'reference' => 'TRX-'.$order->id,
            'notes' => 'DP lunas',
            'proof_path' => 'payments/dp.jpg',
        ], $this->token(), true);

        $this->sales()->confirm($order, $this->token());

        return $order->fresh(['lines.productionRequest', 'agreements']);
    }

    public function test_scenario_1_bom_rounding_free_stock_and_validation(): void
    {
        $sheetBom = Bom::where('item_id', $this->product->id)->where('material_id', $this->sheet->id)->firstOrFail();
        $cordBom = Bom::where('item_id', $this->product->id)->where('material_id', $this->cord->id)->firstOrFail();

        $this->assertSame(546.0, $sheetBom->quantityFor(500));
        $this->assertSame(520.0, $sheetBom->quantityFor(500, 0.0));
        $this->assertSame(105.0, $cordBom->quantityFor(50));

        // Active SPK commits 120 lembar -> free stock available in form must become 2000 - 120 = 1880
        $committedNeed = ProductionRequest::create([
            'number' => 'REQ-COMMIT',
            'type' => 'restock',
            'item_id' => $this->product->id,
            'quantity' => 100,
            'due_date' => today()->addDays(4),
        ]);
        $this->production()->issue($committedNeed, [
            'quantity' => 100,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today()->toDateString(),
            'due_date' => today()->addDays(2)->toDateString(),
            'priority' => 'normal',
            'quality_standard' => 'Sesuai BOM dan lolos QC tiga titik wajib.',
            'materials' => [['item_id' => $this->sheet->id, 'quantity' => 120]],
        ], $this->token());

        $newNeed = ProductionRequest::create([
            'number' => 'REQ-TEST1',
            'type' => 'restock',
            'item_id' => $this->product->id,
            'quantity' => 10,
            'due_date' => today()->addDays(5),
        ]);

        // Verify backend active commitment subtracts from physical stock (2000 - 120 = 1880), while Production UI stays focused on material requirements
        $committed = (float) \App\Models\MaterialRequirement::where('item_id', $this->sheet->id)
            ->whereHas('workOrder', fn ($q) => $q->where('status', '!=', 'closed'))
            ->get()
            ->sum(fn ($r) => max(0, (float) $r->quantity - (float) $r->issued));
        $this->assertEquals(1880.0, round((float) $this->sheet->fresh()->stock - $committed, 3));
        $this->actingAs($this->users['production'])
            ->get(route('production.create', $newNeed))
            ->assertOk()
            ->assertSee('Kebutuhan bahan');

        // Negative or zero quantity rejected
        $basePayload = [
            'operation_token' => $this->token(),
            'quantity' => 10,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today()->toDateString(),
            'due_date' => today()->addDays(2)->toDateString(),
            'priority' => 'normal',
            'quality_standard' => 'Pemeriksaan potong, cetak, dan finishing standar.',
            'materials' => [['item_id' => $this->sheet->id, 'quantity' => 0]],
            'stages' => Stage::PRODUCTION_STAGES,
        ];
        $this->post(route('production.store', $newNeed), $basePayload)->assertSessionHasErrors('materials.0.quantity');
        $basePayload['materials'][0]['quantity'] = -5;
        $basePayload['operation_token'] = $this->token();
        $this->post(route('production.store', $newNeed), $basePayload)->assertSessionHasErrors('materials.0.quantity');

        // Fractional sheet cut 12.5 lembar must be accepted
        $basePayload['materials'][0]['quantity'] = 12.5;
        $basePayload['operation_token'] = $this->token();
        $this->post(route('production.store', $newNeed), $basePayload)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertEquals(12.5, (float) WorkOrder::latest('id')->firstOrFail()->materials()->firstOrFail()->quantity);
    }

    public function test_scenario_2_schedule_slot_concurrency_and_date_enforcement(): void
    {
        $resource = ScheduleResource::firstOrFail();
        $req1 = ProductionRequest::create(['number' => 'RST-A', 'type' => 'restock', 'item_id' => $this->product->id, 'quantity' => 50, 'due_date' => today()->addDays(5)]);
        $req2 = ProductionRequest::create(['number' => 'RST-B', 'type' => 'restock', 'item_id' => $this->product->id, 'quantity' => 50, 'due_date' => today()->addDays(5)]);

        $scheduling = new Scheduling($this->users['production']);
        $slotId = $scheduling->propose([
            'production_request_id' => $req1->id,
            'schedule_resource_id' => $resource->id,
            'start_date' => today()->toDateString(),
            'end_date' => today()->addDays(2)->toDateString(),
            'material_due_date' => today()->toDateString(),
            'reason' => 'Slot restock pertama',
        ], $this->token());
        $slot = ScheduleSlot::findOrFail($slotId);
        $this->assertSame('confirmed', $slot->status);
        $this->assertNull($slot->expires_at);

        // Sales cannot POST schedule creation
        $this->actingAs($this->users['sales'])->post(route('schedule.store'), [
            'operation_token' => $this->token(),
            'production_request_id' => $req2->id,
            'schedule_resource_id' => $resource->id,
            'start_date' => today()->addDay()->toDateString(),
            'end_date' => today()->addDays(3)->toDateString(),
            'material_due_date' => today()->toDateString(),
            'reason' => 'Sales tidak boleh menetapkan slot',
        ])->assertForbidden();

        // Under capacity-based scheduling, a second overlapping request exceeding remaining daily capacity must fail
        $resource->update(['daily_capacity' => 50, 'overtime_limit' => 0, 'work_days' => [1, 2, 3, 4, 5, 6, 7]]);
        try {
            $scheduling->propose([
                'production_request_id' => $req2->id,
                'schedule_resource_id' => $resource->id,
                'start_date' => today()->toDateString(),
                'end_date' => today()->toDateString(),
                'material_due_date' => today()->toDateString(),
                'reason' => 'Bentrok kapasitas harian pada lini yang sama',
            ], $this->token());
            $this->fail('Jadwal bentrok harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
        $resource->update(['daily_capacity' => 1000, 'overtime_limit' => 200]);

        // Issuing SPK with dates differing from confirmed Custom slot is rejected by server
        $order = $this->createCustomConfirmedOrder(50, offsetDays: 10);
        $need = $order->lines()->sole()->productionRequest;

        $this->actingAs($this->users['production'])->post(route('production.store', $need), [
            'operation_token' => $this->token(),
            'quantity' => 50,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today()->addDay()->toDateString(),
            'due_date' => today()->addDays(4)->toDateString(),
            'priority' => 'normal',
            'quality_standard' => 'Sesuai desain dan standar mutu.',
            'bom_item_id' => $this->product->id,
            'materials' => [['item_id' => $this->sheet->id, 'quantity' => 55]],
            'stages' => Stage::PRODUCTION_STAGES,
        ])->assertSessionHasErrors('operation');
        $this->assertDatabaseCount('spk_produksi', 0);
    }

    public function test_scenario_3_two_party_stb_material_transfer_and_idempotency(): void
    {
        $order = $this->createCustomConfirmedOrder(20);
        $need = $order->lines()->sole()->productionRequest;
        $work = WorkOrder::findOrFail($this->production()->issue($need, [
            'quantity' => 20,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today()->toDateString(),
            'due_date' => today()->addDays(3)->toDateString(),
            'priority' => 'high',
            'quality_standard' => 'Cek gramatur dan kerapian lipatan.',
            'materials' => [['item_id' => $this->sheet->id, 'quantity' => 20]],
        ], $this->token()));

        $materialReq = $work->materials()->sole();
        $handover = new MaterialHandover($this->users['clerk']);

        // Prepare STB (stock must NOT move yet)
        $transferId = $handover->prepare($materialReq, 20, 'Siap di rak staging', $this->token());
        $transfer = MaterialTransfer::findOrFail($transferId);
        $this->assertEquals(2000.0, (float) $this->sheet->fresh()->stock);

        // Dispatch STB (stock drops ONCE by 20 -> 1980)
        $dispatchToken = $this->token();
        $handover->dispatch($transfer, $dispatchToken);
        $handover->dispatch($transfer, $dispatchToken); // idempotent retry
        $this->assertEquals(1980.0, (float) $this->sheet->fresh()->stock);

        $line = MaterialTransferLine::where('material_transfer_id', $transferId)->sole();

        // Operator receives 18 lembar (2 still in transit)
        $operatorHandover = new MaterialHandover($this->users['operator']);
        $receiveToken18 = $this->token();
        $operatorHandover->receive($line, 18, 'Diterima 18 lembar, 2 menyusul', $receiveToken18);
        $operatorHandover->receive($line, 18, 'Retry token sama', $receiveToken18); // idempotent!
        $this->assertEquals(18.0, (float) $line->fresh()->accepted);
        $this->assertEquals(2.0, (float) $line->fresh()->remaining);
        $this->assertSame('materials', $work->fresh()->status);

        // First stage must stay LOCKED until all initial materials are received
        $firstStage = $work->stages()->orderBy('position')->firstOrFail();
        try {
            $this->operator()->start($firstStage, $this->token());
            $this->fail('Tahap pertama harus terkunci saat bahan belum lengkap.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        // Receive remaining 2 lembar -> SPK transitions to 'ready'
        $operatorHandover->receive($line, 2, '2 lembar susulan diterima lengkap', $this->token());
        $this->assertSame('ready', $work->fresh()->status);
    }

    public function test_scenario_4_and_6_custom_500_pcs_qc_checkpoints_daily_logs_rework_sth_and_reconciliation(): void
    {
        $order = $this->createCustomConfirmedOrder(500);
        $need = $order->lines()->sole()->productionRequest;

        $workId = $this->production()->issue($need, [
            'quantity' => 500,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today()->toDateString(),
            'due_date' => today()->addDays(3)->toDateString(),
            'priority' => 'normal',
            'quality_standard' => 'Ukuran 20x8x25, lem kuat, tali ulir rapat.',
            'materials' => [['item_id' => $this->sheet->id, 'quantity' => 520]],
        ], $this->token());
        $work = WorkOrder::findOrFail($workId);

        // Verify ?pdf=1 works on SPK document
        $this->actingAs($this->users['production'])
            ->get(route('documents.show', ['work', $work->id, 'pdf' => 1]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // Dispatch & accept 520 lembar
        $this->warehouse()->issueMaterial($work->materials()->sole(), 520, $this->token());
        (new MaterialHandover($this->users['operator']))->receive(MaterialTransferLine::sole(), 520, '520 lembar lengkap diterima', $this->token());
        $stages = $work->stages()->orderBy('position')->get();

        // 1 & 2: Potong & Cetak (non-QC) -> record 500 without entering QC queue
        foreach ([$stages[0], $stages[1]] as $nonQcStage) {
            $this->assertFalse($nonQcStage->requires_qc);
            $this->operator()->start($nonQcStage, $this->token());
            $this->operator()->submit($nonQcStage, 500, null, 'Selesai tepat 500 pcs', $this->token());
            $sub = $nonQcStage->submissions()->sole();
            $this->assertSame(500, $sub->passed);
            // QC cannot inspect non-QC stage
            try {
                $this->qc()->inspect($sub, ['passed' => 500, 'failed' => 0], $this->token());
                $this->fail('Tahap non-QC tidak boleh masuk pemeriksaan QC.');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
        $this->assertSame(0, QcSubmission::whereHas('stage', fn ($q) => $q->where('requires_qc', true))->whereColumn('quantity', '>', 'reviewed')->count());

        // 3: Finishing pelipat (QC checkpoint #1) -> daily logs 200 + 300 allocated cleanly -> 480 passed + 20 failed -> rework 20 -> pass 20
        $pelipat = $stages[2];
        $this->assertTrue($pelipat->requires_qc);
        $this->operator()->start($pelipat, $this->token());
        $startAt = $pelipat->fresh()->started_at;
        $this->operator()->logDaily($pelipat, [
            'target' => 250,
            'quantity' => 200,
            'started_at' => $startAt->toDateTimeString(),
            'finished_at' => $startAt->toDateTimeString(),
            'notes' => 'Shift pagi selesai 200 pcs.',
        ], $this->token());
        $this->operator()->logDaily($pelipat, [
            'target' => 300,
            'quantity' => 300,
            'started_at' => $startAt->toDateTimeString(),
            'finished_at' => $startAt->toDateTimeString(),
            'notes' => 'Shift siang selesai 300 pcs.',
        ], $this->token());

        // Daily log alone does NOT pass QC!
        $this->assertSame(0, $pelipat->fresh()->passed);
        $this->operator()->submit($pelipat, 500, null, 'Setoran pelipat dari 2 log harian', $this->token());
        $pelipatLogIds = ProductionDailyLog::where('stage_id', $pelipat->id)->pluck('id');
        $this->assertSame(500, (int) ProductionLogAllocation::whereIn('production_daily_log_id', $pelipatLogIds)->sum('quantity'));
        $this->assertSame(500, (int) ProductionDailyLog::where('stage_id', $pelipat->id)->sum('quantity'));

        // Cannot over-submit 501st piece
        try {
            $this->operator()->submit($pelipat, 1, null, 'Kelebihan unit', $this->token());
            $this->fail('Tidak boleh menyetor melebihi 500 pcs.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        $subPelipat = $pelipat->submissions()->sole();
        $this->qc()->inspect($subPelipat, [
            'passed' => 480,
            'failed' => 20,
            'defect' => 'Lem kurang rapat',
            'cause' => 'proses',
            'notes' => 'Perlu lem ulang 20 pcs',
        ], $this->token());

        // Operator submits rework referencing parent_id
        $this->operator()->submit($pelipat, 20, $subPelipat->id, 'Perbaikan lem selesai', $this->token());
        $reworkPelipat = $pelipat->submissions()->where('parent_id', $subPelipat->id)->sole();
        $this->qc()->inspect($reworkPelipat, ['passed' => 20, 'failed' => 0, 'notes' => 'Lolos setelah rework'], $this->token());
        $this->assertSame(500, $pelipat->fresh()->passed);

        // 4 & 5: Finishing penali + Sebelum packing (final) pass 500
        foreach ([$stages[3], $stages[4]] as $qcStage) {
            $this->operator()->start($qcStage, $this->token());
            $this->operator()->submit($qcStage, 500, null, 'Setoran '.$qcStage->name, $this->token());
            $this->qc()->inspect($qcStage->submissions()->sole(), ['passed' => 500, 'failed' => 0, 'notes' => 'Lolos '.$qcStage->name], $this->token());
        }
        $work = $work->fresh();
        $this->assertSame(500, $work->final_passed);

        // Scenario 6: Before Warehouse receipt, Custom allocation is still 0!
        $this->assertSame(0, (int) $order->lines()->sole()->fresh('reservation')->reservation?->quantity);

        // Partial STH 300 + 200 -> verify ?pdf=1 works -> Warehouse receives 300 + 200
        $sth1 = OutputHandover::findOrFail($this->operator()->handoverOutput($work, 300, 'Batch 1 palet A', $this->token()));
        $this->actingAs($this->users['production'])->get(route('documents.show', ['output', $sth1->id, 'pdf' => 1]))->assertOk()->assertHeader('content-type', 'application/pdf');
        $sth2 = OutputHandover::findOrFail($this->operator()->handoverOutput($work, 200, 'Batch 2 palet B', $this->token()));
        $this->assertSame(0, (int) $order->lines()->sole()->fresh('reservation')->reservation?->quantity);

        $this->warehouse()->receiveOutput($work, 300, 'Masuk gudang batch 1', $this->token());
        $this->assertSame(300, (int) $order->lines()->sole()->fresh('reservation')->reservation->quantity);
        $this->warehouse()->receiveOutput($work->fresh(), 200, 'Masuk gudang batch 2', $this->token());
        $this->assertSame(500, (int) $order->lines()->sole()->fresh('reservation')->reservation->quantity);
        $this->assertSame(0, $sth1->fresh()->remaining);
        $this->assertSame(0, $sth2->fresh()->remaining);

        // Material reconciliation: 520 issued -> 500 consumed + 10 waste + 10 returned
        $mat = $work->materials()->sole()->fresh();
        $this->operator()->reconcile($mat, 500, 10, $this->token());
        $this->warehouse()->returnMaterial($mat->fresh(), 10, '10 lembar layak simpan kembali', $this->token());
        $this->assertEquals(0.0, $mat->fresh()->unreconciled);
        $this->assertEquals(1490.0, (float) $this->sheet->fresh()->stock); // 2000 - 520 + 10 = 1490

        $this->production()->close($work->fresh(), 'Semua target, STH, dan rekonsiliasi tuntas.', $this->token());
        $this->assertSame('closed', $work->fresh()->status);
    }

    public function test_scenario_5_permanent_scrap_additional_material_replacement_and_shortage_close(): void
    {
        $order = $this->createCustomConfirmedOrder(200);
        $need = $order->lines()->sole()->productionRequest;

        $work = WorkOrder::findOrFail($this->production()->issue($need, [
            'quantity' => 200,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today()->toDateString(),
            'due_date' => today()->addDays(3)->toDateString(),
            'priority' => 'normal',
            'quality_standard' => 'Sesuai desain Custom.',
            'materials' => [['item_id' => $this->sheet->id, 'quantity' => 200]],
        ], $this->token()));

        $this->warehouse()->issueMaterial($work->materials()->sole(), 200, $this->token());
        (new MaterialHandover($this->users['operator']))->receive(MaterialTransferLine::sole(), 200, '200 lembar diterima', $this->token());
        $stages = $work->stages()->orderBy('position')->get();

        // Advance through Potong, Cetak, Pelipat, Penali with 200
        foreach ([$stages[0], $stages[1], $stages[2], $stages[3]] as $st) {
            $this->operator()->start($st, $this->token());
            $this->operator()->submit($st, 200, null, 'OK 200', $this->token());
            if ($st->requires_qc) {
                $this->qc()->inspect($st->submissions()->sole(), ['passed' => 200, 'failed' => 0], $this->token());
            }
        }

        // Final stage: 195 passed, 5 failed
        $final = $stages[4];
        $this->operator()->start($final, $this->token());
        $this->operator()->submit($final, 200, null, 'Setoran sebelum packing', $this->token());
        $finalSub = $final->submissions()->sole();
        $this->qc()->inspect($finalSub, ['passed' => 195, 'failed' => 5, 'defect' => 'Sobek sudut', 'cause' => 'mesin'], $this->token());

        // Staf QC proposes 5 permanent scrap -> Kepala Produksi accepts
        $this->qc()->proposeScrap($finalSub->fresh(), 5, 'Sobek tidak bisa ditambal', $this->token());
        $this->production()->decideScrap($finalSub->fresh(), true, 'Ditetapkan rusak permanen 5 pcs', $this->token());
        $this->assertSame(5, $work->fresh()->scrapped);

        // Request additional material (scrap) -> issue & receive via STB
        $this->production()->requestMaterial($work->fresh(), [
            'item_id' => $this->sheet->id,
            'stage_id' => $final->id,
            'qc_submission_id' => $finalSub->id,
            'quantity' => 5,
            'reason' => 'scrap',
            'notes' => 'Pengganti 5 pcs sobek mesin',
        ], $this->token());
        $addition = MaterialAddition::sole();
        $this->warehouse()->issueAddition($addition, 5, $this->token());
        $addLine = MaterialTransferLine::where('material_addition_id', $addition->id)->sole();
        (new MaterialHandover($this->users['operator']))->receive($addLine, 5, '5 lembar tambahan diterima', $this->token());

        // Authorize 5 replacement units on the SAME SPK
        $this->production()->authorizeReplacement($work->fresh(), 5, 'Cetak ulang 5 lembar pengganti', $this->token());
        $this->assertSame(5, $work->fresh()->replacement_quantity);

        // Pass 5 replacement units cleanly through all 5 stages -> final_passed becomes 200
        foreach ($stages as $st) {
            $this->operator()->submit($st->fresh(), 5, null, 'Pengganti 5 pcs', $this->token());
            if ($st->requires_qc) {
                $newSub = $st->submissions()->whereNull('parent_id')->latest('id')->firstOrFail();
                $this->qc()->inspect($newSub, ['passed' => 5, 'failed' => 0], $this->token());
            }
        }
        $this->assertSame(200, $work->fresh()->final_passed);

        // Also test closing under target fails without allow_shortage on a restock SPK
        $shortReq = ProductionRequest::create(['number' => 'RST-SHORT', 'type' => 'restock', 'item_id' => $this->product->id, 'quantity' => 10, 'due_date' => today()->addDays(2)]);
        $shortWork = WorkOrder::findOrFail($this->production()->issue($shortReq, [
            'quantity' => 10,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today()->toDateString(),
            'due_date' => today()->addDays(2)->toDateString(),
            'priority' => 'normal',
            'quality_standard' => 'Standar restock.',
            'materials' => [['item_id' => $this->sheet->id, 'quantity' => 10], ['item_id' => $this->cord->id, 'quantity' => 20]],
            'stages' => ['QC final'],
        ], $this->token()));
        foreach ($shortWork->materials as $reqMat) {
            $this->warehouse()->issueMaterial($reqMat, (float) $reqMat->quantity, $this->token());
        }
        foreach (MaterialTransferLine::whereHas('requirement', fn ($q) => $q->where('work_order_id', $shortWork->id))->get() as $tLine) {
            (new MaterialHandover($this->users['operator']))->receive($tLine, (float) $tLine->quantity, 'Diterima', $this->token());
        }
        $shortStage = $shortWork->stages()->sole();
        $this->operator()->start($shortStage, $this->token());
        $this->operator()->submit($shortStage, 8, null, 'Hanya 8 pcs selesai', $this->token());
        $this->qc()->inspect($shortStage->submissions()->sole(), ['passed' => 8, 'failed' => 0], $this->token());
        $this->production()->handoverOutput($shortWork->fresh(), 8, 'STH 8 pcs', $this->token(), allowShortage: true);
        $this->warehouse()->receiveOutput($shortWork->fresh(), 8, 'Masuk 8 pcs', $this->token());
        foreach ($shortWork->materials()->get() as $reqMat) {
            $reqMat = $reqMat->fresh();
            $this->operator()->reconcile($reqMat, (float) $reqMat->issued, 0, $this->token());
        }

        // Under target without allow_shortage fails
        try {
            $this->production()->close($shortWork->fresh(), 'Tutup tanpa flag kekurangan', $this->token(), false);
            $this->fail('Penutupan di bawah target harus ditolak jika allow_shortage tidak dicentang.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        // Empty reason via HTTP controller fails
        $this->actingAs($this->users['production'])->post(route('production.close', $shortWork), [
            'operation_token' => $this->token(),
            'allow_shortage' => 1,
            'reason' => '',
        ])->assertSessionHasErrors('reason');

        // Valid allow_shortage + reason closes SPK
        $this->actingAs($this->users['production'])->post(route('production.close', $shortWork), [
            'operation_token' => $this->token(),
            'allow_shortage' => 1,
            'reason' => 'Sisa 2 pcs dibuatkan SPK baru besok.',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('closed', $shortWork->fresh()->status);
    }

    public function test_scenario_7_role_isolation_data_privacy_and_views_compile(): void
    {
        $order = $this->createCustomConfirmedOrder(50);
        $need = $order->lines()->sole()->productionRequest;
        $work = WorkOrder::findOrFail($this->production()->issue($need, [
            'quantity' => 50,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today()->toDateString(),
            'due_date' => today()->addDays(3)->toDateString(),
            'priority' => 'normal',
            'quality_standard' => 'Mutu Custom terjaga.',
            'bom_item_id' => $this->product->id,
            'materials' => [['item_id' => $this->sheet->id, 'quantity' => 55], ['item_id' => $this->cord->id, 'quantity' => 105]],
        ], $this->token()));

        $payment = $order->payments()->sole();
        $agreement = $order->agreements()->sole();

        // Operator 2 cannot access SPK assigned to Operator 1 nor view its Custom design
        $this->actingAs($this->operatorOther)->get(route('production.show', $work))->assertForbidden();
        $this->actingAs($this->operatorOther)->get(route('attachments.show', ['design', $agreement->id, 'preview' => 1]))->assertForbidden();

        // Assigned Operator 1 CAN access SPK and design preview, CANNOT view payment proof or agreement proof
        $this->actingAs($this->users['operator'])->get(route('production.show', $work))
            ->assertOk()
            ->assertSee($work->number)
            ->assertDontSee('bukti-transfer-rahasia')
            ->assertDontSee($this->customer->address)
            ->assertDontSee($this->customer->phone);

        $this->actingAs($this->users['operator'])->get(route('attachments.show', ['design', $agreement->id, 'preview' => 1]))->assertOk();
        $this->actingAs($this->users['operator'])->get(route('attachments.show', ['payment', $payment->id]))->assertForbidden();
        $this->actingAs($this->users['operator'])->get(route('attachments.show', ['proof', $agreement->id]))->assertForbidden();

        // Production & QC CANNOT view payment proof or agreement proof, CAN view production routes & design preview cleanly
        $this->actingAs($this->users['production'])->get(route('attachments.show', ['payment', $payment->id]))->assertForbidden();
        $this->actingAs($this->users['qc'])->get(route('attachments.show', ['payment', $payment->id]))->assertForbidden();
        $this->actingAs($this->users['qc'])->get(route('attachments.show', ['design', $agreement->id, 'preview' => 1]))->assertOk();

        // Staf QC cannot approve permanent scrap or close SPK
        foreach ($work->materials as $reqMat) {
            $this->warehouse()->issueMaterial($reqMat, (float) $reqMat->quantity, $this->token());
        }
        foreach (MaterialTransferLine::whereHas('requirement', fn ($q) => $q->where('work_order_id', $work->id))->get() as $tLine) {
            (new MaterialHandover($this->users['operator']))->receive($tLine, (float) $tLine->quantity, 'Lengkap diterima', $this->token());
        }
        $stage = $work->stages()->where('requires_qc', true)->firstOrFail();
        // Walk non-QC stages so finishing pelipat can accept submission
        foreach ($work->stages()->where('requires_qc', false)->get() as $nonQc) {
            $this->operator()->start($nonQc, $this->token());
            $this->operator()->submit($nonQc, 50, null, 'Selesai', $this->token());
        }
        $this->operator()->start($stage, $this->token());
        $this->operator()->submit($stage, 50, null, 'Kirim ke QC', $this->token());
        $sub = $stage->submissions()->sole();

        $this->actingAs($this->users['qc'])->post(route('quality.action', [$sub, 'decide']), [
            'operation_token' => $this->token(),
            'decision' => 'accept',
            'reason' => 'Coba putuskan sendiri',
        ])->assertForbidden();
        $this->actingAs($this->users['qc'])->post(route('production.close', $work), [
            'operation_token' => $this->token(),
            'reason' => 'Coba tutup SPK',
        ])->assertForbidden();

        // Key Production/QC/Schedule/BOM pages load cleanly without PII leaks or error
        foreach ([$this->users['production'], $this->users['operator'], $this->users['qc']] as $roleUser) {
            $this->actingAs($roleUser)->get(route('dashboard'))
                ->assertOk()
                ->assertDontSee($this->customer->address)
                ->assertDontSee($this->customer->phone);
            $this->actingAs($roleUser)->get(route('production.index'))
                ->assertOk()
                ->assertSee('work-table')
                ->assertSee($work->number)
                ->assertDontSee($this->customer->address);
            $this->actingAs($roleUser)->get(route('production.show', $work))
                ->assertOk()
                ->assertSee('design-preview-frame')
                ->assertSee('data-work-tabs', false);
        }

        // Verify all granular status filters render cleanly without error
        foreach (['open', 'materials', 'ready', 'running', 'qc', 'rework', 'scrap', 'handover', 'closed'] as $filterStatus) {
            $this->actingAs($this->users['production'])
                ->get(route('production.index', ['status' => $filterStatus]))
                ->assertOk();
        }

        $this->actingAs($this->users['qc'])->get(route('quality.index'))->assertOk()->assertSee($work->number);
        $this->actingAs($this->users['production'])->get(route('schedule.index'))->assertOk();
        $this->actingAs($this->users['production'])->get(route('bom.edit', $this->product))->assertOk()->assertSee('bom-table');
    }
}

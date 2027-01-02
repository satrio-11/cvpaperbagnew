<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Customer;
use App\Models\Item;
use App\Models\MaterialAddition;
use App\Models\MaterialReturn;
use App\Models\MaterialReturnLine;
use App\Models\MaterialTransfer;
use App\Models\MaterialTransferLine;
use App\Models\Order;
use App\Models\ProductionRequest;
use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use App\Models\Stage;
use App\Models\StockMovement;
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

class FinalizationIterationTest extends TestCase
{
    use RefreshDatabase;

    private array $users = [];

    private Customer $customer;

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

        $this->resourceA = ScheduleResource::create(['name' => 'Antrean Lini A', 'notes' => 'Lini produksi utama']);
        $this->resourceB = ScheduleResource::create(['name' => 'Antrean Lini B', 'notes' => 'Lini produksi cadangan']);

        $this->customer = Customer::create(['name' => 'Pelanggan Finalisasi', 'address' => 'Jl. Finalisasi No. 1']);
        $this->sheet = Item::create(['code' => 'BHN-FIN', 'name' => 'Kertas Kraft Final', 'kind' => 'material', 'unit' => 'lembar']);
        $this->product = Item::create(['code' => 'PRD-FIN', 'name' => 'Paperbag Finalisasi', 'kind' => 'product', 'price' => 3000, 'active' => true]);

        DB::transaction(function () {
            Ledger::move($this->users['warehouse'], $this->sheet, 500, 'Saldo awal uji', 'OPEN', 'open-sheet-fin');
            Ledger::move($this->users['warehouse'], $this->product, 50, 'Saldo awal produk', 'OPEN', 'open-prod-fin');
        });

        Settings::put('custom_price', 4000);
        Settings::put('discount_percent', 5);
        Settings::put('deposit_percent', 50);
    }

    private function token(): string
    {
        return (string) Str::uuid();
    }

    private function issueRestock(int $qty = 20, ?int $resourceId = null, int $days = 3): WorkOrder
    {
        $req = ProductionRequest::create([
            'number' => 'RST-FIN-'.Str::upper(Str::random(4)),
            'type' => 'restock',
            'item_id' => $this->product->id,
            'quantity' => $qty,
            'due_date' => today()->addDays($days + 2),
        ]);

        $workId = (new Production($this->users['production']))->issue($req, [
            'quantity' => $qty,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today()->toDateString(),
            'due_date' => today()->addDays($days)->toDateString(),
            'schedule_resource_id' => $resourceId ?? $this->resourceA->id,
            'material_due_date' => today()->toDateString(),
            'priority' => 'normal',
            'quality_standard' => 'Sesuai standar finalisasi mutu.',
            'materials' => [['item_id' => $this->sheet->id, 'quantity' => $qty]],
        ], $this->token());

        return WorkOrder::findOrFail($workId);
    }

    public function test_stb_transit_discrepancy_resolution_unlocks_work_without_adding_warehouse_stock_and_renders_pdf(): void
    {
        $work = $this->issueRestock(20, $this->resourceA->id);
        $mat = $work->materials()->sole();

        // Dispatch 20 lembar STB -> warehouse stock drops once from 500 to 480
        (new Warehouse($this->users['clerk']))->issueMaterial($mat, 20, $this->token());
        $transfer = MaterialTransfer::sole();
        $line = MaterialTransferLine::sole();
        $this->assertEquals(480.0, (float) $this->sheet->fresh()->stock);

        // Operator receives 18 -> 2 remaining in transit, work stays in materials & stage 1 locked
        (new MaterialHandover($this->users['operator']))->receive($line, 18, 'Diterima 18 lembar, 2 lembar sobek di jalur angkut', $this->token());
        $this->assertEquals(2.0, (float) $line->fresh()->remaining);
        $this->assertSame('materials', $work->fresh()->status);

        // Unauthorized roles (operator, qc, clerk) receive 403 when attempting discrepancy resolution
        foreach (['operator', 'qc', 'clerk'] as $unauthorized) {
            $this->actingAs($this->users[$unauthorized])
                ->post(route('transfers.discrepancy', $line), [
                    'operation_token' => $this->token(),
                    'quantity' => 2,
                    'disposition' => 'waste',
                    'reason' => 'Tidak berwenang menyelesaikan selisih transit',
                ])->assertForbidden();
        }

        // Cannot exceed remaining transit (2)
        $this->actingAs($this->users['production'])
            ->post(route('transfers.discrepancy', $line), [
                'operation_token' => $this->token(),
                'quantity' => 3,
                'disposition' => 'waste',
                'reason' => 'Melebihi sisa transit dokumen',
            ])->assertSessionHasErrors('operation');

        // Kepala Produksi resolves 2 lembar transit discrepancy with evidence -> idempotent retry safe
        $proof = UploadedFile::fake()->image('berita-acara-transit.jpg', 300, 300);
        $resolveToken = $this->token();
        $stockMovementsBefore = StockMovement::count();

        $this->actingAs($this->users['production'])
            ->post(route('transfers.discrepancy', $line), [
                'operation_token' => $resolveToken,
                'quantity' => 2,
                'disposition' => 'waste',
                'reason' => '2 lembar basah saat transit dan tidak dapat dipakai.',
                'proof' => $proof,
            ])->assertSessionHasNoErrors()->assertRedirect(route('transfers.show', $transfer));

        // Retry with same token does not double-count
        $this->actingAs($this->users['production'])
            ->post(route('transfers.discrepancy', $line), [
                'operation_token' => $resolveToken,
                'quantity' => 2,
                'disposition' => 'waste',
                'reason' => 'Retry token sama',
            ])->assertSessionHasNoErrors()->assertRedirect(route('transfers.show', $transfer));

        $line = $line->fresh();
        $mat = $mat->fresh();
        $this->assertEquals(0.0, (float) $line->remaining);
        $this->assertEquals(2.0, (float) $line->discrepancy_quantity);
        $this->assertEquals(2.0, (float) $mat->waste);
        $this->assertEquals(2.0, $mat->transit_shortfall);
        $this->assertEquals(0, StockMovement::count() - $stockMovementsBefore);
        $this->assertEquals(480.0, (float) $this->sheet->fresh()->stock); // Stock unchanged!
        // SPK remains held in 'materials' because physical sheets received (18) < initial (20)
        $this->assertSame('materials', $work->fresh()->status);

        // Discrepancy proof preview route works for authorized roles and blocks sales/admin
        $this->actingAs($this->users['production'])->get(route('attachments.show', ['discrepancy', $line->id, 'preview' => 1]))->assertOk();
        $this->actingAs($this->users['sales'])->get(route('attachments.show', ['discrepancy', $line->id]))->assertForbidden();

        // Requesting stage start must still fail until transit replacement is requested, issued, and physically received
        try {
            (new Production($this->users['operator']))->start($work->stages()->orderBy('position')->firstOrFail(), $this->token());
            $this->fail('Tahap 1 harus tetap terkunci sebelum pengganti kehilangan transit diterima.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        // Kepala Produksi requests replacement material with 'transit' reason
        (new Production($this->users['production']))->requestMaterial($work->fresh(), [
            'item_id' => $this->sheet->id,
            'stage_id' => $work->stages()->orderBy('position')->firstOrFail()->id,
            'quantity' => 2,
            'reason' => 'transit',
            'notes' => 'Pengganti 2 lembar hilang transit',
        ], $this->token());
        $addition = MaterialAddition::sole();
        $this->assertSame('transit', $addition->reason);
        $this->assertSame('materials', $work->fresh()->status);

        // Warehouse dispatches the transit replacement -> creates STB-2, still materials while in transit
        (new Warehouse($this->users['clerk']))->issueAddition($addition, 2, $this->token());
        $this->assertEquals(478.0, (float) $this->sheet->fresh()->stock);
        $this->assertSame('materials', $work->fresh()->status);

        // Production confirms physical receipt of replacement -> SPK unlocks to ready
        $replacementLine = MaterialTransferLine::where('material_addition_id', $addition->id)->sole();
        (new MaterialHandover($this->users['operator']))->receive($replacementLine, 2, 'Pengganti transit diterima fisik lengkap.', $this->token());
        $this->assertSame('ready', $work->fresh()->status);
        $this->assertEquals(0.0, $mat->fresh()->transit_shortfall);

        // STB HTML & ?pdf=1 display discrepancy resolution details
        $this->actingAs($this->users['production'])
            ->get(route('documents.show', ['transfer', $transfer->id]))
            ->assertOk()
            ->assertSee('Selisih transit diselesaikan');
        $this->actingAs($this->users['production'])
            ->get(route('documents.show', ['transfer', $transfer->id, 'pdf' => 1]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_two_party_material_return_srb_creates_stock_only_when_warehouse_confirms_and_blocks_over_return(): void
    {
        $work = $this->issueRestock(20, $this->resourceA->id);
        $mat = $work->materials()->sole();
        (new Warehouse($this->users['clerk']))->issueMaterial($mat, 20, $this->token());
        $line = MaterialTransferLine::sole();
        (new MaterialHandover($this->users['operator']))->receive($line, 18, 'Diterima 18 lembar fisik', $this->token());
        // Kepala Gudang resolves 2 lembar as shortage (transit_loss = 2, waste = 0)
        (new MaterialHandover($this->users['warehouse']))->resolveDiscrepancy($line, [
            'quantity' => 2,
            'disposition' => 'shortage',
            'reason' => 'Kurang muat 2 lembar saat transit.',
        ], $this->token());

        $this->assertEquals(480.0, (float) $this->sheet->fresh()->stock);
        $this->assertSame('materials', $work->fresh()->status);

        // Fulfill 2 replacement transit sheets so physical accepted becomes 20 and SPK unlocks
        (new Production($this->users['production']))->requestMaterial($work->fresh(), [
            'item_id' => $this->sheet->id,
            'stage_id' => $work->stages()->orderBy('position')->firstOrFail()->id,
            'quantity' => 2,
            'reason' => 'transit',
            'notes' => 'Pengganti kurang muat transit',
        ], $this->token());
        $replacement = MaterialAddition::sole();
        (new Warehouse($this->users['clerk']))->issueAddition($replacement, 2, $this->token());
        (new MaterialHandover($this->users['operator']))->receive(
            MaterialTransferLine::where('material_addition_id', $replacement->id)->sole(),
            2,
            'Diterima 2 lembar pengganti',
            $this->token()
        );
        $this->assertEquals(478.0, (float) $this->sheet->fresh()->stock);
        $this->assertSame('ready', $work->fresh()->status);

        // Start work, record consumption = 12 lembar -> physical returnable in Production = 20 - 12 = 8 lembar
        $stages = $work->stages()->orderBy('position')->get();
        foreach ([$stages[0], $stages[1]] as $nonQc) {
            (new Production($this->users['operator']))->start($nonQc, $this->token());
            (new Production($this->users['operator']))->submit($nonQc, 20, null, 'Selesai 20 pcs', $this->token());
        }
        foreach ([$stages[2], $stages[3], $stages[4]] as $qcStage) {
            (new Production($this->users['operator']))->start($qcStage, $this->token());
            (new Production($this->users['operator']))->submit($qcStage, 20, null, 'Setoran QC', $this->token());
            (new Production($this->users['qc']))->inspect($qcStage->submissions()->sole(), ['passed' => 20, 'failed' => 0], $this->token());
        }
        (new Production($this->users['operator']))->handoverOutput($work->fresh(), 20, 'STH 20 pcs', $this->token());
        (new Warehouse($this->users['clerk']))->receiveOutput($work->fresh(), 20, 'Diterima Gudang', $this->token());
        (new Production($this->users['operator']))->reconcile($mat->fresh(), 12, 0, $this->token());

        $this->assertEquals(8.0, $mat->fresh()->returnable);

        // Requesting > 8 lembar must fail
        try {
            (new MaterialReturnService($this->users['operator']))->requestReturn(
                $work->fresh(),
                [['material_requirement_id' => $mat->id, 'quantity' => 9]],
                'Coba kembalikan 9 lembar',
                $this->token()
            );
            $this->fail('Pengajuan SRB melebihi sisa layak di Produksi harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        // Operator submits SRB for 8 lembar -> Stock MUST NOT change yet!
        $movementsBefore = StockMovement::count();
        $this->actingAs($this->users['operator'])
            ->post(route('returns.request', $work), [
                'operation_token' => $this->token(),
                'notes' => 'Kembalikan 8 lembar utuh ke Gudang.',
                'use_sample_proof' => '1',
                'lines' => [['material_requirement_id' => $mat->id, 'quantity' => 8]],
            ])->assertSessionHasNoErrors()->assertRedirect();

        $srb = MaterialReturn::sole();
        $srbLine = MaterialReturnLine::sole();
        $this->assertEquals(0, StockMovement::count() - $movementsBefore);
        $this->assertEquals(478.0, (float) $this->sheet->fresh()->stock);
        $this->assertEquals(0.0, (float) $mat->fresh()->returned);

        // Cannot close SPK while SRB is pending Warehouse receipt
        try {
            (new Production($this->users['production']))->close($work->fresh(), 'Tutup sebelum SRB diterima', $this->token(), true);
            $this->fail('SPK tidak boleh ditutup sebelum SRB diterima atau dibatalkan.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        // Unauthorized non-warehouse user cannot confirm SRB receipt
        $this->actingAs($this->users['operator'])
            ->post(route('returns.receive', $srb), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'lines' => [['line_id' => $srbLine->id, 'quantity' => 5]],
                'notes' => 'Coba terima sendiri',
            ])->assertForbidden();

        // Warehouse receives 5 lembar (idempotent retry!) -> stock increases to 485 ONLY ONCE
        $receiveToken5 = $this->token();
        $this->actingAs($this->users['clerk'])
            ->post(route('returns.receive', $srb), [
                'use_sample_proof' => '1', 'operation_token' => $receiveToken5,
                'lines' => [['line_id' => $srbLine->id, 'quantity' => 5]],
                'notes' => 'Batch 1: 5 lembar layak diterima.',
            ])->assertSessionHasNoErrors()->assertRedirect(route('returns.show', $srb));

        $this->actingAs($this->users['clerk'])
            ->post(route('returns.receive', $srb), [
                'use_sample_proof' => '1', 'operation_token' => $receiveToken5,
                'lines' => [['line_id' => $srbLine->id, 'quantity' => 5]],
                'notes' => 'Retry batch 1',
            ])->assertSessionHasNoErrors();

        $this->assertEquals(483.0, (float) $this->sheet->fresh()->stock);
        $this->assertEquals(5.0, (float) $srbLine->fresh()->received);
        $this->assertEquals(3.0, (float) $srbLine->fresh()->remaining);

        // Warehouse receives remaining 3 lembar -> stock becomes 486, unreconciled becomes 0 (22 - 12 - 0 waste - 2 transit_loss - 8 returned = 0)
        $this->actingAs($this->users['clerk'])
            ->post(route('returns.receive', $srb), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'lines' => [['line_id' => $srbLine->id, 'quantity' => 3]],
                'notes' => 'Batch 2: 3 lembar sisa diterima.',
            ])->assertSessionHasNoErrors();

        $this->assertEquals(486.0, (float) $this->sheet->fresh()->stock);
        $this->assertEquals(8.0, (float) $mat->fresh()->returned);
        $this->assertEquals(0.0, (float) $mat->fresh()->unreconciled);

        // Verify SRB print A4 & ?pdf=1
        $this->actingAs($this->users['production'])->get(route('documents.show', ['return', $srb->id]))->assertOk()->assertSee($srb->number);
        $this->actingAs($this->users['production'])->get(route('documents.show', ['return', $srb->id, 'pdf' => 1]))->assertOk()->assertHeader('content-type', 'application/pdf');

        // SPK can now be closed with allow_shortage + reason
        $this->actingAs($this->users['production'])->post(route('production.close', $work), [
            'operation_token' => $this->token(),
            'allow_shortage' => 1,
            'reason' => 'Sisa 2 pcs hilang transit ditindaklanjuti terpisah.',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('closed', $work->fresh()->status);
    }

    public function test_restock_registers_schedule_slot_and_reschedule_enforces_exclusivity_progress_and_audit(): void
    {
        // Issuing Restock SPK A on resourceA (today .. today+3) automatically enters schedule_slots
        $workA = $this->issueRestock(20, $this->resourceA->id, 3);
        $slotA = ScheduleSlot::where('work_order_id', $workA->id)->sole();
        $this->assertSame('confirmed', $slotA->status);
        $this->assertSame($this->resourceA->id, $slotA->schedule_resource_id);

        // Under capacity-based scheduling, issuing SPK exceeding remaining daily capacity on resourceA is rejected
        $this->resourceA->update(['daily_capacity' => 25, 'overtime_limit' => 0, 'work_days' => [1, 2, 3, 4, 5, 6, 7]]);
        $reqConflict = ProductionRequest::create([
            'number' => 'RST-CONF',
            'type' => 'restock',
            'item_id' => $this->product->id,
            'quantity' => 15,
            'due_date' => today()->addDays(6),
        ]);
        try {
            (new Production($this->users['production']))->issue($reqConflict, [
                'quantity' => 15,
                'operator_id' => $this->users['operator']->id,
                'start_date' => $slotA->start_date->toDateString(),
                'due_date' => $slotA->start_date->toDateString(),
                'schedule_resource_id' => $this->resourceA->id,
                'material_due_date' => $slotA->start_date->toDateString(),
                'priority' => 'normal',
                'quality_standard' => 'Cek batas kapasitas harian restock.',
                'materials' => [['item_id' => $this->sheet->id, 'quantity' => 15]],
            ], $this->token());
            $this->fail('SPK Restock baru tidak boleh melebihi kapasitas harian lini.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
        $this->resourceA->update(['daily_capacity' => 1000, 'overtime_limit' => 200]);
        $this->resourceB->update(['work_days' => [1, 2, 3, 4, 5, 6, 7]]);

        // Issue Restock SPK B on resourceB (today+5 .. today+7) cleanly
        $reqB = ProductionRequest::create([
            'number' => 'RST-B2',
            'type' => 'restock',
            'item_id' => $this->product->id,
            'quantity' => 15,
            'due_date' => today()->addDays(10),
        ]);
        $workBId = (new Production($this->users['production']))->issue($reqB, [
            'quantity' => 15,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today()->addDays(5)->toDateString(),
            'due_date' => today()->addDays(7)->toDateString(),
            'schedule_resource_id' => $this->resourceB->id,
            'material_due_date' => today()->addDays(4)->toDateString(),
            'priority' => 'normal',
            'quality_standard' => 'Restock lini B.',
            'materials' => [['item_id' => $this->sheet->id, 'quantity' => 15]],
        ], $this->token());
        $workB = WorkOrder::findOrFail($workBId);
        $slotB = ScheduleSlot::where('work_order_id', $workB->id)->sole();

        // Only Kepala Produksi can reschedule
        $this->actingAs($this->users['operator'])
            ->post(route('schedule.reschedule', $slotA), [
                'operation_token' => $this->token(),
                'schedule_resource_id' => $this->resourceA->id,
                'start_date' => today()->toDateString(),
                'end_date' => today()->addDays(4)->toDateString(),
                'material_due_date' => today()->toDateString(),
                'reason' => 'Operator tidak boleh reschedule sendiri',
            ])->assertForbidden();

        // Rescheduling slotB onto resourceA when resourceA's target day is full must be REJECTED
        $this->resourceA->update(['daily_capacity' => 25, 'overtime_limit' => 0, 'work_days' => [1, 2, 3, 4, 5, 6, 7]]);
        $this->actingAs($this->users['production'])
            ->post(route('schedule.reschedule', $slotB), [
                'operation_token' => $this->token(),
                'schedule_resource_id' => $this->resourceA->id,
                'start_date' => $slotA->start_date->toDateString(),
                'end_date' => $slotA->start_date->toDateString(),
                'material_due_date' => $slotA->start_date->toDateString(),
                'reason' => 'Coba geser slot B melebihi kapasitas harian A',
            ])->assertSessionHasErrors('operation');
        $this->resourceA->update(['daily_capacity' => 1000, 'overtime_limit' => 200]);
        $this->resourceB->update(['work_days' => [1, 2, 3, 4, 5, 6, 7]]);

        // Put workA into 'running' status with recorded daily log progress today
        (new Warehouse($this->users['clerk']))->issueMaterial($workA->materials()->sole(), 20, $this->token());
        (new MaterialHandover($this->users['operator']))->receive(MaterialTransferLine::sole(), 20, '20 lembar lengkap', $this->token());
        $stage1 = $workA->stages()->orderBy('position')->firstOrFail();
        (new Production($this->users['operator']))->start($stage1, $this->token());
        (new Production($this->users['operator']))->logDaily($stage1->fresh(), [
            'target' => 20,
            'quantity' => 10,
            'started_at' => $stage1->fresh()->started_at->toDateTimeString(),
            'finished_at' => $stage1->fresh()->started_at->toDateTimeString(),
            'notes' => 'Batch pertama potong 10 lembar.',
        ], $this->token());
        $this->assertSame('running', $workA->fresh()->status);

        // Moving start_date forward AFTER recorded progress (tomorrow) must be REJECTED
        $this->actingAs($this->users['production'])
            ->post(route('schedule.reschedule', $slotA), [
                'operation_token' => $this->token(),
                'schedule_resource_id' => $this->resourceA->id,
                'start_date' => today()->addDay()->toDateString(),
                'end_date' => today()->addDays(4)->toDateString(),
                'material_due_date' => today()->toDateString(),
                'reason' => 'Coba majukan start_date melewati progres',
            ])->assertSessionHasErrors('operation');

        // Cutting end_date backward BEFORE recorded progress (yesterday) must be REJECTED
        $this->actingAs($this->users['production'])
            ->post(route('schedule.reschedule', $slotA), [
                'operation_token' => $this->token(),
                'schedule_resource_id' => $this->resourceA->id,
                'start_date' => today()->subDays(2)->toDateString(),
                'end_date' => today()->subDay()->toDateString(),
                'material_due_date' => today()->subDays(2)->toDateString(),
                'reason' => 'Coba potong selesai sebelum hari progres',
            ])->assertSessionHasErrors('operation');

        // Extending end_date forward cleanly on running SPK succeeds, syncs WorkOrder, and writes audit_events
        $this->actingAs($this->users['production'])
            ->post(route('schedule.reschedule', $slotA), [
                'operation_token' => $this->token(),
                'schedule_resource_id' => $this->resourceA->id,
                'start_date' => today()->toDateString(),
                'end_date' => today()->addDays(4)->toDateString(),
                'material_due_date' => today()->toDateString(),
                'reason' => 'Perpanjangan waktu finishing pelipat tambahan 1 hari.',
            ])->assertSessionHasNoErrors()->assertRedirect();

        $slotA = $slotA->fresh();
        $workA = $workA->fresh();
        $this->assertSame(1, (int) $slotA->reschedule_count);
        $this->assertSame(today()->addDays(4)->toDateString(), $slotA->end_date->toDateString());
        $this->assertSame(today()->addDays(4)->toDateString(), $workA->due_date->toDateString());
        $this->assertTrue(AuditEvent::where('subject_type', 'schedule')->where('subject_id', $slotA->id)->where('action', 'Jadwal diubah Kepala Produksi')->exists());
        $this->assertTrue(AuditEvent::where('subject_type', 'work')->where('subject_id', $workA->id)->where('action', 'Jadwal SPK diubah (reschedule)')->exists());

        // Schedule UI renders cleanly with running warning
        $this->actingAs($this->users['production'])
            ->get(route('schedule.index'))
            ->assertOk()
            ->assertSee('Ubah')
            ->assertSee('Peringatan dampak SPK berjalan');
    }
}

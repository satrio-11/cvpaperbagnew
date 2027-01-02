<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\MaterialDelivery;
use App\Models\MaterialTransfer;
use App\Models\ProductionRequest;
use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use App\Models\Stage;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Ledger;
use App\Services\MaterialDeliveryService;
use App\Services\Production;
use App\Services\Scheduling;
use App\Services\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CollectiveMaterialDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private array $users = [];
    private ScheduleResource $resource;
    private Item $productPaperbag;
    private Item $productBox;
    private Item $kraft;
    private Item $glue;
    private Item $ink;
    private Item $rope;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        foreach (['production', 'operator', 'warehouse', 'clerk', 'sales', 'accounting'] as $role) {
            $this->users[$role] = User::create([
                'name' => ucfirst($role).' Test',
                'email' => $role.'_col@paperbag.test',
                'password' => Hash::make('secret123'),
                'role' => $role,
                'active' => true,
            ]);
        }
        $this->users['operator2'] = User::create([
            'name' => 'Operator Dua',
            'email' => 'operator2_col@paperbag.test',
            'password' => Hash::make('secret123'),
            'role' => 'operator',
            'active' => true,
        ]);
        $this->users['clerk2'] = User::create([
            'name' => 'Petugas Dua',
            'email' => 'clerk2_col@paperbag.test',
            'password' => Hash::make('secret123'),
            'role' => 'clerk',
            'active' => true,
        ]);

        // Working days: Mon-Sat (ISO 1..6), Sunday (7) off.
        $this->resource = ScheduleResource::create([
            'name' => 'Lini Produksi Kolektif',
            'daily_capacity' => 1000,
            'overtime_limit' => 200,
            'work_days' => [1, 2, 3, 4, 5, 6],
            'notes' => 'Lini uji pengiriman kolektif.',
            'active' => true,
        ]);

        $this->productPaperbag = Item::create([
            'kind' => 'product',
            'name' => 'Tas Kraft Kolektif',
            'code' => 'PRD-COL-PB',
            'unit' => 'pcs',
            'stock' => 0,
            'reserved' => 0,
        ]);
        $this->productBox = Item::create([
            'kind' => 'product',
            'name' => 'Box Kemasan Kolektif',
            'code' => 'PRD-COL-BX',
            'unit' => 'pcs',
            'stock' => 0,
            'reserved' => 0,
        ]);

        $this->kraft = Item::create(['kind' => 'material', 'name' => 'Kertas Kraft 150 gsm', 'code' => 'BB-KRF', 'unit' => 'lembar', 'stock' => 0, 'reserved' => 0]);
        $this->glue = Item::create(['kind' => 'material', 'name' => 'Lem Paperbag', 'code' => 'BB-LEM', 'unit' => 'kg', 'stock' => 0, 'reserved' => 0]);
        $this->ink = Item::create(['kind' => 'material', 'name' => 'Tinta Hitam', 'code' => 'BB-TNT', 'unit' => 'liter', 'stock' => 0, 'reserved' => 0]);
        $this->rope = Item::create(['kind' => 'material', 'name' => 'Tali Kertas Pilin', 'code' => 'BB-TAL', 'unit' => 'meter', 'stock' => 0, 'reserved' => 0]);
    }

    private function token(): string
    {
        return (string) Str::uuid();
    }

    private function nextWorkingDate(int $offsetWorkingDays = 0): Carbon
    {
        $cursor = MaterialDeliveryService::nextWorkingDay(today());
        for ($i = 0; $i < $offsetWorkingDays; $i++) {
            $cursor = MaterialDeliveryService::nextWorkingDay($cursor->copy()->addDay());
        }

        return $cursor;
    }

    private function nextSunday(): Carbon
    {
        $cursor = today()->copy();
        while ($cursor->dayOfWeekIso !== 7) {
            $cursor->addDay();
        }

        return $cursor;
    }

    private function seedStock(Item $item, float $qty): void
    {
        DB::transaction(function () use ($item, $qty) {
            $locked = Item::lockForUpdate()->findOrFail($item->id);
            Ledger::move($this->users['clerk'], $locked, $qty, 'Saldo awal pengujian', 'OPN-COL', $this->token());
        });
        $item->refresh();
    }

    private function createSpk(array $materials, ?User $operator = null, ?Item $product = null, int $qty = 100): WorkOrder
    {
        $product ??= $this->productPaperbag;
        $operator ??= $this->users['operator'];

        $reqId = (new Warehouse($this->users['warehouse']))->restock($product, $qty, 'Kebutuhan uji pengiriman kolektif', $this->token());
        $need = ProductionRequest::findOrFail($reqId);

        $start = $this->nextWorkingDate(1);
        $end = $this->nextWorkingDate(2);

        $workId = (new Production($this->users['production']))->issue($need, [
            'quantity' => $qty,
            'operator_id' => $operator->id,
            'start_date' => $start->toDateString(),
            'due_date' => $end->toDateString(),
            'schedule_resource_id' => $this->resource->id,
            'priority' => 'normal',
            'quality_standard' => 'Sesuai standar.',
            'materials' => $materials,
            'stages' => Stage::QC_CHECKPOINTS,
        ], $this->token());

        return WorkOrder::with(['materials.item', 'stages', 'scheduleSlot'])->findOrFail($workId);
    }

    public function test_single_spk_multiple_materials_collective_delivery(): void
    {
        $this->seedStock($this->kraft, 200);
        $this->seedStock($this->glue, 10);
        $this->seedStock($this->rope, 300);

        $work = $this->createSpk([
            ['item_id' => $this->kraft->id, 'quantity' => 105],
            ['item_id' => $this->glue->id, 'quantity' => 2.5],
            ['item_id' => $this->rope->id, 'quantity' => 85],
        ]);

        $deliveryDate = $this->nextWorkingDate(0)->toDateString();

        // Kepala Gudang schedules delivery -> physical stock NOT reduced yet
        $this->actingAs($this->users['warehouse'])
            ->post(route('warehouse.deliveries.schedule'), [
                'operation_token' => $this->token(),
                'scheduled_date' => $deliveryDate,
                'scheduled_time' => '08:30',
                'assigned_to' => $this->users['clerk']->id,
                'work_order_ids' => [$work->id],
                'notes' => 'Siapkan untuk shift pagi.',
            ])
            ->assertRedirect();

        $delivery = MaterialDelivery::with('items')->sole();
        $this->assertSame('scheduled', $delivery->status_code);
        $this->assertEquals(200, $this->kraft->fresh()->stock);
        $this->assertEquals(10, $this->glue->fresh()->stock);
        $this->assertEquals(300, $this->rope->fresh()->stock);

        // Production head & assigned operator can see scheduled collective delivery on /serah-terima-bahan;
        // scheduled (not yet dispatched) shows "Lihat detail", NEVER "Terima bahan"
        $this->actingAs($this->users['production'])->get(route('transfers.index'))->assertOk()->assertSee($delivery->number)->assertSee('Terjadwal')->assertSee('Lihat detail')->assertDontSee('Terima bahan');
        $this->actingAs($this->users['operator'])->get(route('transfers.index'))->assertOk()->assertSee($delivery->number)->assertSee('Lihat detail')->assertDontSee('Terima bahan');
        $this->actingAs($this->users['operator2'])->get(route('transfers.index'))->assertOk()->assertDontSee($delivery->number);

        // Scheduled delivery CANNOT be confirmed by operator before Gudang dispatches
        $this->actingAs($this->users['operator'])
            ->post(route('transfers.delivery.receive', $delivery), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'lines' => [['line_id' => 1, 'quantity' => 10]],
            ])
            ->assertSessionHasErrors('operation');

        // Clerk opens delivery & confirms dispatch in 1 action with 1 shared proof -> stock reduces once & 1 STB created
        $dispatchPayload = $delivery->items->values()->map(fn ($di) => [
            'delivery_item_id' => $di->id,
            'quantity' => (float) $di->planned_quantity,
        ])->all();

        $this->actingAs($this->users['clerk'])
            ->post(route('warehouse.deliveries.dispatch', $delivery), [
                'operation_token' => $this->token(),
                'lines' => $dispatchPayload,
                'use_sample_proof' => '1',
                'notes' => 'Dikirim lengkap 3 bahan.',
            ])
            ->assertRedirect(route('warehouse.deliveries.show', $delivery));

        $delivery->refresh();
        $this->assertNotNull($delivery->dispatched_at);
        $this->assertNotNull($delivery->bukti_keluar_path);
        Storage::disk('local')->assertExists($delivery->bukti_keluar_path);
        $this->assertSame('in_delivery', $delivery->status_code);
        $this->assertSame('materials', $work->fresh()->status); // NOT ready until operator confirms receipt!

        $this->assertEquals(95, $this->kraft->fresh()->stock);
        $this->assertEquals(7.5, $this->glue->fresh()->stock);
        $this->assertEquals(215, $this->rope->fresh()->stock);

        $stb = MaterialTransfer::where('material_delivery_id', $delivery->id)->sole();
        $receivePayload = $stb->lines->values()->map(fn ($l) => [
            'line_id' => $l->id,
            'quantity' => (float) $l->quantity,
        ])->all();

        // After dispatch: Operator sees "Terima bahan" on Pekerjaan saya & /serah-terima-bahan; Kepala Produksi sees only "Lihat detail"
        $this->actingAs($this->users['production'])->get(route('transfers.index'))->assertOk()->assertSee('Lihat detail')->assertDontSee('Terima bahan');
        // Surat bahan dari jadwal tidak diulang di daftar; nomornya dibuka lewat detail kiriman.
        $this->actingAs($this->users['production'])->get(route('transfers.index'))->assertOk()->assertDontSee($stb->number)->assertDontSee('Surat bahan');
        $this->actingAs($this->users['production'])->get(route('transfers.delivery', $delivery))->assertOk()->assertSee($stb->number);
        $this->actingAs($this->users['operator'])->get(route('production.index'))->assertOk()->assertSee('Terima bahan');
        $this->actingAs($this->users['operator'])->get(route('transfers.index'))->assertOk()->assertSee('Terima bahan');

        // Operator confirms all 3 materials in one click WITHOUT deducting stock again
        $this->actingAs($this->users['operator'])
            ->post(route('transfers.delivery.receive', $delivery), [
                'operation_token' => $this->token(),
                'lines' => $receivePayload,
                'use_sample_proof' => '1',
            ])
            ->assertRedirect(route('transfers.delivery', $delivery));

        $this->assertSame('completed', $delivery->fresh()->status_code);
        $this->assertSame('ready', $work->fresh()->status);
        $this->assertEquals(95, $this->kraft->fresh()->stock);
        $this->assertEquals(7.5, $this->glue->fresh()->stock);
        $this->assertEquals(215, $this->rope->fresh()->stock);
    }

    public function test_multiple_spks_shared_materials_combined_picking_list_and_per_spk_stb_isolation(): void
    {
        $this->seedStock($this->kraft, 500);
        $this->seedStock($this->glue, 20);
        $this->seedStock($this->ink, 10);
        $this->seedStock($this->rope, 600);

        $spk1 = $this->createSpk([
            ['item_id' => $this->kraft->id, 'quantity' => 120],
            ['item_id' => $this->glue->id, 'quantity' => 1.5],
            ['item_id' => $this->ink->id, 'quantity' => 2.25],
        ], $this->users['operator'], $this->productBox);

        $spk2 = $this->createSpk([
            ['item_id' => $this->kraft->id, 'quantity' => 80],
            ['item_id' => $this->glue->id, 'quantity' => 0.75],
            ['item_id' => $this->rope->id, 'quantity' => 150],
        ], $this->users['operator'], $this->productPaperbag);

        $deliveryDate = $this->nextWorkingDate(0)->toDateString();

        $this->actingAs($this->users['warehouse'])
            ->post(route('warehouse.deliveries.schedule'), [
                'operation_token' => $this->token(),
                'scheduled_date' => $deliveryDate,
                'scheduled_time' => '09:00',
                'assigned_to' => $this->users['clerk']->id,
                'work_order_ids' => [$spk1->id, $spk2->id],
            ])
            ->assertRedirect();

        $delivery = MaterialDelivery::with(['items.requirement.item', 'items.workOrder'])->sole();
        $this->assertSame(2, $delivery->spk_count);
        $this->assertSame(4, $delivery->material_kind_count); // Kraft, Glue, Ink, Rope

        // Delivery page shows per-SPK breakdown concisely, never summing mixed units
        $this->actingAs($this->users['clerk'])
            ->get(route('warehouse.deliveries.show', $delivery))
            ->assertOk()
            ->assertSee('2 SPK')
            ->assertSee('4 jenis bahan')
            ->assertSee('120 lembar')
            ->assertSee('80 lembar')
            ->assertSee('1,5 kg')
            ->assertSee('0,75 kg');

        // Collective printable document uses CV Paperbag Abadi letterhead and leaves actual receiver blank before receipt
        $this->actingAs($this->users['warehouse'])
            ->get(route('documents.show', ['material-delivery', $delivery->id]))
            ->assertOk()
            ->assertSee('Pengiriman bahan kolektif')
            ->assertSee($this->users['clerk']->name)
            ->assertDontSee($this->users['operator']->name)
            ->assertSee($spk1->number)
            ->assertSee($spk2->number)
            ->assertSee('200')
            ->assertSee('2,25');

        $dispatchPayload = $delivery->items->values()->map(fn ($di) => [
            'delivery_item_id' => $di->id,
            'quantity' => (float) $di->planned_quantity,
        ])->all();

        $this->actingAs($this->users['clerk'])
            ->post(route('warehouse.deliveries.dispatch', $delivery), [
                'operation_token' => $this->token(),
                'lines' => $dispatchPayload,
                'bukti_keluar' => UploadedFile::fake()->image('kirim-kolektif.png', 200, 200),
            ])
            ->assertRedirect();

        // Separate STB header preserved per SPK
        $stbs = MaterialTransfer::where('material_delivery_id', $delivery->id)->get()->keyBy('work_order_id');
        $this->assertCount(2, $stbs);
        $this->assertSame(3, $stbs[$spk1->id]->lines()->count());
        $this->assertSame(3, $stbs[$spk2->id]->lines()->count());
        $this->assertEquals(300, $this->kraft->fresh()->stock); // 500 - (120+80)
        $this->assertEquals(17.75, $this->glue->fresh()->stock); // 20 - (1.5+0.75)
    }

    public function test_working_day_rule_and_multiple_deliveries_on_same_day(): void
    {
        $this->seedStock($this->kraft, 500);
        $spk1 = $this->createSpk([['item_id' => $this->kraft->id, 'quantity' => 50]]);
        $spk2 = $this->createSpk([['item_id' => $this->kraft->id, 'quantity' => 50]]);
        $spk3 = $this->createSpk([['item_id' => $this->kraft->id, 'quantity' => 50]]);

        $sunday = $this->nextSunday()->toDateString();
        $workDay = $this->nextWorkingDate(0)->toDateString();

        // Non-working day rejected
        $this->actingAs($this->users['warehouse'])
            ->post(route('warehouse.deliveries.schedule'), [
                'operation_token' => $this->token(),
                'scheduled_date' => $sunday,
                'scheduled_time' => '08:00',
                'assigned_to' => $this->users['clerk']->id,
                'work_order_ids' => [$spk1->id],
            ])
            ->assertSessionHasErrors('operation');

        $schedule = fn (string $time, array $works, ?string $notes = null) => $this->actingAs($this->users['warehouse'])
            ->post(route('warehouse.deliveries.schedule'), [
                'operation_token' => $this->token(),
                'scheduled_date' => $workDay,
                'scheduled_time' => $time,
                'assigned_to' => $this->users['clerk']->id,
                'work_order_ids' => collect($works)->pluck('id')->all(),
                'notes' => $notes,
            ]);
        $needs = route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan', 'sub' => 'kebutuhan']);

        $schedule('08:00', [$spk1])->assertSessionHasNoErrors();

        // SPK yang seluruh bahannya sudah dijadwalkan pindah dari Kebutuhan ke Pengiriman.
        $this->get($needs)->assertOk()
            ->assertDontSee('dialog-spk-detail-'.$spk1->id.'"', false)
            ->assertSee('dialog-spk-detail-'.$spk2->id.'"', false)
            ->assertSee('Buat jadwal kirim')->assertDontSee('mendesak (pada tanggal');
        foreach (['pengiriman', 'riwayat'] as $sub) {
            $this->get(route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan', 'sub' => $sub]))->assertOk()->assertDontSee('Buat jadwal kirim');
        }

        // Jadwal kedua pada hari yang sama cukup memakai catatan, tanpa tanda mendesak.
        $schedule('14:00', [$spk2, $spk3], 'Bahan ditunggu Operator.')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('pengiriman_bahan', 2);
        $this->assertDatabaseHas('pengiriman_bahan', ['scheduled_time' => '14:00', 'notes' => 'Bahan ditunggu Operator.', 'is_additional' => false]);
        $this->get($needs)->assertOk()->assertSee('Tidak ada bahan yang perlu dijadwalkan');

        // Jadwal dibatalkan: kebutuhannya kembali tampil.
        $this->post(route('warehouse.deliveries.cancel', MaterialDelivery::orderBy('id')->firstOrFail()), [
            'operation_token' => $this->token(), 'reason' => 'Jadwal diganti.',
        ])->assertSessionHasNoErrors();
        $this->get($needs)->assertOk()->assertSee('dialog-spk-detail-'.$spk1->id.'"', false);
    }

    public function test_incomplete_materials_partial_scheduling_no_double_allocation_and_schedule_change(): void
    {
        $this->seedStock($this->kraft, 80); // SPK1 needs 60, SPK2 needs 50 (only 20 left after SPK1 scheduled!)
        $spk1 = $this->createSpk([['item_id' => $this->kraft->id, 'quantity' => 60]]);
        $spk2 = $this->createSpk([['item_id' => $this->kraft->id, 'quantity' => 50]]);

        $workDay = $this->nextWorkingDate(0)->toDateString();

        // Schedule SPK1 (commits 60 kraft without deducting stock yet)
        $this->actingAs($this->users['warehouse'])
            ->post(route('warehouse.deliveries.schedule'), [
                'operation_token' => $this->token(),
                'scheduled_date' => $workDay,
                'scheduled_time' => '08:00',
                'assigned_to' => $this->users['clerk']->id,
                'work_order_ids' => [$spk1->id],
            ])
            ->assertRedirect();

        $deliv1 = MaterialDelivery::firstOrFail();

        // Trying to schedule SPK2 in full without allow_partial fails because only 20 free stock remains (60 committed to deliv1!)
        $this->actingAs($this->users['warehouse'])
            ->post(route('warehouse.deliveries.schedule'), [
                'operation_token' => $this->token(),
                'scheduled_date' => $this->nextWorkingDate(1)->toDateString(),
                'scheduled_time' => '08:00',
                'assigned_to' => $this->users['clerk']->id,
                'work_order_ids' => [$spk2->id],
            ])
            ->assertSessionHasErrors('operation');

        // With allow_partial=1, schedules available 20 lembar!
        $this->actingAs($this->users['warehouse'])
            ->post(route('warehouse.deliveries.schedule'), [
                'operation_token' => $this->token(),
                'scheduled_date' => $this->nextWorkingDate(1)->toDateString(),
                'scheduled_time' => '08:00',
                'assigned_to' => $this->users['clerk']->id,
                'work_order_ids' => [$spk2->id],
                'allow_partial' => '1',
            ])
            ->assertRedirect();

        $deliv2 = MaterialDelivery::where('id', '!=', $deliv1->id)->firstOrFail();
        $this->assertSame(20.0, (float) $deliv2->items()->sole()->planned_quantity);

        // Reschedule deliv1 to working day +2 & Clerk 2 before dispatch
        $newDate = $this->nextWorkingDate(2)->toDateString();
        $this->actingAs($this->users['warehouse'])
            ->post(route('warehouse.deliveries.reschedule', $deliv1), [
                'operation_token' => $this->token(),
                'scheduled_date' => $newDate,
                'scheduled_time' => '10:00',
                'assigned_to' => $this->users['clerk2']->id,
                'notes' => 'Digeser ke kloter berikutnya.',
            ])
            ->assertRedirect();

        $deliv1->refresh();
        $this->assertSame($newDate, $deliv1->scheduled_date->toDateString());
        $this->assertSame($this->users['clerk2']->id, $deliv1->assigned_to);

        // Production schedule change updates SPK material_due_date cleanly
        $slot = ScheduleSlot::where('work_order_id', $spk1->id)->firstOrFail();
        (new Scheduling($this->users['production']))->reschedule($slot, [
            'schedule_resource_id' => $this->resource->id,
            'start_date' => $this->nextWorkingDate(2)->toDateString(),
            'end_date' => $this->nextWorkingDate(3)->toDateString(),
            'material_due_date' => $this->nextWorkingDate(1)->toDateString(),
            'reason' => 'Penyesuaian lini.',
        ], $this->token());

        // Cancel deliv2 -> frees its 20 planned_quantity commitment immediately
        $this->actingAs($this->users['warehouse'])
            ->post(route('warehouse.deliveries.cancel', $deliv2), [
                'operation_token' => $this->token(),
                'reason' => 'Menunggu bahan masuk agar kirim lengkap sekaligus.',
            ])
            ->assertRedirect();

        $this->assertSame('cancelled', $deliv2->fresh()->status_code);
        $this->assertSame(60.0, MaterialDeliveryService::scheduledReservedByItem()->get($this->kraft->id));
    }

    public function test_multi_operator_isolation_and_transit_discrepancy(): void
    {
        $this->seedStock($this->kraft, 200);
        $spkOp1 = $this->createSpk([['item_id' => $this->kraft->id, 'quantity' => 50]], $this->users['operator']);
        $spkOp2 = $this->createSpk([['item_id' => $this->kraft->id, 'quantity' => 40]], $this->users['operator2']);

        $this->actingAs($this->users['warehouse'])
            ->post(route('warehouse.deliveries.schedule'), [
                'operation_token' => $this->token(),
                'scheduled_date' => $this->nextWorkingDate(0)->toDateString(),
                'scheduled_time' => '08:00',
                'assigned_to' => $this->users['clerk']->id,
                'work_order_ids' => [$spkOp1->id, $spkOp2->id],
            ])
            ->assertRedirect();

        $delivery = MaterialDelivery::with('items')->sole();
        $dispatchPayload = $delivery->items->values()->map(fn ($di) => [
            'delivery_item_id' => $di->id,
            'quantity' => (float) $di->planned_quantity,
        ])->all();

        $this->actingAs($this->users['clerk'])
            ->post(route('warehouse.deliveries.dispatch', $delivery), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'lines' => $dispatchPayload,
            ])
            ->assertRedirect();

        $stb1 = MaterialTransfer::where('work_order_id', $spkOp1->id)->sole();
        $stb2 = MaterialTransfer::where('work_order_id', $spkOp2->id)->sole();
        $lineOp1 = $stb1->lines()->sole();
        $lineOp2 = $stb2->lines()->sole();

        // Operator 1 cannot confirm Operator 2's line
        $this->actingAs($this->users['operator'])
            ->post(route('transfers.delivery.receive', $delivery), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'lines' => [['line_id' => $lineOp2->id, 'quantity' => 40]],
            ])
            ->assertSessionHasErrors('operation');

        // Operator 1 reports shortfall without notes -> rejected
        $this->actingAs($this->users['operator'])
            ->post(route('transfers.delivery.receive', $delivery), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'lines' => [['line_id' => $lineOp1->id, 'quantity' => 45]],
            ])
            ->assertSessionHasErrors('operation');

        // Operator 1 confirms 45 of 50 with reason -> SPK1 stays 'materials', delivery becomes 'partial'
        $this->actingAs($this->users['operator'])
            ->post(route('transfers.delivery.receive', $delivery), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'lines' => [['line_id' => $lineOp1->id, 'quantity' => 45]],
                'notes' => '5 lembar rusak terkena air saat diantarkan.',
            ])
            ->assertRedirect();

        $this->assertSame('partial', $delivery->fresh()->status_code);
        $this->assertSame('materials', $spkOp1->fresh()->status);

        // Operator 2 confirms their own SPK2 completely -> SPK2 becomes 'ready' independently
        $this->actingAs($this->users['operator2'])
            ->post(route('transfers.delivery.receive', $delivery), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'lines' => [['line_id' => $lineOp2->id, 'quantity' => 40]],
            ])
            ->assertRedirect();

        $this->assertSame('ready', $spkOp2->fresh()->status);
        $this->assertEquals(110, $this->kraft->fresh()->stock); // Still 200 - 90; receipts never change stock!
    }

    public function test_heads_monitor_delivery_flow_while_workers_execute_it(): void
    {
        $this->seedStock($this->kraft, 200);
        $work = $this->createSpk([['item_id' => $this->kraft->id, 'quantity' => 50]]);
        $this->actingAs($this->users['warehouse'])->post(route('warehouse.deliveries.schedule'), [
            'operation_token' => $this->token(),
            'scheduled_date' => $this->nextWorkingDate(0)->toDateString(),
            'scheduled_time' => '10:00',
            'assigned_to' => $this->users['clerk']->id,
            'work_order_ids' => [$work->id],
        ])->assertSessionHasNoErrors();
        $delivery = MaterialDelivery::with('items')->sole();
        $gudang = route('warehouse.deliveries.show', $delivery);
        $produksi = route('transfers.delivery', $delivery);
        $send = ['use_sample_proof' => '1', 'operation_token' => $this->token(), 'lines' => [['delivery_item_id' => $delivery->items->sole()->id, 'quantity' => 50]]];

        // Terjadwal: Kepala memantau, hanya petugas yang ditugaskan punya tugas mengirim.
        $this->actingAs($this->users['warehouse'])->get($gudang)->assertOk()->assertSee('Pantauan')
            ->assertSee('Perlu dikirim')->assertSee('Operator Test')->assertDontSee('Tugas Anda')->assertDontSee('Konfirmasi pengiriman');
        $this->post(route('warehouse.deliveries.dispatch', $delivery), $send)->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertSee('Pantauan Petugas Gudang')->assertSee('Perlu mengirim')
            ->assertSee('Tidak ada kiriman')->assertSee('Pengiriman kolektif bahan dijadwalkan');
        $this->actingAs($this->users['clerk2'])->get($gudang)->assertOk()->assertSee('Tidak ada tugas')->assertDontSee('Tugas Anda');
        $this->actingAs($this->users['clerk'])->get(route('dashboard'))->assertOk()->assertDontSee('Pantauan Petugas Gudang');
        $this->get($gudang)->assertOk()->assertSee('Tugas Anda')->assertSee('Konfirmasi pengiriman');
        $this->post(route('warehouse.deliveries.dispatch', $delivery), $send)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('notifikasi_antardivisi', ['user_id' => $this->users['warehouse']->id, 'event_key' => 'stb_dispatched']);

        // Terkirim: Kepala Produksi memantau, hanya Operator SPK yang menerima.
        $line = MaterialTransfer::where('material_delivery_id', $delivery->id)->sole()->lines->sole();
        $receive = ['use_sample_proof' => '1', 'operation_token' => $this->token(), 'lines' => [['line_id' => $line->id, 'quantity' => 50]]];
        $this->actingAs($this->users['production'])->get($produksi)->assertOk()->assertSee('Pantauan')
            ->assertSee('Perlu diterima')->assertSee('Clerk Test')->assertDontSee('Konfirmasi penerimaan');
        $this->post(route('transfers.delivery.receive', $delivery), $receive)->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertSee('Pantauan Operator Produksi')->assertSee('Perlu menerima bahan');
        $this->actingAs($this->users['operator'])->get($produksi)->assertOk()->assertSee('Tugas Anda')->assertSee('Konfirmasi penerimaan');
        $this->post(route('transfers.delivery.receive', $delivery), $receive)->assertSessionHasNoErrors();

        $this->get($produksi)->assertOk()->assertSee('Bagian Anda pada pengiriman ini sudah selesai.');
        $this->assertDatabaseHas('notifikasi_antardivisi', ['user_id' => $this->users['warehouse']->id, 'event_key' => 'delivery_received']);
        $this->actingAs($this->users['warehouse'])->get($gudang)->assertOk()->assertSee('1 dari 1 SPK siap');
    }

    public function test_head_can_simulate_dispatch_only_in_demo_mode(): void
    {
        $this->seedStock($this->kraft, 200);
        $work = $this->createSpk([['item_id' => $this->kraft->id, 'quantity' => 50]]);
        $this->actingAs($this->users['warehouse'])->post(route('warehouse.deliveries.schedule'), [
            'operation_token' => $this->token(),
            'scheduled_date' => $this->nextWorkingDate(0)->toDateString(),
            'scheduled_time' => '10:00',
            'assigned_to' => $this->users['clerk']->id,
            'work_order_ids' => [$work->id],
        ])->assertSessionHasNoErrors();
        $delivery = MaterialDelivery::sole();
        $show = route('warehouse.deliveries.show', $delivery);
        $simulate = route('warehouse.deliveries.simulate-dispatch', $delivery);

        config(['app.demo_mode' => false, 'app.expo_quick_login' => false]);
        $this->get($show)->assertOk()->assertDontSee('Simulasi kirim sekarang');
        $this->post($simulate, ['operation_token' => $this->token()])->assertForbidden();

        config(['app.demo_mode' => true]);
        foreach (['clerk', 'production', 'operator'] as $role) {
            $this->actingAs($this->users[$role])->post($simulate, ['operation_token' => $this->token()])->assertForbidden();
        }
        $this->assertNull($delivery->fresh()->dispatched_at);

        $this->actingAs($this->users['warehouse'])->get($show)->assertOk()->assertSee('Simulasi kirim sekarang');
        $this->post($simulate, ['operation_token' => $this->token()])->assertRedirect($show)->assertSessionHas('success');
        $delivery->refresh();
        $this->assertSame($this->users['clerk']->id, (int) $delivery->dispatched_by);
        $this->assertStringContainsString('Simulasi demo oleh Warehouse Test', $delivery->notes);
        $this->assertDatabaseHas('jejak_audit', ['action' => 'Simulasi kirim dijalankan', 'user_id' => $this->users['warehouse']->id]);
        Storage::disk('local')->assertExists($delivery->bukti_keluar_path);
        $this->assertEquals(150, $this->kraft->fresh()->stock);

        // Tidak dapat dikirim dua kali.
        $this->get($show)->assertOk()->assertDontSee('Simulasi kirim sekarang');
        $this->post($simulate, ['operation_token' => $this->token()])->assertSessionHasErrors('operation');
        $this->assertEquals(150, $this->kraft->fresh()->stock);
    }

    public function test_rbac_guards_and_duplicate_dispatch_prevention(): void
    {
        $this->seedStock($this->kraft, 200);
        $spk = $this->createSpk([['item_id' => $this->kraft->id, 'quantity' => 50]]);

        $schedulePayload = [
            'operation_token' => $this->token(),
            'scheduled_date' => $this->nextWorkingDate(0)->toDateString(),
            'scheduled_time' => '08:00',
            'assigned_to' => $this->users['clerk']->id,
            'work_order_ids' => [$spk->id],
        ];

        // Only warehouse head can schedule
        foreach (['clerk', 'production', 'operator', 'sales'] as $role) {
            $this->actingAs($this->users[$role])
                ->post(route('warehouse.deliveries.schedule'), $schedulePayload)
                ->assertForbidden();
        }

        $this->actingAs($this->users['warehouse'])
            ->post(route('warehouse.deliveries.schedule'), $schedulePayload)
            ->assertRedirect();

        $delivery = MaterialDelivery::with('items')->sole();
        $dispatchPayload = [
            'use_sample_proof' => '1', 'operation_token' => $this->token(),
            'lines' => $delivery->items->map(fn ($di) => ['delivery_item_id' => $di->id, 'quantity' => (float) $di->planned_quantity])->all(),
        ];

        // Warehouse head, production, operator CANNOT dispatch
        foreach (['warehouse', 'production', 'operator'] as $role) {
            $this->actingAs($this->users[$role])
                ->post(route('warehouse.deliveries.dispatch', $delivery), $dispatchPayload)
                ->assertForbidden();
        }

        // Unassigned clerk2 CANNOT dispatch clerk1's delivery
        $this->actingAs($this->users['clerk2'])
            ->post(route('warehouse.deliveries.dispatch', $delivery), $dispatchPayload)
            ->assertSessionHasErrors('operation');

        // Assigned clerk dispatches ONCE -> stock goes 200 -> 150
        $this->actingAs($this->users['clerk'])
            ->post(route('warehouse.deliveries.dispatch', $delivery), $dispatchPayload)
            ->assertRedirect();
        $this->assertEquals(150, $this->kraft->fresh()->stock);

        // Duplicate dispatch with new token rejected -> stock stays 150
        $this->actingAs($this->users['clerk'])
            ->post(route('warehouse.deliveries.dispatch', $delivery), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'lines' => $dispatchPayload['lines'],
            ])
            ->assertSessionHasErrors('operation');
        $this->assertEquals(150, $this->kraft->fresh()->stock);

        // Warehouse head, clerk, and production head CANNOT confirm operator receipt
        $stb = MaterialTransfer::where('material_delivery_id', $delivery->id)->sole();
        $recPayload = [
            'use_sample_proof' => '1', 'operation_token' => $this->token(),
            'lines' => [['line_id' => $stb->lines()->sole()->id, 'quantity' => 50]],
        ];
        foreach (['warehouse', 'clerk', 'production'] as $role) {
            $this->actingAs($this->users[$role])
                ->post(route('transfers.delivery.receive', $delivery), $recPayload)
                ->assertForbidden();
        }

        // Strict bidirectional isolation: Gudang cannot access Produksi & Produksi cannot access ANY /gudang URL
        foreach (['warehouse', 'clerk'] as $whRole) {
            $this->actingAs($this->users[$whRole])->get(route('production.index'))->assertForbidden();
            $this->actingAs($this->users[$whRole])->get(route('production.show', $spk))->assertForbidden();
            $this->actingAs($this->users[$whRole])->get(route('schedule.index'))->assertForbidden();
            $this->actingAs($this->users[$whRole])->get(route('quality.index'))->assertForbidden();
        }
        foreach (['production', 'operator'] as $prodRole) {
            $this->actingAs($this->users[$prodRole])->get(route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan']))->assertForbidden();
            $this->actingAs($this->users[$prodRole])->get(route('inventory.index'))->assertForbidden();
            $this->actingAs($this->users[$prodRole])->get(route('purchases.index'))->assertForbidden();
            $this->actingAs($this->users[$prodRole])->get(route('warehouse.deliveries.show', $delivery))->assertForbidden();
            $this->actingAs($this->users[$prodRole])->get(route('transfers.delivery', $delivery))->assertOk()->assertDontSee('Daftar pengambilan fisik gabungan');
        }
        $this->actingAs($this->users['warehouse'])
            ->get(route('warehouse.deliveries.show', $delivery))
            ->assertOk()
            ->assertDontSee(route('production.show', $spk), false);

        // Pelanggan tab on Barang keluar remains untouched and accessible
        $this->actingAs($this->users['warehouse'])
            ->get(route('warehouse.tasks', ['group' => 'out', 'tab' => 'pelanggan']))
            ->assertOk()
            ->assertSee('Penyerahan pesanan pelanggan');

        // No double ledger deduction entries exist
        $this->assertSame(1, StockMovement::where('item_id', $this->kraft->id)->where('quantity', '<', 0)->count());
    }
}

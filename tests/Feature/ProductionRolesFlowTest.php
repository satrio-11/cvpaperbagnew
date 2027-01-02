<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\InterdivisionNotification;
use App\Models\Order;
use App\Models\ProductionDailyLog;
use App\Models\ProductionLogAllocation;
use App\Models\ProductionRequest;
use App\Models\ScheduleAllocation;
use App\Models\ScheduleResource;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\DailyCapacity;
use App\Services\Ledger;
use App\Services\MaterialHandover;
use App\Services\Production;
use App\Services\Sales;
use App\Services\Warehouse;
use App\Support\Access;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductionRolesFlowTest extends TestCase
{
    use RefreshDatabase;

    private array $users = [];
    private ScheduleResource $line;
    private Item $material;
    private Item $paperbag;
    private Item $box;
    private Item $spunbond;
    private Customer $customer;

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

        $this->line = ScheduleResource::where('active', true)->orderBy('id')->first()
            ?? ScheduleResource::create(['name' => 'Lini Utama']);
        $this->line->update([
            'name' => 'Lini Utama',
            'daily_capacity' => 1000,
            'overtime_limit' => 200,
            'work_days' => [1, 2, 3, 4, 5, 6],
            'category_capacities' => ['paperbag' => 1000, 'box' => 500, 'spunbond' => 800],
        ]);

        $this->customer = Customer::create(['name' => 'PT Klien Peran', 'address' => 'Jl. Industri No. 10']);
        $this->material = Item::create(['code' => 'BB-ROLE-01', 'name' => 'Kertas Kraft 150 gsm', 'kind' => 'material', 'unit' => 'lembar']);
        $this->paperbag = Item::create(['code' => 'PRD-ROLE-PB', 'name' => 'Paperbag Kraft Custom', 'kind' => 'product', 'unit' => 'pcs', 'price' => 3500, 'active' => true]);
        $this->box = Item::create(['code' => 'PRD-ROLE-BX', 'name' => 'Kotak Kemasan Bakery', 'kind' => 'product', 'unit' => 'pcs', 'price' => 5500, 'active' => true]);
        $this->spunbond = Item::create(['code' => 'PRD-ROLE-SB', 'name' => 'Tas Kain Spunbond Promosi', 'kind' => 'product', 'unit' => 'pcs', 'price' => 4500, 'active' => true]);

        DB::transaction(function () {
            Ledger::move($this->users['warehouse'], $this->material, 50000, 'Saldo awal bahan uji', 'OPEN', 'open-role-mat');
        });

        Settings::put('custom_price', 3500);
        Settings::put('discount_percent', 0);
        Settings::put('deposit_percent', 50);
    }

    private function token(): string
    {
        return (string) Str::uuid();
    }

    private function nextMon(): Carbon
    {
        return today()->copy()->addWeek()->startOfWeek(Carbon::MONDAY);
    }

    private function confirmedCustomOrder(Item $product, int $qty, Carbon $due, array $spec = []): Order
    {
        $sales = new Sales($this->users['sales']);
        $orderId = $sales->create([
            'customer_id' => $this->customer->id,
            'type' => 'custom',
            'title' => $product->name.' Custom',
            'address' => 'Jl. Industri No. 10',
            'due_date' => $due->toDateString(),
            'delivery_method' => 'pickup',
            'shipping_fee' => 0,
            'produk_acuan_id' => $product->id,
            'quantity' => $qty,
            'unit_price' => (int) $product->price,
            'specification' => array_merge([
                'material' => 'Kraft cokelat',
                'grammage' => '150',
                'dimensions' => '25 x 10 x 30 cm',
                'print' => 'Sablon 1 warna',
                'handle' => 'Tali kertas pilin',
                'finishing' => 'Tanpa laminasi',
            ], $spec),
        ], $this->token());
        $order = Order::findOrFail($orderId);

        $sales->agreement($order, [
            'channel' => 'WhatsApp',
            'contact' => 'Pemilik Klien',
            'agreed_at' => now()->format('Y-m-d H:i:s'),
            'notes' => 'Disetujui untuk diproduksi.',
            'proof_path' => 'private/proofs/sample-proof.png',
        ], $this->token());

        $sales->payment($order->fresh(), [
            'amount' => $order->fresh()->confirmation_amount,
            'method' => 'transfer',
            'reference' => 'TRF-'.Str::upper(Str::random(5)),
            'paid_at' => now()->format('Y-m-d H:i:s'),
            'proof_path' => 'private/proofs/sample-dp.png',
        ], $this->token(), true);

        if ($order->fresh()->status !== 'confirmed') {
            $sales->confirm($order->fresh(), $this->token());
        }

        return $order->fresh(['lines.productionRequest']);
    }

    public function test_full_custom_cross_role_flow_unified_submit_auto_qc_and_clean_metrics(): void
    {
        $mon = $this->nextMon();
        $order = $this->confirmedCustomOrder($this->paperbag, 100, $mon->copy()->addDays(10));
        $req = $order->lines->first()->productionRequest;
        $this->assertNotNull($req);

        // 1. Kepala Produksi opens create SPK page: auto-recommended start + Ubah jadwal button
        $this->actingAs($this->users['production'])
            ->get(route('production.create', $req))
            ->assertOk()
            ->assertSee('Rekomendasi mulai')
            ->assertSee('Ubah jadwal');

        // Issue SPK via Production service (auto-schedules earliest valid slot & 3-day Custom minimum)
        $workId = (new Production($this->users['production']))->issue($req, [
            'quantity' => 100,
            'operator_id' => $this->users['operator']->id,
            'schedule_resource_id' => $this->line->id,
            'priority' => 'normal',
            'quality_standard' => 'Sesuai desain v1',
            'start_date' => $mon->toDateString(),
            'due_date' => $mon->copy()->addDays(2)->toDateString(),
            'materials' => [
                ['item_id' => $this->material->id, 'quantity' => 110],
            ],
        ], $this->token());
        $work = WorkOrder::findOrFail($workId);

        // 2. QC queue MUST NOT contain unsubmitted SPK
        $this->actingAs($this->users['qc'])
            ->get(route('quality.index'))
            ->assertOk()
            ->assertSee('Antrean QC kosong')
            ->assertDontSee($work->number);

        // 3. Petugas Gudang issues STB, Operator receives STB
        $wh = new Warehouse($this->users['clerk']);
        $wh->issueMaterial($work->materials->first(), 110, $this->token());
        $transfer = $work->fresh('materialTransfers.lines')->materialTransfers->first();
        (new MaterialHandover($this->users['operator']))->receive(
            $transfer->lines->first(),
            110,
            'Diterima operator.',
            $this->token()
        );

        $work = $work->fresh('stages');
        $stages = $work->stages->sortBy('position')->values();
        $stage1 = $stages[0]; // Potong (non-QC)

        // 4. Operator starts Stage #1 & submits with OPTIONAL empty notes -> auto creates daily log + allocation
        $this->actingAs($this->users['operator'])
            ->post(route('stages.action', [$stage1, 'start']), ['operation_token' => $this->token()])
            ->assertRedirect();
        $this->actingAs($this->users['operator'])
            ->post(route('stages.action', [$stage1, 'submit']), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'quantity' => 100,
                'notes' => '',
            ])
            ->assertRedirect();

        $logIds = ProductionDailyLog::where('stage_id', $stage1->id)->pluck('id');
        $this->assertCount(1, $logIds);
        $this->assertSame(100, (int) ProductionLogAllocation::whereIn('production_daily_log_id', $logIds)->sum('quantity'));
        $this->assertSame(100, (int) ScheduleAllocation::where('work_order_id', $work->id)->sum('completed_qty'));

        // Complete any remaining non-QC stages before the first QC checkpoint (e.g. Cetak)
        $firstQcIndex = $stages->search(fn ($s) => (bool) $s->requires_qc);
        $this->assertNotFalse($firstQcIndex);
        for ($idx = 1; $idx < $firstQcIndex; $idx++) {
            $nonQc = $stages[$idx];
            $this->actingAs($this->users['operator'])
                ->post(route('stages.action', [$nonQc, 'start']), ['operation_token' => $this->token()])
                ->assertRedirect();
            $this->actingAs($this->users['operator'])
                ->post(route('stages.action', [$nonQc, 'submit']), [
                    'use_sample_proof' => '1', 'operation_token' => $this->token(),
                    'quantity' => 100,
                ])
                ->assertRedirect();
        }

        // 5. Operator starts first QC stage (Finishing pelipat) & submits 100 pcs in one action
        $stage2 = $stages[$firstQcIndex];
        $this->actingAs($this->users['operator'])
            ->post(route('stages.action', [$stage2, 'start']), ['operation_token' => $this->token()])
            ->assertRedirect();
        $this->actingAs($this->users['operator'])
            ->post(route('stages.action', [$stage2, 'submit']), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'quantity' => 100,
            ])
            ->assertRedirect();

        $submission2 = $stage2->fresh('submissions')->submissions->first();
        $this->assertNotNull($submission2);

        // 6. Staf QC sees submission in queue, does partial inspect (60 checked, 10 failed -> auto 50 passed) + inline scrap proposal (4 pcs)
        $this->actingAs($this->users['qc'])
            ->get(route('quality.index'))
            ->assertOk()
            ->assertSee($work->number)
            ->assertSee('100 pcs belum diperiksa');

        config(['app.demo_mode' => true, 'app.expo_quick_login' => true]);

        $this->actingAs($this->users['qc'])
            ->post(route('quality.action', [$submission2, 'inspect']), [
                'operation_token' => $this->token(),
                'checked_qty' => 60,
                'failed' => 10,
                'defect' => 'Lipatan miring',
                'cause' => 'proses',
                'notes' => 'Perbaiki 6 pcs, 4 pcs usul rusak',
                'propose_scrap_qty' => 4,
                'scrap_reason' => 'Kertas sobek di sudut lipatan',
                'bukti_qc' => UploadedFile::fake()->image('qc-partial-1.png'),
                'from_queue' => 1,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('quality.index'));

        $submission2->refresh();
        $this->assertSame(50, (int) $submission2->passed);
        $this->assertSame(10, (int) $submission2->failed);
        $this->assertSame(4, (int) $submission2->scrap_proposed);

        // Verify QC sample proof endpoint returns PNG and attaches proof on inspect
        $this->actingAs($this->users['qc'])
            ->get(route('quality.sample-proof', $submission2).'?checked_qty=40&failed=0')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        // Partial second inspect: remaining 40 pcs all passed (failed=0, no defect fields required, with sample proof!)
        $this->actingAs($this->users['qc'])
            ->post(route('quality.action', [$submission2, 'inspect']), [
                'operation_token' => $this->token(),
                'checked_qty' => 40,
                'failed' => 0,
                'use_sample_proof' => 1,
                'from_queue' => 1,
            ])
            ->assertRedirect(route('quality.index'));

        $this->assertSame(90, (int) $submission2->fresh()->passed);
        $this->assertNotNull($submission2->fresh()->inspections()->latest('id')->first()->bukti_qc_path);

        // 7. Kepala Produksi rejects scrap proposal -> all 10 failed pcs return to rework
        $this->actingAs($this->users['production'])
            ->post(route('quality.action', [$submission2, 'decide']), [
                'operation_token' => $this->token(),
                'decision' => 'reject',
                'reason' => 'Masih bisa dilipat ulang dengan lem tambahan.',
            ])
            ->assertRedirect();

        $this->assertSame(10, $submission2->fresh()->availableForRework());

        // Operator reworks 10 pcs linked to parent submission & QC passes all 10
        $this->actingAs($this->users['operator'])
            ->post(route('stages.action', [$stage2, 'submit']), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'parent_id' => $submission2->id,
                'quantity' => 10,
                'notes' => 'Sudah dilipat ulang.',
            ])
            ->assertRedirect();

        $reworkSub = $stage2->fresh('submissions')->submissions->where('parent_id', $submission2->id)->first();
        $this->assertNotNull($reworkSub);

        $this->actingAs($this->users['qc'])
            ->post(route('quality.action', [$reworkSub, 'inspect']), [
                'operation_token' => $this->token(),
                'checked_qty' => 10,
                'failed' => 0,
                'bukti_qc' => UploadedFile::fake()->image('qc-rework.png'),
                'from_queue' => 1,
            ])
            ->assertRedirect(route('quality.index'));

        // Complete remaining stages through QC Final
        foreach ($stages->slice($firstQcIndex + 1) as $st) {
            $this->actingAs($this->users['operator'])
                ->post(route('stages.action', [$st, 'start']), ['operation_token' => $this->token()])
                ->assertRedirect();
            $this->actingAs($this->users['operator'])
                ->post(route('stages.action', [$st, 'submit']), [
                    'use_sample_proof' => '1', 'operation_token' => $this->token(),
                    'quantity' => 100,
                ])
                ->assertRedirect();
            if ($st->requires_qc) {
                $sub = $st->fresh('submissions')->submissions->first();
                $this->actingAs($this->users['qc'])
                    ->post(route('quality.action', [$sub, 'inspect']), [
                        'operation_token' => $this->token(),
                        'checked_qty' => 100,
                        'failed' => 0,
                        'bukti_qc' => UploadedFile::fake()->image('qc-stage-'.$st->id.'.png'),
                    ])
                    ->assertRedirect();
            }
        }

        // 8. Verify canonical capacity & progress metrics (NO cross-stage double counting!)
        $work = $work->fresh(['stages.submissions', 'scheduleSlot.allocations', 'outputHandovers.receipts']);
        $metrics = DailyCapacity::workMetrics($work);
        $this->assertSame(100, $metrics['realized_qty']);
        $this->assertSame(100, $metrics['final_passed']);
        $this->assertSame(0, $metrics['warehouse_received']);
        $this->assertSame(0, $metrics['remaining_to_produce']);
        $this->assertNull(DailyCapacity::shortfallForWork($work));

        // 9. Kepala Produksi dan Operator melihat tombol yang sama untuk meminta Gudang menjemput
        $this->actingAs($this->users['production'])
            ->get(route('production.show', $work))
            ->assertOk()
            ->assertSee('Ajukan jemput Gudang')->assertDontSee('STH)');

        $this->actingAs($this->users['operator'])
            ->get(route('production.show', $work))
            ->assertOk()
            ->assertSee('Ajukan jemput Gudang');

        // Kepala Produksi issues STH -> Petugas Gudang confirms physical receipt
        $this->actingAs($this->users['production'])
            ->post(route('production.output', $work), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'quantity' => 100,
                'notes' => 'Dikemas rapi 2 dus untuk serah Gudang.',
            ])
            ->assertRedirect();

        $this->actingAs($this->users['clerk'])
            ->post(route('warehouse.output', $work), [
                'use_sample_proof' => '1', 'operation_token' => $this->token(),
                'quantity' => 100,
                'notes' => 'Diterima lengkap 100 pcs.',
            ])
            ->assertRedirect();

        $metricsAfter = DailyCapacity::workMetrics($work->fresh(['stages.submissions', 'scheduleSlot.allocations', 'outputHandovers.receipts']));
        $this->assertSame(100, $metricsAfter['warehouse_received']);
    }

    public function test_box_custom_omits_penali_stage_and_keeps_qc_final(): void
    {
        $mon = $this->nextMon();
        $order = $this->confirmedCustomOrder($this->box, 80, $mon->copy()->addDays(10), [
            'material' => 'Karton duplex',
            'grammage' => '310',
            'handle' => 'Tanpa tali',
        ]);
        $req = $order->lines->first()->productionRequest;

        $workId = (new Production($this->users['production']))->issue($req, [
            'quantity' => 80,
            'operator_id' => $this->users['operator']->id,
            'schedule_resource_id' => $this->line->id,
            'priority' => 'normal',
            'quality_standard' => 'Box rapi tanpa tali',
            'start_date' => $mon->toDateString(),
            'due_date' => $mon->copy()->addDays(2)->toDateString(),
            'materials' => [['item_id' => $this->material->id, 'quantity' => 90]],
        ], $this->token());
        $work = WorkOrder::with('stages')->findOrFail($workId);

        $stageNames = $work->stages->pluck('name')->map(fn ($n) => strtolower($n))->all();
        foreach ($stageNames as $name) {
            $this->assertStringNotContainsString('penali', $name);
        }

        $final = $work->stages->sortBy('position')->last();
        $this->assertTrue((bool) $final->is_final);
        $this->assertTrue((bool) $final->requires_qc);
    }

    public function test_cross_category_capacity_does_not_double_count_and_sales_notified_when_late(): void
    {
        $mon = $this->nextMon();

        // 1. Paperbag 500 pcs (500 equiv) on Monday
        $reqPb = ProductionRequest::create([
            'number' => 'RST-PB-01',
            'type' => 'restock',
            'item_id' => $this->paperbag->id,
            'quantity' => 500,
            'due_date' => $mon->copy()->addDays(5)->toDateString(),
        ]);
        (new Production($this->users['production']))->issue($reqPb, [
            'quantity' => 500,
            'operator_id' => $this->users['operator']->id,
            'schedule_resource_id' => $this->line->id,
            'priority' => 'normal',
            'quality_standard' => 'Standar paperbag',
            'start_date' => $mon->toDateString(),
            'due_date' => $mon->toDateString(),
            'materials' => [['item_id' => $this->material->id, 'quantity' => 500]],
        ], $this->token());

        // 2. Box 250 pcs (capacity 500/day -> 2.0 equiv/unit -> 500 equiv) on same Monday -> line is now 1000/1000 FULL!
        $reqBox = ProductionRequest::create([
            'number' => 'RST-BX-01',
            'type' => 'restock',
            'item_id' => $this->box->id,
            'quantity' => 250,
            'due_date' => $mon->copy()->addDays(5)->toDateString(),
        ]);
        (new Production($this->users['production']))->issue($reqBox, [
            'quantity' => 250,
            'operator_id' => $this->users['operator']->id,
            'schedule_resource_id' => $this->line->id,
            'priority' => 'normal',
            'quality_standard' => 'Standar box',
            'start_date' => $mon->toDateString(),
            'due_date' => $mon->toDateString(),
            'materials' => [['item_id' => $this->material->id, 'quantity' => 250]],
        ], $this->token());

        $monUsed = (int) round(DailyCapacity::dayUsage($this->line, $mon)['used_load']);
        $this->assertSame(1000, $monUsed);

        // 3. Custom Spunbond 200 pcs with tight customer target = Monday+1 -> auto spills to Tuesday, ready Thu (3 work days) -> exceeds customer due -> Sales notified!
        $tightDue = $mon->copy()->addDay();
        $customOrder = $this->confirmedCustomOrder($this->spunbond, 200, $tightDue, [
            'material' => 'Kain spunbond',
            'grammage' => '75',
        ]);
        $reqCustom = $customOrder->lines->first()->productionRequest;

        $plan = DailyCapacity::plan($this->line, 200, $mon, 'spunbond', false, null, 'custom');
        $this->assertSame($mon->copy()->addDay()->toDateString(), $plan['start_date']->toDateString());
        $this->assertTrue($plan['ready_estimate']->gt($tightDue));

        (new Production($this->users['production']))->issue($reqCustom, [
            'quantity' => 200,
            'operator_id' => $this->users['operator']->id,
            'schedule_resource_id' => $this->line->id,
            'priority' => 'high',
            'quality_standard' => 'Standar spunbond',
            'start_date' => $plan['start_date']->toDateString(),
            'due_date' => $plan['ready_estimate']->toDateString(),
            'materials' => [['item_id' => $this->material->id, 'quantity' => 200]],
        ], $this->token());

        // Customer agreed due_date is NOT overwritten, and Sales gets notified
        $this->assertSame($tightDue->toDateString(), $customOrder->fresh()->due_date->toDateString());
        $this->assertTrue(
            InterdivisionNotification::where('user_id', $this->users['sales']->id)
                ->where('event_key', 'schedule_exceeds_target')
                ->exists()
        );
    }

    public function test_role_sidebars_and_dashboards_are_simplified_and_clean(): void
    {
        // Kepala Produksi: 5 action cards, no Jadwal/BOM in sidebar, unified tabs in SPK & pekerjaan
        $this->actingAs($this->users['production'])
            ->get('/')
            ->assertOk()
            ->assertSee('Belum ada SPK')
            ->assertSee('Menunggu bahan')
            ->assertSee('Pekerjaan berjalan')
            ->assertSee('Kendala / terlambat')
            ->assertSee('Siap diserahkan')
            ->assertDontSee('href="'.route('schedule.index').'"', false)
            ->assertDontSee('href="'.route('bom.index').'"', false);

        $this->actingAs($this->users['production'])
            ->get(route('production.index', ['tab' => 'jadwal']))
            ->assertOk()
            ->assertSee('Daftar pekerjaan')
            ->assertSee('Jadwal')
            ->assertDontSee('Standar bahan');

        $this->actingAs($this->users['production'])
            ->get(route('production.index', ['status' => 'needs']))
            ->assertOk()
            ->assertSee('Belum ada SPK');

        // Operator Produksi: Ringkasan, Pekerjaan saya, dan Penerimaan bahan
        $this->actingAs($this->users['operator'])
            ->get('/')
            ->assertOk()
            ->assertSee('Pekerjaan saya')
            ->assertSee('Penerimaan bahan')
            ->assertSee('href="'.route('production.history').'"', false)
            ->assertSee('href="'.route('transfers.index').'"', false)
            ->assertDontSee('href="'.route('schedule.index').'"', false)
            ->assertDontSee('href="'.route('returns.index').'"', false)
            ->assertDontSee('href="'.route('bom.index').'"', false);

        // Staf QC: only Ringkasan, Pemeriksaan QC, Riwayat QC
        $this->actingAs($this->users['qc'])
            ->get('/')
            ->assertOk()
            ->assertSee('Pemeriksaan QC')
            ->assertSee('Riwayat QC')
            ->assertDontSee('href="'.route('production.index').'"', false)
            ->assertDontSee('href="'.route('schedule.index').'"', false)
            ->assertDontSee('href="'.route('reports').'"', false);
    }
}

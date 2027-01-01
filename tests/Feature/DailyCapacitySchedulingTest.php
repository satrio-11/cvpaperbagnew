<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\Order;
use App\Models\ProductionDailyLog;
use App\Models\ProductionRequest;
use App\Models\ScheduleAllocation;
use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\DailyCapacity;
use App\Services\Ledger;
use App\Services\MaterialHandover;
use App\Services\Production;
use App\Services\Sales;
use App\Services\Scheduling;
use App\Services\Warehouse;
use App\Support\Access;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DailyCapacitySchedulingTest extends TestCase
{
    use RefreshDatabase;

    private array $users = [];
    private ScheduleResource $line;
    private Item $material;
    private Item $paperbag;
    private Item $box;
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
            ?? ScheduleResource::create([
                'name' => 'Lini Utama',
                'notes' => 'Lini produksi berbasis kapasitas harian',
            ]);
        $this->line->update([
            'name' => 'Lini Utama',
            'notes' => 'Lini produksi berbasis kapasitas harian',
            'daily_capacity' => 1000,
            'overtime_limit' => 200,
            'work_days' => [1, 2, 3, 4, 5, 6],
            'category_capacities' => ['paperbag' => 1000, 'box' => 500, 'spunbond' => 800],
        ]);

        $this->customer = Customer::create(['name' => 'PT Klien Kapasitas', 'address' => 'Jl. Uji No. 1']);
        $this->material = Item::create(['code' => 'BB-CAP-01', 'name' => 'Kertas Kraft 150 gsm', 'kind' => 'material', 'unit' => 'lembar']);
        $this->paperbag = Item::create(['code' => 'PRD-CAP-PB', 'name' => 'Paperbag Kraft Standar', 'kind' => 'product', 'unit' => 'pcs', 'price' => 3000, 'active' => true]);
        $this->box = Item::create(['code' => 'PRD-CAP-BX', 'name' => 'Kotak Kemasan Bakery', 'kind' => 'product', 'unit' => 'pcs', 'price' => 5000, 'active' => true]);

        DB::transaction(function () {
            Ledger::move($this->users['warehouse'], $this->material, 50000, 'Saldo awal bahan uji kapasitas', 'OPEN', 'open-cap-mat');
        });

        Settings::put('custom_price', 3000);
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

    private function makeRestock(Item $item, int $qty, ?Carbon $due = null): ProductionRequest
    {
        return ProductionRequest::create([
            'number' => 'RST-'.Str::upper(Str::random(5)),
            'type' => 'restock',
            'item_id' => $item->id,
            'quantity' => $qty,
            'due_date' => ($due ?? $this->nextMon()->addDays(10))->toDateString(),
        ]);
    }

    private function issueWork(ProductionRequest $need, int $qty, Carbon $start, Carbon $end, bool $allowOvertime = false): WorkOrder
    {
        $id = (new Production($this->users['production']))->issue($need, [
            'quantity' => $qty,
            'operator_id' => $this->users['operator']->id,
            'schedule_resource_id' => $this->line->id,
            'start_date' => $start->toDateString(),
            'due_date' => $end->toDateString(),
            'material_due_date' => $start->toDateString(),
            'allow_overtime' => $allowOvertime,
            'priority' => 'normal',
            'quality_standard' => 'Ukuran rapi, lem kuat, dan lolos QC akhir.',
            'materials' => [['item_id' => $this->material->id, 'quantity' => $qty]],
        ], $this->token());

        return WorkOrder::findOrFail($id);
    }

    public function test_auto_plan_splits_large_order_across_working_days_and_skips_sunday_holiday(): void
    {
        // Start Saturday -> Sunday is holiday (not in [1..6]) -> Mon & Tue
        $sat = $this->nextMon()->addDays(5);
        $plan = DailyCapacity::plan($this->line, 2500, $sat, 'paperbag', false);

        $this->assertCount(3, $plan['allocations']);
        $this->assertSame($sat->toDateString(), $plan['allocations'][0]['date']);
        $this->assertSame(1000, $plan['allocations'][0]['quantity']);
        // Sunday skipped -> Monday!
        $this->assertSame($sat->copy()->addDays(2)->toDateString(), $plan['allocations'][1]['date']);
        $this->assertSame(1000, $plan['allocations'][1]['quantity']);
        // Tuesday remainder
        $this->assertSame($sat->copy()->addDays(3)->toDateString(), $plan['allocations'][2]['date']);
        $this->assertSame(500, $plan['allocations'][2]['quantity']);

        // Issuing ONE SPK for 2,500 pcs creates 1 WorkOrder + 3 daily allocation rows
        $need = $this->makeRestock($this->paperbag, 2500, $sat->copy()->addDays(5));
        $work = $this->issueWork($need, 2500, $sat, $sat->copy()->addDays(3));
        $this->assertSame(3, $work->scheduleSlot->allocations()->count());
        $this->assertSame(2500, (int) $work->scheduleSlot->allocations()->sum('quantity'));

        // Calendar day view for Saturday shows 1,000 / 1,000 (NOT 2,500!)
        $usageSat = DailyCapacity::dayUsage($this->line, $sat);
        $this->assertSame(1000, $usageSat['total_qty']);
        $this->assertSame('full', $usageSat['tone']);
        $this->assertSame('holiday', DailyCapacity::dayUsage($this->line, $sat->copy()->addDay())['tone']);
    }

    public function test_overtime_rules_shared_quota_declined_and_exceeded_limit(): void
    {
        $mon = $this->nextMon();
        // Existing job uses 950 / 1000 normal pcs on Monday
        $w1 = $this->issueWork($this->makeRestock($this->paperbag, 950), 950, $mon, $mon);
        $this->assertSame(950, DailyCapacity::dayUsage($this->line, $mon)['normal_qty']);

        // Without overtime approval: 100 pcs recommends 50 normal + 50 OT, but defaults to splitting 50 Mon + 50 Tue
        $planNoOt = DailyCapacity::plan($this->line, 100, $mon, 'paperbag', false);
        $this->assertFalse($planNoOt['uses_overtime']);
        $this->assertCount(2, $planNoOt['allocations']);
        $this->assertSame(50, $planNoOt['allocations'][0]['quantity']);
        $this->assertSame(50, $planNoOt['allocations'][1]['quantity']);
        $this->assertNotNull($planNoOt['overtime_recommendation']);
        $this->assertSame(50, $planNoOt['overtime_recommendation']['overtime_qty']);

        // Attempting single-day Monday booking WITHOUT approving overtime is REJECTED
        $need2 = $this->makeRestock($this->paperbag, 100);
        try {
            $this->issueWork($need2, 100, $mon, $mon, false);
            $this->fail('100 pcs on Monday with 950 used and NO overtime approval must be rejected.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Kapasitas harian tidak mencukupi', implode(' ', $e->errors()['operation'] ?? []));
        }

        // WITH overtime approval: 50 normal + 50 overtime = 1,050 / 1,000 on Monday!
        $w2 = $this->issueWork($need2, 100, $mon, $mon, true);
        $usage = DailyCapacity::dayUsage($this->line, $mon);
        $this->assertSame(1000, $usage['normal_qty']);
        $this->assertSame(50, $usage['overtime_qty']);
        $this->assertSame(1050, $usage['total_qty']);
        $this->assertSame('overtime', $usage['tone']);

        // Day is NOW normal-full (1000/1000 used), so a NEW order moves to next working day by default!
        $planAfterFull = DailyCapacity::plan($this->line, 100, $mon, 'paperbag', true);
        $this->assertSame($mon->copy()->addDay()->toDateString(), $planAfterFull['start_date']->toDateString());

        // Shared overtime quota check: on Tuesday with 900 used + 200 max OT, +150 OT uses 150/200 leaving only 50 OT for any other SPK
        $tue = $mon->copy()->addDay();
        $this->issueWork($this->makeRestock($this->paperbag, 900), 900, $tue, $tue);
        $this->issueWork($this->makeRestock($this->paperbag, 250), 250, $tue, $tue, true); // 100 normal + 150 OT
        $tueUsage = DailyCapacity::dayUsage($this->line, $tue);
        $this->assertSame(150, $tueUsage['overtime_qty']);
        $this->assertSame(50.0, $tueUsage['remaining_overtime_load']);

        // Exceeding overtime limit: on Wednesday with 950 used and new order of 300 (excess 250 > 200 OT limit)
        // Must allocate ONLY normal capacity (50) and carry remainder (250) to Thursday!
        $wed = $mon->copy()->addDays(2);
        $this->issueWork($this->makeRestock($this->paperbag, 950), 950, $wed, $wed);
        $planExceed = DailyCapacity::plan($this->line, 300, $wed, 'paperbag', true);
        $this->assertFalse($planExceed['uses_overtime']);
        $this->assertCount(2, $planExceed['allocations']);
        $this->assertSame(50, $planExceed['allocations'][0]['quantity']);
        $this->assertSame(250, $planExceed['allocations'][1]['quantity']);
    }

    public function test_category_capacity_shares_single_line_without_doubling_capacity(): void
    {
        $mon = $this->nextMon();
        // Box capacity = 500/day, Paperbag capacity = 1000/day (1 box = 2.0 paperbag load!)
        // Booking 250 boxes consumes 500 load units (50% of line)
        $this->issueWork($this->makeRestock($this->box, 250), 250, $mon, $mon);
        $usageAfterBox = DailyCapacity::dayUsage($this->line, $mon);
        $this->assertSame(500.0, $usageAfterBox['used_load']);
        $this->assertSame(50, $usageAfterBox['pct']);

        // Remaining capacity for Paperbag on SAME line & day is exactly 500 pcs (NOT 1,000!)
        $planPb = DailyCapacity::plan($this->line, 700, $mon, 'paperbag', false);
        $this->assertSame(500, $planPb['allocations'][0]['quantity']);
        $this->assertSame(200, $planPb['allocations'][1]['quantity']);
    }

    public function test_incomplete_daily_production_recommends_shortfall_reschedule_and_material_hold(): void
    {
        $today = today();
        // Ensure today is a working day in test
        $this->line->update(['work_days' => [1, 2, 3, 4, 5, 6, 7]]);
        $need = $this->makeRestock($this->paperbag, 1000, $today->copy()->addDays(5));
        $work = $this->issueWork($need, 1000, $today, $today);

        // Before materials arrive, SPK MUST stay in status 'materials' (never auto-starts)
        $this->assertSame('materials', $work->fresh()->status);

        // Deliver materials & record partial actual output 850 pcs -> shortfall 150 pcs
        $mat = $work->materials()->sole();
        (new Warehouse($this->users['clerk']))->issueMaterial($mat, 1000, $this->token());
        $line = \App\Models\MaterialTransferLine::whereHas('transfer', fn ($q) => $q->where('work_order_id', $work->id))->sole();
        (new MaterialHandover($this->users['operator']))->receive($line, 1000, 'Lengkap', $this->token());
        $stage1 = $work->stages()->orderBy('position')->firstOrFail();
        (new Production($this->users['operator']))->start($stage1, $this->token());
        (new Production($this->users['operator']))->logDaily($stage1->fresh(), [
            'target' => 1000,
            'quantity' => 850,
            'started_at' => $stage1->fresh()->started_at->toDateTimeString(),
            'finished_at' => $stage1->fresh()->started_at->toDateTimeString(),
            'notes' => 'Realisasi hari ini 850 pcs, sisa 150 pcs.',
        ], $this->token());

        $rec = DailyCapacity::shortfallForWork($work->fresh());
        $this->assertNotNull($rec);
        $this->assertSame(1000, $rec['target_to_date']);
        $this->assertSame(850, $rec['actual']);
        $this->assertSame(150, $rec['shortfall']);
        $this->assertSame(1000, (int) $work->fresh()->quantity); // Original target untouched!
    }

    public function test_capacity_settings_rbac_and_calendar_ui(): void
    {
        // Only Kepala Produksi can change daily capacity settings
        foreach (['sales', 'operator', 'qc', 'warehouse', 'clerk', 'leader', 'assistant'] as $role) {
            $this->actingAs($this->users[$role])
                ->post(route('schedule.capacity', $this->line), [
                    'operation_token' => $this->token(),
                    'daily_capacity' => 900,
                    'overtime_limit' => 100,
                    'work_days' => [1, 2, 3, 4, 5],
                ])->assertForbidden();
        }

        $this->actingAs($this->users['production'])
            ->post(route('schedule.capacity', $this->line), [
                'operation_token' => $this->token(),
                'daily_capacity' => 1200,
                'overtime_limit' => 300,
                'work_days' => [1, 2, 3, 4, 5],
                'category_capacities' => ['paperbag' => 1200, 'box' => 600, 'spunbond' => 900],
            ])->assertRedirect();

        $fresh = $this->line->fresh();
        $this->assertSame(1200, $fresh->daily_capacity);
        $this->assertSame(300, $fresh->overtime_limit);
        $this->assertSame([1, 2, 3, 4, 5], $fresh->work_days);

        // UI displays capacity calendar & legend cleanly
        $this->actingAs($this->users['production'])
            ->get(route('schedule.index'))
            ->assertOk()
            ->assertSee('1.200')
            ->assertSee('Libur')
            ->assertSee('Tersedia')
            ->assertSee('Padat')
            ->assertSee('Lembur');
    }

    public function test_custom_minimum_three_working_days_skips_holidays_and_differs_from_restock(): void
    {
        $mon = $this->nextMon();
        $sat = $mon->copy()->addDays(5);

        // 1. Custom 100 pcs on Monday -> allocates 100 pcs ONLY on Monday, ready_estimate = Wednesday (3 working days)
        $customMon = DailyCapacity::plan($this->line, 100, $mon, 'paperbag', false, null, 'custom');
        $this->assertCount(1, $customMon['allocations']);
        $this->assertSame(100, $customMon['allocations'][0]['quantity']);
        $this->assertSame($mon->copy()->addDays(2)->toDateString(), $customMon['ready_estimate']->toDateString());
        $this->assertFalse($customMon['needs_overtime']);

        // 2. Custom crossing Sunday holiday: Sat (day 1) -> Sun skipped -> Mon (day 2) -> Tue (day 3)
        $customSat = DailyCapacity::plan($this->line, 100, $sat, 'paperbag', false, null, 'custom');
        $this->assertSame($sat->copy()->addDays(3)->toDateString(), $customSat['ready_estimate']->toDateString());

        // 3. Large Custom 3,500 pcs needs 4 working days (> 3-day minimum)
        $customLarge = DailyCapacity::plan($this->line, 3500, $mon, 'paperbag', false, null, 'custom');
        $this->assertCount(4, $customLarge['allocations']);
        $this->assertSame($mon->copy()->addDays(3)->toDateString(), $customLarge['ready_estimate']->toDateString());

        // 4. Restock 100 pcs on Monday has NO 3-day minimum -> ready same day!
        $restockMon = DailyCapacity::plan($this->line, 100, $mon, 'paperbag', false, null, 'restock');
        $this->assertSame($mon->toDateString(), $restockMon['ready_estimate']->toDateString());

        // 5. Box quality standard must NOT mention tali
        $boxStd = DailyCapacity::defaultQualityStandard('box', 'Tanpa tali');
        $this->assertStringNotContainsString('tali', mb_strtolower($boxStd));
        $pbStd = DailyCapacity::defaultQualityStandard('paperbag', 'Tali kur');
        $this->assertStringContainsString('tali', mb_strtolower($pbStd));
    }

    public function test_spk_calendar_preview_endpoint_backend_guards_and_customer_due_warning(): void
    {
        $mon = $this->nextMon();
        $tue = $mon->copy()->addDay();
        $sun = $mon->copy()->addDays(6);

        // Fill Monday completely (1,000 / 1,000) and Tuesday partially (950 / 1,000)
        $this->issueWork($this->makeRestock($this->paperbag, 1000), 1000, $mon, $mon);
        $this->issueWork($this->makeRestock($this->paperbag, 950), 950, $tue, $tue);

        // Non-production role is forbidden from schedule preview endpoint
        $this->actingAs($this->users['sales'])
            ->getJson(route('production.schedule.preview', ['quantity' => 100, 'start_date' => $tue->toDateString(), 'type' => 'custom']))
            ->assertForbidden();

        // Preview JSON for Custom 100 pcs on Tuesday: Monday full (selectable=false), Tuesday dense (selectable=true, recommends OT +50), Sunday holiday (selectable=false)
        $res = $this->actingAs($this->users['production'])
            ->getJson(route('production.schedule.preview', [
                'resource_id' => $this->line->id,
                'quantity' => 100,
                'start_date' => $tue->toDateString(),
                'month' => $mon->format('Y-m'),
                'type' => 'custom',
                'category' => 'paperbag',
                'customer_due_date' => $tue->copy()->addDay()->toDateString(),
            ]))
            ->assertOk()
            ->json();

        $daysByDate = collect($res['days'])->keyBy('date');
        $this->assertFalse($daysByDate[$mon->toDateString()]['selectable']);
        $this->assertSame('full', $daysByDate[$mon->toDateString()]['tone']);
        $this->assertTrue($daysByDate[$tue->toDateString()]['selectable']);
        $this->assertSame('busy', $daysByDate[$tue->toDateString()]['tone']);
        $this->assertFalse($daysByDate[$sun->toDateString()]['selectable']);
        $this->assertTrue($res['plan']['needs_overtime']);
        $this->assertTrue($res['plan']['exceeds_customer_due']);
        $this->assertSame($tue->copy()->addDays(2)->toDateString(), $res['plan']['ready_date']);

        // Backend rejects issuing SPK on full Monday or holiday Sunday
        try {
            $this->issueWork($this->makeRestock($this->paperbag, 100), 100, $mon, $mon);
            $this->fail('Issuing on full day must be rejected.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('penuh', implode(' ', $e->errors()['operation'] ?? []));
        }
        try {
            $this->issueWork($this->makeRestock($this->paperbag, 100), 100, $sun, $sun);
            $this->fail('Issuing on holiday Sunday must be rejected.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('hari libur', implode(' ', $e->errors()['operation'] ?? []));
        }

        // Backend enforces Custom minimum 3 working days (cannot set same-day due_date for Custom SPK)
        $sales = new Sales($this->users['sales']);
        $orderId = $sales->create([
            'type' => 'custom',
            'customer_id' => $this->customer->id,
            'title' => 'Custom Uji 3 Hari',
            'due_date' => $mon->copy()->addDays(10)->toDateString(),
            'quantity' => 100,
            'unit_price' => 3000,
            'specification' => ['material' => 'Kraft cokelat', 'grammage' => 150, 'dimensions' => '20 × 10 × 25 cm', 'print' => 'Polos', 'handle' => 'Tali kertas pilin', 'finishing' => 'Tanpa laminasi'],
            'delivery_method' => 'pickup',
        ], $this->token());
        $order = Order::findOrFail($orderId);
        $sales->agreement($order, ['channel' => 'WhatsApp', 'contact' => 'Klien', 'agreed_at' => now()->subMinute()->toDateTimeString(), 'proof_path' => 'agreements/a.png'], $this->token());
        $sales->payment($order->fresh(), ['amount' => 150000, 'kind' => 'receipt', 'method' => 'cash', 'reference' => 'DP-3HARI'], $this->token(), true);
        $sales->confirm($order->fresh(), $this->token());
        $customNeed = ProductionRequest::where('type', 'custom')->whereHas('orderLine', fn ($q) => $q->where('order_id', $order->id))->firstOrFail();

        $wed = $mon->copy()->addDays(2);
        try {
            $this->issueWork($customNeed, 100, $wed, $wed); // same day -> rejected!
            $this->fail('Custom SPK with < 3 working days must be rejected.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('minimal 3 hari kerja', implode(' ', $e->errors()['operation'] ?? []));
        }

        // Valid Custom SPK (Wed .. Fri = 3 working days) succeeds and does NOT mutate customer's original due_date!
        $customWork = $this->issueWork($customNeed, 100, $wed, $wed->copy()->addDays(2));
        $this->assertSame($wed->copy()->addDays(2)->toDateString(), $customWork->due_date->toDateString());
        $this->assertSame($mon->copy()->addDays(10)->toDateString(), $order->fresh()->due_date->toDateString());
        $this->assertSame(1, $customWork->scheduleSlot->allocations()->count());
        $this->assertSame(100, (int) $customWork->scheduleSlot->allocations()->first()->quantity);
    }
}

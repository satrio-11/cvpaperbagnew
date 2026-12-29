<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\ProductionRequest;
use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use App\Models\Stage;
use App\Models\Supplier;
use App\Models\User;
use App\Models\InterdivisionNotification;
use App\Services\Production;
use App\Services\Scheduling;
use App\Services\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class WarehouseScheduleAccessTest extends TestCase
{
    use RefreshDatabase;

    private array $users = [];
    private Item $product;
    private Item $material;
    private Supplier $supplier;
    private ScheduleResource $resource;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['sales', 'production', 'operator', 'qc', 'warehouse', 'clerk', 'assistant', 'leader', 'admin'] as $role) {
            $this->users[$role] = User::create([
                'name' => ucfirst($role),
                'email' => $role.'@test.local',
                'password' => bcrypt('password'),
                'role' => $role,
                'active' => true,
            ]);
        }
        $this->supplier = Supplier::create(['name' => 'Supplier Test', 'phone' => '081234', 'address' => 'Jl. Test']);
        $this->material = Item::create([
            'code' => 'MAT-01', 'name' => 'Kertas Kraft 150 gsm', 'kind' => 'material',
            'unit' => 'lembar', 'stock' => 50, 'minimum' => 10, 'target' => 200,
            'price' => 1000, 'supplier_id' => $this->supplier->id, 'active' => true,
        ]);
        $this->product = Item::create([
            'code' => 'PRD-01', 'name' => 'Paperbag Kraft Test', 'kind' => 'product',
            'unit' => 'pcs', 'stock' => 10, 'minimum' => 5, 'target' => 100,
            'price' => 5000, 'active' => true,
        ]);
        $this->resource = ScheduleResource::first() ?? ScheduleResource::create(['name' => 'Antrean Utama', 'notes' => 'Resource uji']);
    }

    private function token(): string
    {
        return (string) Str::uuid();
    }

    public function test_warehouse_and_clerk_cannot_access_or_mutate_schedule(): void
    {
        foreach (['warehouse', 'clerk'] as $role) {
            $this->actingAs($this->users[$role]);
            $dash = $this->get('/')->assertOk();
            $dash->assertDontSee(route('schedule.index'), false);
            $this->get(route('schedule.index'))->assertForbidden();
            $this->post(route('schedule.store'), ['operation_token' => $this->token()])->assertForbidden();
        }

        $this->actingAs($this->users['production'])->get(route('schedule.index'))->assertOk();
    }

    public function test_warehouse_sees_deadlines_shortage_and_receives_reschedule_notification(): void
    {
        $reqId = (new Warehouse($this->users['warehouse']))->restock($this->product, 100, 'Stok menipis untuk uji', $this->token());
        $req = ProductionRequest::findOrFail($reqId);

        $start = today()->addDays(3)->toDateString();
        $end = today()->addDays(6)->toDateString();
        $matDue = today()->addDays(2)->toDateString();

        $workId = (new Production($this->users['production']))->issue($req, [
            'quantity' => 100,
            'operator_id' => $this->users['operator']->id,
            'schedule_resource_id' => $this->resource->id,
            'start_date' => $start,
            'due_date' => $end,
            'material_due_date' => $matDue,
            'priority' => 'normal',
            'quality_standard' => 'Standar mutu uji.',
            'materials' => [['item_id' => $this->material->id, 'quantity' => 120]],
            'stages' => Stage::PRODUCTION_STAGES,
        ], $this->token());

        // Shortage notification sent to warehouse head
        $this->assertTrue(InterdivisionNotification::where('user_id', $this->users['warehouse']->id)
            ->where('event_key', 'material_shortage')->exists());

        // Create PO linked to the SPK and verify deadline appears on Pengadaan page
        (new Warehouse($this->users['warehouse']))->purchase([
            'supplier_id' => $this->supplier->id,
            'work_order_id' => $workId,
            'expected_date' => today()->addDays(4)->toDateString(),
            'reason' => 'Tutup kekurangan bahan SPK uji',
            'channel' => 'manual',
            'lines' => [['item_id' => $this->material->id, 'quantity' => 70, 'unit_price' => 1000]],
        ], $this->token());

        $this->actingAs($this->users['warehouse'])
            ->get(route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan']))
            ->assertOk()
            ->assertSee('Paperbag Kraft Test')
            ->assertSee('Menunggu serah')
            ->assertSee('Kurang 70 lembar')
            ->assertSee('Tenggat:');

        $this->actingAs($this->users['warehouse'])
            ->get(route('purchases.index'))
            ->assertOk()
            ->assertSee('Tenggat bahan:');

        // Reschedule material_due_date and verify Gudang sees new deadline + notification
        $slot = ScheduleSlot::where('work_order_id', $workId)->firstOrFail();
        $newMatDue = today()->addDays(1)->toDateString();
        (new Scheduling($this->users['production']))->reschedule($slot, [
            'schedule_resource_id' => $this->resource->id,
            'start_date' => $start,
            'end_date' => $end,
            'material_due_date' => $newMatDue,
            'reason' => 'Percepat kesiapan bahan untuk uji.',
        ], $this->token());

        $this->assertTrue(InterdivisionNotification::where('user_id', $this->users['warehouse']->id)
            ->where('event_key', 'material_due_changed')->exists());
        $this->assertTrue(InterdivisionNotification::where('user_id', $this->users['clerk']->id)
            ->where('event_key', 'material_due_changed')->exists());

        $this->actingAs($this->users['warehouse'])
            ->get(route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan']))
            ->assertOk()
            ->assertSee(today()->addDays(1)->translatedFormat('d M Y'));
    }
}

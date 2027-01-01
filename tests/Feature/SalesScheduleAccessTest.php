<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\Order;
use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use App\Models\User;
use App\Services\Sales;
use App\Support\ProductionQueueSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SalesScheduleAccessTest extends TestCase
{
    use RefreshDatabase;

    private array $users = [];

    private ScheduleResource $resource;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        foreach (['sales', 'production', 'operator', 'warehouse', 'clerk', 'qc', 'assistant', 'leader'] as $role) {
            $this->users[$role] = User::create([
                'name' => ucfirst($role).' Uji',
                'email' => $role.'@uji.local',
                'role' => $role,
                'password' => 'password',
                'active' => true,
            ]);
        }
        $this->resource = ScheduleResource::first() ?? ScheduleResource::create([
            'name' => 'Antrean utama',
            'notes' => 'Lini produksi utama untuk uji akses jadwal.',
            'active' => true,
        ]);
    }

    private function token(): string
    {
        return (string) Str::uuid();
    }

    public function test_sales_cannot_access_schedule_menu_or_endpoints_while_production_can(): void
    {
        // Sales dashboard has no Jadwal produksi sidebar link
        $this->actingAs($this->users['sales'])->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(route('schedule.index'), false);

        // Backend strictly forbids schedule index and mutations for Sales
        $this->get(route('schedule.index'))->assertForbidden();
        $this->post(route('schedule.store'), [
            'operation_token' => $this->token(),
            'schedule_resource_id' => $this->resource->id,
            'start_date' => today()->toDateString(),
            'end_date' => today()->addDays(2)->toDateString(),
            'material_due_date' => today()->toDateString(),
            'reason' => 'Ditolak untuk Sales',
        ])->assertForbidden();
        $this->post(route('schedule.resource'), [
            'operation_token' => $this->token(),
            'name' => 'Lini ilegal',
            'notes' => 'Tidak boleh ditambahkan oleh Sales.',
        ])->assertForbidden();

        // Kepala Produksi accesses schedule inside SPK & pekerjaan and keeps direct route access
        $this->actingAs($this->users['production'])->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('production.index'), false);
        $this->get(route('production.index', ['tab' => 'jadwal']))->assertOk()->assertSee('Minggu');
        $this->get(route('schedule.index'))->assertOk();
    }

    public function test_custom_create_shows_queue_summary_without_sensitive_production_details(): void
    {
        // Add a confirmed slot whose daily allocations fill today through +5 days (1,000 pcs/day)
        $busySlot = ScheduleSlot::create([
            'schedule_resource_id' => $this->resource->id,
            'start_date' => today(),
            'end_date' => today()->addDays(5),
            'material_due_date' => today(),
            'status' => 'confirmed',
            'created_by' => $this->users['production']->id,
            'confirmed_by' => $this->users['production']->id,
            'reason' => 'Slot rahasia internal',
        ]);
        for ($d = 0; $d <= 5; $d++) {
            $busySlot->allocations()->create([
                'work_date' => today()->addDays($d)->toDateString(),
                'category' => 'paperbag',
                'normal_qty' => 1000,
                'overtime_qty' => 0,
                'quantity' => 1000,
            ]);
        }
        $this->resource->update(['work_days' => [1, 2, 3, 4, 5, 6, 7]]);
        // Add a cancelled slot that must NOT appear or affect count
        ScheduleSlot::create([
            'schedule_resource_id' => $this->resource->id,
            'start_date' => today()->addDays(10),
            'end_date' => today()->addDays(12),
            'material_due_date' => today()->addDays(10),
            'status' => 'cancelled',
            'created_by' => $this->users['production']->id,
            'reason' => 'Pembatalan internal lama',
        ]);

        $summary = ProductionQueueSummary::current();
        $this->assertSame(1, $summary['active_slots']);
        $this->assertSame(today()->addDays(6)->toDateString(), $summary['earliest_start']->toDateString());
        $this->assertTrue($summary['is_busy']);

        $this->actingAs($this->users['sales'])->get(route('orders.create', ['type' => 'custom']))
            ->assertOk()
            ->assertSee('Antrean aktif')
            ->assertSee('1 slot')
            ->assertSee('Estimasi mulai')
            ->assertSee('Estimasi selesai')
            ->assertDontSee('Pembatalan internal lama')
            ->assertDontSee('Operator Uji')
            ->assertDontSee('Slot rahasia internal');
    }

    public function test_custom_order_detail_shows_actual_schedule_warning_without_schedule_link_or_internal_details(): void
    {
        $customer = Customer::create(['name' => 'Pelanggan Custom', 'phone' => '08111', 'address' => 'Jl. Test']);
        $sales = new Sales($this->users['sales']);
        $id = $sales->create([
            'type' => 'custom',
            'customer_id' => $customer->id,
            'delivery_method' => 'pickup',
            'address' => '',
            'ongkos_kirim' => 0,
            'title' => 'Paperbag Custom Jadwal',
            'due_date' => today()->addDays(3)->toDateString(),
            'specification' => [
                'material' => 'Kraft',
                'grammage' => 150,
                'dimensions' => '25 × 12 × 32 cm',
                'print' => 'Sablon',
                'handle' => 'Tali kur',
                'finishing' => 'Doff',
            ],
            'quantity' => 200,
            'unit_price' => 5000,
        ], $this->token());
        $order = Order::findOrFail($id);

        // Create actual confirmed slot ending AFTER the order target date (+5 > +3)
        ScheduleSlot::create([
            'schedule_resource_id' => $this->resource->id,
            'order_id' => $order->id,
            'order_version' => $order->version,
            'start_date' => today()->addDay(),
            'end_date' => today()->addDays(5),
            'material_due_date' => today()->addDay(),
            'status' => 'confirmed',
            'created_by' => $this->users['production']->id,
            'confirmed_by' => $this->users['production']->id,
            'reason' => 'Jadwal melebihi target',
        ]);

        $this->actingAs($this->users['sales'])->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Jadwal produksi')
            ->assertSee('Jadwal produksi aktual berakhir')
            ->assertDontSee('Lihat jadwal produksi')
            ->assertDontSee(route('schedule.index', ['order' => $order->id]), false)
            ->assertDontSee('Jadwal melebihi target');
    }

    public function test_ready_stock_with_sufficient_stock_needs_no_schedule(): void
    {
        $customer = Customer::create(['name' => 'Pelanggan Ready', 'phone' => '08222', 'address' => 'Jl. Ready']);
        $item = Item::create([
            'code' => 'PRD-READY-01',
            'name' => 'Paperbag Ready Uji',
            'kind' => 'product',
            'unit' => 'pcs',
            'stock' => 100,
            'reserved' => 0,
            'price' => 5000,
            'active' => true,
        ]);
        $sales = new Sales($this->users['sales']);
        $id = $sales->create([
            'type' => 'ready',
            'customer_id' => $customer->id,
            'delivery_method' => 'pickup',
            'address' => '',
            'ongkos_kirim' => 0,
            'title' => 'Ready Stock Cukup',
            'due_date' => null,
            'lines' => [['item_id' => $item->id, 'quantity' => 10]],
        ], $this->token());
        $order = Order::findOrFail($id);

        $this->assertSame(0, ScheduleSlot::where('order_id', $order->id)->count());
        $this->actingAs($this->users['sales'])->get(route('orders.show', $order))
            ->assertOk()
            ->assertDontSee('Jadwal produksi');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\MaterialRequirement;
use App\Models\Order;
use App\Models\PurchaseOrder;
use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Production;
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

        // Kepala Produksi accesses schedule inside SPK & pekerjaan and keeps direct route access with edit controls
        $this->actingAs($this->users['production'])->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('production.index'), false);
        $this->get(route('production.index', ['tab' => 'jadwal']))->assertOk()->assertSee('Minggu');
        $this->get(route('schedule.index'))->assertOk()->assertSee('Tetapkan jadwal');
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
        $this->resource->update([
            'daily_capacity' => 1000,
            'category_capacities' => ['paperbag' => 1000, 'box' => 600, 'spunbond' => 800],
            'work_days' => [1, 2, 3, 4, 5, 6, 7],
        ]);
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
            ->assertSee('Pilih estimasi target selesai')
            ->assertSee('data-sales-cal-trigger', false)
            ->assertDontSee('Lihat kapasitas tanggal')
            ->assertSee('1.000 / 1.000')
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

        // Before Kepala Produksi sets a schedule, detail & nota show the initial estimate clearly
        $this->actingAs($this->users['sales'])->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Estimasi selesai')
            ->assertSee('Menunggu kepastian Kepala Produksi');
        $this->actingAs($this->users['sales'])->get(route('documents.show', ['quotation', $order]))
            ->assertOk()
            ->assertSee('Estimasi selesai: '.$order->due_date->format('d/m/Y'))
            ->assertSee('estimasi awal; jadwal pasti oleh Produksi');

        // Create actual confirmed slot via Scheduling service ending AFTER Sales' initial estimate (+5 > +3)
        $this->resource->update(['work_days' => [1, 2, 3, 4, 5, 6, 7]]);
        $scheduling = new \App\Services\Scheduling($this->users['production']);
        $scheduling->propose([
            'schedule_resource_id' => $this->resource->id,
            'order_id' => $order->id,
            'start_date' => today()->addDays(5)->toDateString(),
            'end_date' => today()->addDays(6)->toDateString(),
            'material_due_date' => today()->addDays(4)->toDateString(),
            'reason' => 'Jadwal melebihi target',
        ], $this->token());

        $confirmedEnd = ScheduleSlot::where('order_id', $order->id)->where('status', 'confirmed')->value('end_date');
        $confirmedCarbon = \Carbon\Carbon::parse($confirmedEnd);

        $this->actingAs($this->users['sales'])->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Jadwal produksi')
            ->assertSee('Jadwal selesai pasti')
            ->assertSee($confirmedCarbon->translatedFormat('d M Y'))
            ->assertSee('Jadwal selesai diganti menjadi '.$confirmedCarbon->translatedFormat('d M Y'))
            ->assertSee('Rencana awal '.$order->due_date->translatedFormat('d M Y'))
            ->assertSee('Informasikan perubahan ini kepada pelanggan.')
            ->assertDontSee('Estimasi awal:')
            ->assertDontSee('melewati target')
            ->assertDontSee('Lihat jadwal produksi')
            ->assertDontSee(route('schedule.index', ['order' => $order->id]), false)
            ->assertDontSee('Jadwal melebihi target');

        $this->actingAs($this->users['sales'])->get(route('documents.show', ['quotation', $order]))
            ->assertOk()
            ->assertSee('Jadwal selesai pasti: '.$confirmedCarbon->format('d/m/Y'));

        // Saat Kepala Produksi menggeser jadwal lagi, Penjualan mendapat notifikasi untuk mengabari pelanggan.
        $slot = ScheduleSlot::where('order_id', $order->id)->where('status', 'confirmed')->firstOrFail();
        $scheduling->reschedule($slot, [
            'schedule_resource_id' => $this->resource->id,
            'start_date' => $slot->start_date->toDateString(),
            'end_date' => $slot->end_date->copy()->addDays(3)->toDateString(),
            'material_due_date' => $slot->material_due_date->toDateString(),
            'reason' => 'Antrean mesin bertambah',
        ], $this->token());
        $notice = \App\Models\InterdivisionNotification::where('user_id', $this->users['sales']->id)->where('event_key', 'schedule_changed')->sole();
        $this->assertSame('Jadwal selesai pesanan diganti', $notice->title);
        $this->assertStringContainsString('Informasikan kepada pelanggan.', $notice->message);
    }

    public function test_production_sees_late_po_and_material_shortage_alerts_without_raw_stock_numbers(): void
    {
        $material = Item::create([
            'code' => 'BB-PO-TEST',
            'name' => 'Kertas Kraft Uji PO',
            'kind' => 'material',
            'unit' => 'lembar',
            'stock' => 37,
            'reserved' => 0,
            'minimum' => 50,
            'target' => 300,
            'active' => true,
        ]);
        $product = Item::create([
            'code' => 'PRD-PO-TEST',
            'name' => 'Paperbag Restock PO Uji',
            'kind' => 'product',
            'unit' => 'pcs',
            'stock' => 0,
            'reserved' => 0,
            'price' => 5000,
            'active' => true,
        ]);
        $need = \App\Models\ProductionRequest::create([
            'number' => 'KEB-PO-UJI',
            'type' => 'restock',
            'item_id' => $product->id,
            'quantity' => 100,
            'due_date' => today()->addDays(6),
            'reason' => 'Restock uji alert PO',
        ]);
        $this->resource->update([
            'daily_capacity' => 1000,
            'category_capacities' => ['paperbag' => 1000, 'box' => 600, 'spunbond' => 800],
            'work_days' => [1, 2, 3, 4, 5, 6, 7],
        ]);
        $workId = (new Production($this->users['production']))->issue($need, [
            'operator_id' => $this->users['operator']->id,
            'schedule_resource_id' => $this->resource->id,
            'start_date' => today()->addDays(2)->toDateString(),
            'due_date' => today()->addDays(5)->toDateString(),
            'material_due_date' => today()->addDays(2)->toDateString(),
            'quantity' => 100,
            'quality_standard' => 'Standar mutu uji',
            'priority' => 'normal',
            'materials' => [['item_id' => $material->id, 'quantity' => 120]],
        ], $this->token());
        $work = WorkOrder::findOrFail($workId);

        $supplier = Supplier::create(['name' => 'PT Bahan Uji', 'phone' => '08123', 'address' => 'Jl. Supplier']);
        $po = PurchaseOrder::create([
            'number' => 'PO-UJI-TELAT',
            'supplier_id' => $supplier->id,
            'work_order_id' => $work->id,
            'expected_date' => today()->addDays(4),
            'total' => 500000,
            'reason' => 'Pengadaan bahan uji terlambat',
            'status' => 'ordered',
            'channel' => 'WhatsApp',
            'created_by' => $this->users['warehouse']->id,
        ]);
        $po->lines()->create(['item_id' => $material->id, 'quantity' => 200, 'unit_price' => 2500]);

        $this->actingAs($this->users['production'])->get(route('production.show', $work))
            ->assertOk()
            ->assertSee('PO-UJI-TELAT')
            ->assertSee('melewati tenggat bahan')
            ->assertDontSee('37 lembar')
            ->assertDontSee('Tersedia bebas');

        $this->actingAs($this->users['production'])->get(route('schedule.index'))
            ->assertOk()
            ->assertSee('PO-UJI-TELAT')
            ->assertSee('lewat tenggat');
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
            ->assertDontSee('<small>Jadwal produksi</small>', false)
            ->assertDontSee('Lihat jadwal produksi');
    }
}

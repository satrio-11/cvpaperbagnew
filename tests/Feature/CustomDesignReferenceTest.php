<?php

namespace Tests\Feature;

use App\Models\Agreement;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Order;
use App\Models\ProductionRequest;
use App\Models\ScheduleResource;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\Access;
use App\Support\DesignReferenceSamples;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomDesignReferenceTest extends TestCase
{
    use RefreshDatabase;

    private array $users = [];

    private Customer $customer;

    private Item $boxProduct;

    private Item $bagProduct;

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
                'active' => true,
            ]);
        }

        $this->customer = Customer::create([
            'name' => 'Kopi Senja Nusantara',
            'phone' => '081234567890',
            'address' => 'Jl. Malioboro No. 10, Yogyakarta',
        ]);

        $this->boxProduct = Item::create([
            'code' => 'BOX-01',
            'name' => 'Kotak Kemasan Pizza',
            'kind' => 'product',
            'unit' => 'pcs',
            'price' => 3500,
            'active' => true,
            'catalog_metadata' => ['categories' => ['box-custom']],
        ]);

        $this->bagProduct = Item::create([
            'code' => 'BAG-01',
            'name' => 'Paperbag Kraft Medium',
            'kind' => 'product',
            'unit' => 'pcs',
            'price' => 2500,
            'stock' => 200,
            'active' => true,
            'stock_verified_at' => now(),
            'price_verified_at' => now(),
        ]);

        ScheduleResource::create(['name' => 'Lini Utama', 'notes' => 'Kapasitas standar pengujian.']);
    }

    private function baseCustomPayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'operation_token' => (string) Str::uuid(),
            'type' => 'custom',
            'customer_id' => $this->customer->id,
            'delivery_method' => 'pickup',
            'due_date' => today()->addDays(7)->toDateString(),
            'quantity' => 500,
            'unit_price' => 4000,
            'specification' => [
                'material' => 'Kraft Paper',
                'grammage' => 150,
                'length_cm' => 25,
                'width_cm' => 12,
                'height_cm' => 32,
                'print_type' => 'Cetak logo',
                'print_color' => '1 warna',
                'handle' => 'Tali kertas pilin',
                'finishing' => 'Lipat & lem standar',
            ],
        ], $overrides);
    }

    public function test_custom_order_without_references_composes_split_specs_and_allows_no_handle_for_box(): void
    {
        $this->actingAs($this->users['sales'])
            ->post(route('orders.store'), $this->baseCustomPayload())
            ->assertSessionHasNoErrors();

        $bag = Order::latest('id')->firstOrFail();
        $this->assertSame('25 × 12 × 32 cm', $bag->specification['dimensions']);
        $this->assertSame('Cetak logo — 1 warna', $bag->specification['print']);
        $this->assertSame('Tali kertas pilin', $bag->specification['handle']);
        $this->assertEmpty($bag->designReferences()['files']);
        $this->assertNull($bag->draft_design_path);
        $this->assertSame(0, $bag->agreements()->count());
        $this->assertSame('Menunggu kesepakatan', $bag->label);

        // Box reference does NOT force handle input
        $boxPayload = $this->baseCustomPayload([
            'operation_token' => (string) Str::uuid(),
            'produk_acuan_id' => $this->boxProduct->id,
        ]);
        unset($boxPayload['specification']['handle']);
        $this->post(route('orders.store'), $boxPayload)->assertSessionHasNoErrors();
        $box = Order::latest('id')->firstOrFail();
        $this->assertSame('Tanpa tali', $box->specification['handle']);
    }

    public function test_expo_sample_references_attach_privately_and_are_blocked_outside_expo_mode(): void
    {
        config(['app.demo_mode' => false, 'app.expo_quick_login' => false]);
        $this->assertFalse(DesignReferenceSamples::enabled());

        $this->actingAs($this->users['sales'])
            ->get(route('orders.create', ['type' => 'custom']))
            ->assertOk()
            ->assertDontSee('Gunakan contoh referensi');

        $this->post(route('orders.store'), $this->baseCustomPayload([
            'sample_references' => ['logo-kedai-kopi'],
        ]))->assertSessionHasErrors('sample_references');
        $this->assertDatabaseCount('pesanan', 0);

        config(['app.demo_mode' => true, 'app.expo_quick_login' => true]);
        $this->assertTrue(DesignReferenceSamples::enabled());

        $this->get(route('orders.create', ['type' => 'custom']))
            ->assertOk()
            ->assertSee('Gunakan contoh referensi')
            ->assertSee('Referensi desain');

        $this->post(route('orders.store'), $this->baseCustomPayload([
            'operation_token' => (string) Str::uuid(),
            'sample_references' => ['logo-kedai-kopi', 'desain-paperbag-logo'],
            'design_notes' => 'Logo diletakkan di tengah sisi depan.',
        ]))->assertSessionHasNoErrors();

        $order = Order::sole();
        $refs = $order->designReferences();
        $this->assertCount(2, $refs['files']);
        $this->assertSame('sample', $refs['files'][0]['source']);
        $this->assertSame('Logo diletakkan di tengah sisi depan.', $refs['notes']);
        Storage::assertExists($refs['files'][0]['path']);

        // Initial references do NOT count as final agreed design
        $this->assertNull($order->draft_design_path);
        $this->assertSame(0, Agreement::count());
        $this->assertSame('Menunggu kesepakatan', $order->label);

        $this->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Referensi desain awal')
            ->assertSee('Belum menjadi desain final')
            ->assertSee('Contoh referensi')
            ->assertSee('Logo diletakkan di tengah sisi depan.');
    }

    public function test_custom_upload_references_and_production_access_isolation(): void
    {
        config(['app.demo_mode' => true, 'app.expo_quick_login' => true]);

        $this->actingAs($this->users['sales'])
            ->post(route('orders.store'), $this->baseCustomPayload([
                'design_references' => [
                    UploadedFile::fake()->image('logo-pelanggan.png', 200, 120),
                    UploadedFile::fake()->create('brief-desain.pdf', 120, 'application/pdf'),
                ],
                'sample_references' => ['motif-kemasan'],
                'design_notes' => 'Gunakan nuansa cokelat kraft.',
            ]))->assertSessionHasNoErrors();

        $order = Order::sole();
        $refs = $order->designReferences();
        $this->assertCount(3, $refs['files']);
        foreach ($refs['files'] as $file) {
            Storage::assertExists($file['path']);
        }

        // Reject > 6 combined files
        $tooMany = [];
        for ($i = 0; $i < 5; $i++) {
            $tooMany[] = UploadedFile::fake()->image("img-$i.png", 60, 60);
        }
        $this->post(route('orders.store'), $this->baseCustomPayload([
            'operation_token' => (string) Str::uuid(),
            'design_references' => $tooMany,
            'sample_references' => ['logo-kedai-kopi', 'motif-kemasan'],
        ]))->assertSessionHasErrors('design_references');

        // Confirm order and link a WorkOrder so Production can view references
        $order->update(['status' => 'confirmed', 'confirmed_at' => now()]);
        $line = $order->lines()->sole();
        $need = ProductionRequest::create([
            'number' => 'PRD-REF-1',
            'type' => 'custom',
            'order_line_id' => $line->id,
            'item_id' => $line->item_id,
            'quantity' => 500,
            'due_date' => today()->addDays(7),
        ]);
        $work = WorkOrder::create([
            'number' => 'SPK-REF-1',
            'production_request_id' => $need->id,
            'quantity' => 500,
            'start_date' => today(),
            'due_date' => today()->addDays(7),
            'quality_standard' => 'Sesuai acuan warna dan ukuran.',
            'operator_id' => $this->users['operator']->id,
            'created_by' => $this->users['production']->id,
        ]);

        $previewUrl = route('attachments.show', ['design-reference', $order->id, 'index' => 0, 'preview' => 1]);
        $this->actingAs($this->users['sales'])->get($previewUrl)->assertOk();
        $this->actingAs($this->users['production'])->get($previewUrl)->assertOk();
        $this->actingAs($this->users['operator'])->get($previewUrl)->assertOk();
        $this->actingAs($this->users['qc'])->get($previewUrl)->assertOk();

        // Unauthorized roles blocked
        foreach (['warehouse', 'clerk', 'leader', 'assistant', 'admin'] as $role) {
            $this->actingAs($this->users[$role])->get($previewUrl)->assertForbidden();
        }

        // Production views show reference strip
        $this->actingAs($this->users['production'])
            ->get(route('production.show', $work))
            ->assertOk()
            ->assertSee('Referensi desain awal')
            ->assertSee('Gunakan nuansa cokelat kraft.');
    }

    public function test_ready_stock_order_still_works_without_design_reference_fields(): void
    {
        $this->actingAs($this->users['sales'])
            ->post(route('orders.store'), [
                'operation_token' => (string) Str::uuid(),
                'type' => 'ready',
                'customer_id' => $this->customer->id,
                'delivery_method' => 'pickup',
                'due_date' => today()->addDays(2)->toDateString(),
                'lines' => [['item_id' => $this->bagProduct->id, 'quantity' => 10]],
            ])->assertSessionHasNoErrors();

        $ready = Order::sole();
        $this->assertSame('ready', $ready->type);
        $this->assertEquals(25000, $ready->total);
        $this->assertEmpty($ready->designReferences()['files']);
    }
}

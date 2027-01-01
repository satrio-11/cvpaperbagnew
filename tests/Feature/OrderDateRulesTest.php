<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\Order;
use App\Models\ProductionRequest;
use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrderDateRulesTest extends TestCase
{
    use RefreshDatabase;

    private function seedActorsAndProduct(): array
    {
        $sales = User::factory()->create(['role' => 'sales', 'active' => true]);
        $production = User::factory()->create(['role' => 'production', 'active' => true]);
        $customer = Customer::create([
            'name' => 'Toko Uji Tanggal',
            'phone' => '081234567890',
            'address' => 'Jl. Pengujian No. 10',
        ]);
        $product = Item::create([
            'code' => 'PRD-000101',
            'name' => 'Paperbag Uji Tanggal',
            'kind' => 'product',
            'unit' => 'pcs',
            'material' => 'Kraft',
            'dimensions' => '25 × 12 × 32 cm',
            'price' => 5000,
            'stock' => 100,
            'reserved' => 0,
            'active' => true,
            'stock_verified_at' => now(),
            'price_verified_at' => now(),
        ]);

        return [$sales, $production, $customer, $product];
    }

    public function test_create_form_removes_target_selesai_for_ready_and_keeps_h7_for_custom(): void
    {
        [$sales] = $this->seedActorsAndProduct();
        $res = $this->actingAs($sales)->get(route('orders.create'));
        $res->assertOk();
        $res->assertSee('data-order-date-field', false);
        $res->assertSee('data-default-custom="'.now()->addDays(7)->toDateString().'"', false);
        $res->assertSee('data-default-delivery="'.now()->addDay()->toDateString().'"', false);
        $res->assertSee('Rencana pengambilan');
        $res->assertDontSee('Rencana pengambilan (opsional)');
    }

    public function test_ready_pickup_date_is_required_flexible_and_creates_no_schedule(): void
    {
        [$sales, , $customer, $product] = $this->seedActorsAndProduct();

        $this->actingAs($sales)->post(route('orders.store'), [
            'operation_token' => (string) Str::uuid(),
            'type' => 'ready',
            'customer_id' => $customer->id,
            'delivery_method' => 'pickup',
            'due_date' => '',
            'lines' => [['item_id' => $product->id, 'quantity' => 5]],
        ])->assertSessionHasErrors('due_date');

        $pickupDate = now()->addDays(4)->toDateString();
        $this->actingAs($sales)->post(route('orders.store'), [
            'operation_token' => (string) Str::uuid(),
            'type' => 'ready',
            'customer_id' => $customer->id,
            'delivery_method' => 'pickup',
            'due_date' => $pickupDate,
            'lines' => [['item_id' => $product->id, 'quantity' => 5]],
        ])->assertRedirect();

        $order = Order::latest('id')->firstOrFail();
        $this->assertSame($pickupDate, $order->due_date?->toDateString());
        $this->assertSame('Rencana pengambilan', $order->date_label);
        $this->assertSame(0, ScheduleSlot::count());
        $this->assertSame(0, ProductionRequest::count());

        $this->actingAs($sales)->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Rencana pengambilan')
            ->assertSee($order->due_date->translatedFormat('d M Y'));

        $this->actingAs($sales)->get(route('orders.index'))
            ->assertOk()
            ->assertSee('Tenggat / rencana');

        $this->actingAs($sales)->get(route('documents.show', ['quotation', $order->id]))
            ->assertOk()
            ->assertSee('Rencana pengambilan: '.$order->due_date->format('d/m/Y'));
    }

    public function test_ready_delivery_requires_date_and_does_not_create_schedule_when_stock_sufficient(): void
    {
        [$sales, , $customer, $product] = $this->seedActorsAndProduct();

        $this->actingAs($sales)->post(route('orders.store'), [
            'operation_token' => (string) Str::uuid(),
            'type' => 'ready',
            'customer_id' => $customer->id,
            'delivery_method' => 'delivery',
            'address' => 'Jl. Pengiriman No. 5',
            'ongkos_kirim' => 25000,
            'due_date' => '',
            'lines' => [['item_id' => $product->id, 'quantity' => 10]],
        ])->assertSessionHasErrors('due_date');

        $shipDate = now()->addDay()->toDateString();
        $this->actingAs($sales)->post(route('orders.store'), [
            'operation_token' => (string) Str::uuid(),
            'type' => 'ready',
            'customer_id' => $customer->id,
            'delivery_method' => 'delivery',
            'address' => 'Jl. Pengiriman No. 5',
            'ongkos_kirim' => 25000,
            'due_date' => $shipDate,
            'lines' => [['item_id' => $product->id, 'quantity' => 10]],
        ])->assertRedirect();

        $order = Order::latest('id')->firstOrFail();
        $this->assertSame($shipDate, $order->due_date?->toDateString());
        $this->assertSame('Rencana pengiriman', $order->date_label);
        $this->assertSame(0, ScheduleSlot::count());
        $this->assertSame(0, ProductionRequest::count());

        $this->actingAs($sales)->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Rencana pengiriman');
    }

    public function test_restock_waiting_order_shows_production_schedule_estimate(): void
    {
        [$sales, $production, $customer, $product] = $this->seedActorsAndProduct();
        $product->update(['stock' => 2]);

        $order = Order::create([
            'number' => 'SO-RST-001',
            'type' => 'ready',
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'address' => '',
            'delivery_method' => 'pickup',
            'title' => 'Restock Wait Test',
            'status' => 'draft',
            'due_date' => null,
            'waiting_stock' => true,
            'total' => 50000,
            'deposit_percent' => 100,
            'created_by' => $sales->id,
        ]);
        $order->lines()->create([
            'item_id' => $product->id,
            'name' => $product->name,
            'quantity' => 10,
            'unit_price' => 5000,
        ]);

        $req = ProductionRequest::create([
            'number' => 'KEB-RST-001',
            'type' => 'restock',
            'item_id' => $product->id,
            'quantity' => 20,
            'due_date' => now()->addDays(5)->toDateString(),
        ]);
        $resource = ScheduleResource::create([
            'name' => 'Lini Lipat A',
            'notes' => 'Sumber uji',
            'active' => true,
        ]);
        $slotEnd = now()->addDays(4)->startOfDay();
        ScheduleSlot::create([
            'schedule_resource_id' => $resource->id,
            'production_request_id' => $req->id,
            'start_date' => now()->addDays(2)->toDateString(),
            'end_date' => $slotEnd->toDateString(),
            'material_due_date' => now()->addDay()->toDateString(),
            'status' => 'confirmed',
            'created_by' => $production->id,
            'confirmed_by' => $production->id,
            'reason' => 'Jadwal restock uji',
        ]);

        $this->actingAs($sales)->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Estimasi tersedia')
            ->assertSee('Est. '.$slotEnd->translatedFormat('d M Y'))
            ->assertSee('Estimasi jadwal produksi');

        $this->actingAs($sales)->get(route('documents.show', ['quotation', $order->id]))
            ->assertOk()
            ->assertSee('Estimasi tersedia: '.$slotEnd->format('d/m/Y'));

        // Date alone must never auto-complete an order
        $order->update(['due_date' => now()->subDay()->toDateString()]);
        $this->assertFalse($order->fresh()->completeWhenFulfilled());
        $this->assertSame('draft', $order->fresh()->status);
    }

    public function test_custom_requires_target_selesai_and_revise_follows_method_rules(): void
    {
        [$sales, , $customer, $product] = $this->seedActorsAndProduct();

        $this->actingAs($sales)->post(route('orders.store'), [
            'operation_token' => (string) Str::uuid(),
            'type' => 'custom',
            'customer_id' => $customer->id,
            'delivery_method' => 'pickup',
            'due_date' => '',
            'quantity' => 100,
            'unit_price' => 5000,
            'specification' => [
                'material' => 'Kraft',
                'grammage' => 150,
                'length_cm' => 25,
                'width_cm' => 12,
                'height_cm' => 32,
                'print_type' => 'Sablon',
                'handle' => 'Tali kertas',
                'finishing' => 'Doff',
            ],
        ])->assertSessionHasErrors('due_date');

        // Ready delivery -> revise to pickup with empty date succeeds
        $order = Order::create([
            'number' => 'SO-REV-001',
            'type' => 'ready',
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'address' => 'Jl. Lama',
            'delivery_method' => 'delivery',
            'ongkos_kirim' => 25000,
            'title' => 'Revise Date Test',
            'status' => 'draft',
            'due_date' => now()->addDay()->toDateString(),
            'total' => 50000,
            'deposit_percent' => 100,
            'created_by' => $sales->id,
        ]);
        $line = $order->lines()->create([
            'item_id' => $product->id,
            'name' => $product->name,
            'quantity' => 5,
            'unit_price' => 5000,
        ]);

        $this->actingAs($sales)->post(route('orders.action', [$order, 'revise-order']), [
            'operation_token' => (string) Str::uuid(),
            'lines' => [['line_id' => $line->id, 'quantity' => 5]],
            'delivery_method' => 'pickup',
            'due_date' => '',
            'reason' => 'Pelanggan ingin ambil sendiri',
            'disetujui_pelanggan' => '1',
        ])->assertSessionHasErrors('due_date');

        $newPickupDate = now()->addDays(2)->toDateString();
        $this->actingAs($sales)->post(route('orders.action', [$order, 'revise-order']), [
            'operation_token' => (string) Str::uuid(),
            'lines' => [['line_id' => $line->id, 'quantity' => 5]],
            'delivery_method' => 'pickup',
            'due_date' => $newPickupDate,
            'reason' => 'Pelanggan ingin ambil sendiri pada tanggal dipilih',
            'disetujui_pelanggan' => '1',
        ])->assertRedirect();

        $this->assertSame($newPickupDate, $order->fresh()->due_date?->toDateString());

        // Revise back to delivery without date fails
        $this->actingAs($sales)->post(route('orders.action', [$order->fresh(), 'revise-order']), [
            'operation_token' => (string) Str::uuid(),
            'lines' => [['line_id' => $line->id, 'quantity' => 5]],
            'delivery_method' => 'delivery',
            'address' => 'Jl. Baru No. 9',
            'ongkos_kirim' => 25000,
            'due_date' => '',
            'reason' => 'Pelanggan minta diantar perusahaan',
            'disetujui_pelanggan' => '1',
        ])->assertSessionHasErrors('due_date');
    }
}

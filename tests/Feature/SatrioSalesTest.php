<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\Order;
use App\Models\User;
use App\Services\Sales;
use App\Services\Ledger;
use App\Services\Warehouse;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SatrioSalesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::put('custom_price', 4000);
        Settings::put('discount_percent', 5);
        Settings::put('deposit_percent', 50);
    }

    public function test_sales_cannot_open_internal_production_schedule(): void
    {
        $user = User::factory()->create(['role' => 'sales']);

        $this->actingAs($user)->get('/jadwal-produksi')->assertForbidden();
        $this->get(route('orders.create'))->assertOk()->assertDontSee('/jadwal-produksi', false);
    }

    public function test_custom_selects_master_variant_and_rejects_unlisted_grammage(): void
    {
        $buyer = Customer::create(['name' => 'Pembeli varian']);
        $paper = Item::create(['code' => 'BAHAN-150', 'name' => 'Kertas Kraft 150 gsm', 'kind' => 'material', 'unit' => 'lembar']);
        $spec = ['material' => 'Kraft', 'grammage' => 150, 'dimensions' => '25 × 12 × 32 cm', 'handle' => 'Tanpa tali',
            'finishing' => 'Tanpa laminasi', 'print' => 'Satu warna', 'material_item_id' => $paper->id];
        $product = Item::create(['code' => 'ACUAN-150', 'name' => 'Acuan 150', 'kind' => 'product', 'spesifikasi_bom' => $spec]);
        $product->bom()->create(['material_id' => $paper->id, 'per_unit' => 1]);
        $input = ['operation_token' => (string) Str::uuid(), 'customer_id' => $buyer->id, 'type' => 'custom', 'title' => 'Varian uji',
            'due_date' => today()->addDays(10)->toDateString(), 'delivery_method' => 'pickup', 'produk_acuan_id' => $product->id,
            'quantity' => 200, 'unit_price' => 5500, 'specification' => array_replace($spec, ['grammage' => 230])];
        $user = User::factory()->create(['role' => 'sales']);

        $this->actingAs($user)->get(route('orders.create'))->assertOk()->assertSee('Acuan 150')->assertSee('Tanpa tali');
        $this->post(route('orders.store'), $input)->assertSessionHasErrors('specification.material');
        $this->assertDatabaseCount('orders', 0);
        $input['specification'] = array_replace($spec, ['material' => '  KRAFT ', 'dimensions' => '25,0 x 12.00 x 32 cm',
            'material_item_id' => 999999]);
        $this->post(route('orders.store'), $input)->assertSessionHasNoErrors();
        $order = Order::sole();
        $this->assertSame($paper->id, $order->specification['material_item_id']);
        $this->assertSame('25x12x32 cm', $order->specification['dimensions']);
        $this->assertSame($product->id, $order->specification['master_product_id']);
        $product->update(['spesifikasi_bom' => array_replace($spec, ['grammage' => 200])]);
        $this->assertSame(150, $order->fresh()->specification['grammage']);
    }

    public function test_ready_stock_reads_snapshot_and_pickup_authorization_without_entering_buyer_name_again(): void
    {
        $buyer = Customer::create(['name' => 'Pembeli pada transaksi']);
        $user = User::factory()->create(['role' => 'sales']);
        $warehouseUser = User::factory()->create(['role' => 'clerk']);
        $product = Item::create(['code' => 'READY-UJI', 'name' => 'Tas Siap', 'kind' => 'product', 'price' => 2500]);
        DB::transaction(fn () => Ledger::move($warehouseUser, $product, 100, 'Saldo awal', 'UJI', 'satrio-stock'));
        $sales = new Sales($user);
        $order = Order::findOrFail($sales->create(['customer_id' => $buyer->id, 'type' => 'ready', 'title' => 'Ready uji',
            'due_date' => today(), 'delivery_method' => 'pickup', 'lines' => [['item_id' => $product->id, 'quantity' => 50]]], (string) Str::uuid()));
        $buyer->update(['name' => 'Nama master setelah revisi']);
        $this->actingAs($user)->get(route('orders.show', $order))->assertOk()
            ->assertSee('Pembeli pada transaksi')->assertDontSee('Spesifikasi &amp; kesepakatan', false);
        $sales->payment($order, ['amount' => 125000, 'method' => 'transfer', 'reference' => 'LUNAS-UJI'], (string) Str::uuid(), true);
        $sales->confirm($order, (string) Str::uuid());
        $sales->issuePickupAuthorization($order, (string) Str::uuid());
        $this->actingAs($warehouseUser)->get(route('orders.show', $order))->assertOk()->assertSee('Pembeli pada transaksi')
            ->assertSee('Diwakilkan')->assertDontSee('Nama master setelah revisi');

        (new Warehouse($warehouseUser))->ship($order, ['pickup_delegate' => true, 'alternate_recipient' => 'Pengambil yang diwakilkan',
            'lines' => [['line_id' => $order->lines()->sole()->id, 'quantity' => 20]]], (string) Str::uuid());
        $shipment = $order->shipments()->sole();
        $this->assertSame('Pengambil yang diwakilkan', $shipment->recipient);
        $this->assertFalse($shipment->awaiting_receipt);
        $this->assertSame('serah_fisik', $shipment->sumber_konfirmasi);
        (new Warehouse($warehouseUser))->ship($order, [
            'lines' => [['line_id' => $order->lines()->sole()->id, 'quantity' => 30]],
        ], (string) Str::uuid());
        $this->assertSame('Pembeli pada transaksi', $order->shipments()->latest('id')->first()->recipient);
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertEquals(50, $product->fresh()->stock);
        $this->get(route('documents.show', ['delivery', $shipment->id]))->assertOk()->assertSee('Pembeli pada transaksi');
    }

    public function test_draft_custom_can_become_ready_stock_without_losing_original_line_or_requiring_a_schedule(): void
    {
        [$sales, $data] = $this->customQuote(5500);
        $order = Order::findOrFail($sales->create($data, (string) Str::uuid()));
        $original = $order->lines()->sole();
        $item = Item::create(['code' => 'READY-GANTI', 'name' => 'Barang pengganti', 'kind' => 'product', 'price' => 4000]);
        $sales->convertDraftToReady($order, [['item_id' => $item->id, 'quantity' => 5]], (string) Str::uuid());

        $order->refresh();
        $this->assertSame('ready', $order->type);
        $this->assertFalse((bool) $order->requires_schedule);
        $this->assertNull($order->specification);
        $this->assertFalse((bool) $original->fresh()->active);
        $this->assertSame(40000, $order->confirmation_amount);
        $this->assertDatabaseHas('schedule_slots', ['order_id' => $order->id, 'status' => 'cancelled']);
    }

    public function test_custom_uses_negotiated_price_and_charges_shipping_once(): void
    {
        [$sales, $data] = $this->customQuote(5500);
        $order = Order::findOrFail($sales->create($data, (string) Str::uuid()));

        $this->assertEquals(4000, $order->official_unit_price);
        $this->assertEquals(5500, $order->lines()->firstOrFail()->unit_price);
        $this->assertSame(1100000, $order->subtotal_produk);
        $this->assertSame(550000, $order->confirmation_amount);

        $sales->payment($order, ['amount' => 550000, 'method' => 'transfer', 'reference' => 'DP-UJI'], (string) Str::uuid(), true);
        $this->assertSame(570000, $order->fresh()->outstanding);

        $sales->revise($order, ['specification' => $data['specification'], 'unit_price' => 10000,
            'reason' => 'Perubahan harga sebelum disepakati'], (string) Str::uuid());
        $this->assertSame(2000000, $order->fresh()->subtotal_produk);
        $this->assertEquals(2020000, $order->fresh()->total);
    }

    #[DataProvider('invalidCustomPrices')]
    public function test_custom_rejects_invalid_prices_before_creating_an_order(int $price): void
    {
        [$sales, $data] = $this->customQuote($price);

        try {
            $sales->create($data, (string) Str::uuid());
            $this->fail('Harga satuan seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('unit_price', $exception->errors());
            $this->assertDatabaseCount('orders', 0);
        }
    }

    public static function invalidCustomPrices(): array
    {
        return [[-1], [0], [3799], [PHP_INT_MAX]];
    }

    private function customQuote(int $price): array
    {
        $user = User::factory()->create(['role' => 'sales']);
        $customer = Customer::create(['name' => 'Pembeli simulasi', 'address' => 'Alamat simulasi']);

        return [new Sales($user), ['type' => 'custom', 'customer_id' => $customer->id,
            'title' => 'Pesanan simulasi', 'quantity' => 200, 'unit_price' => $price,
            'due_date' => today()->addDays(10), 'delivery_method' => 'delivery', 'ongkos_kirim' => 20000,
            'specification' => ['material' => 'Kraft', 'grammage' => 150, 'dimensions' => '25x12x32',
                'print' => 'Logo', 'handle' => 'Pilin', 'finishing' => 'Tanpa laminasi']]];
    }
}

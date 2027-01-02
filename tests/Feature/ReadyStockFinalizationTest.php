<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Ledger;
use App\Services\Sales;
use App\Support\Access;
use App\Support\SampleDeliveryProof;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReadyStockFinalizationTest extends TestCase
{
    use RefreshDatabase;

    private array $users = [];

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['app.demo_mode' => true, 'app.expo_quick_login' => true]);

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
            'name' => 'Kedai Kopi Nusantara',
            'phone' => '081234567890',
            'address' => 'Jl. Malioboro No. 1, Yogyakarta',
        ]);
    }

    public function test_product_master_auto_generates_sequential_codes_and_stores_split_dimensions(): void
    {
        $this->actingAs($this->users['sales'])->get(route('master.create', 'products'))
            ->assertOk()
            ->assertSee('Dibuat otomatis (contoh: PRD-000001)')
            ->assertDontSee('Lokasi penyimpanan')
            ->assertDontSee('Satu data, banyak proses');

        $this->post(route('master.save', 'products'), [
            'name' => 'Paperbag Kraft A',
            'color' => 'kraft',
            'material' => 'Kraft Paper',
            'length_cm' => 25,
            'width_cm' => 12.5,
            'height_cm' => 32,
            'active' => 1,
        ])->assertSessionHasNoErrors();

        $p1 = Item::where('name', 'Paperbag Kraft A')->sole();
        $this->assertSame('PRD-000001', $p1->code);
        $this->assertSame('pcs', $p1->unit);
        $this->assertSame('25 × 12.5 × 32 cm', $p1->dimensions);
        $this->assertSame('Gudang utama', $p1->location);

        // Editing name does not change code
        $this->post(route('master.save', ['products', $p1->id]), [
            'name' => 'Paperbag Kraft A Revisi',
            'color' => 'navy',
            'active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('PRD-000001', $p1->fresh()->code);

        // Next product increments sequence
        $this->post(route('master.save', 'products'), [
            'name' => 'Paperbag Kraft B',
            'color' => 'cream',
            'active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('PRD-000002', Item::where('name', 'Paperbag Kraft B')->sole()->code);
    }

    public function test_unified_revise_order_nota_pesanan_and_five_stage_ready_tracking(): void
    {
        $product = Item::create([
            'code' => 'PRD-000010',
            'name' => 'Paperbag Standar',
            'kind' => 'product',
            'unit' => 'pcs',
            'price' => 2500,
            'stock' => 0,
            'active' => true,
            'stock_verified_at' => now(),
            'price_verified_at' => now(),
        ]);
        Ledger::move($this->users['warehouse'], $product, 200, 'Saldo awal', 'INIT', (string) Str::uuid());

        $sales = new Sales($this->users['sales']);
        $order = Order::findOrFail($sales->create([
            'customer_id' => $this->customer->id,
            'type' => 'ready',
            'title' => 'Ready Uji Final',
            'delivery_method' => 'delivery',
            'address' => 'Jl. Pengantaran No. 5',
            'ongkos_kirim' => 20000,
            'due_date' => today()->addDays(2)->toDateString(),
            'lines' => [['item_id' => $product->id, 'quantity' => 100]],
        ], (string) Str::uuid()));

        // Detail page shows simplified 5-stage tracking, Nota pesanan, and Revisi pesanan
        $this->actingAs($this->users['sales'])->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Pelacakan pesanan')
            ->assertDontSee('Pelacakan Pesanan End-to-End')
            ->assertSee('1. Pesanan dibuat')
            ->assertSee('5. Pesanan selesai')
            ->assertSee('Nota pesanan')
            ->assertDontSee('Penawaran')
            ->assertSee('Revisi pesanan');

        // Nota pesanan displays logo, company header, and payment status Belum dibayar
        $this->get(route('documents.show', ['quotation', $order->id]))
            ->assertOk()
            ->assertSee('Nota pesanan')
            ->assertSee('Belum dibayar')
            ->assertSee('data:image/png;base64,', false);

        // Unified revise: reduce qty 100 -> 60 and switch delivery -> pickup (zeros shipping fee!)
        $line = $order->lines()->sole();
        $this->post(route('orders.action', [$order, 'revise-order']), [
            'operation_token' => (string) Str::uuid(),
            'lines' => [['line_id' => $line->id, 'quantity' => 60]],
            'delivery_method' => 'pickup',
            'due_date' => today()->addDays(3)->toDateString(),
            'notes' => 'Diambil langsung oleh pelanggan',
            'reason' => 'Pelanggan mengurangi jumlah dan mengambil sendiri.',
            'disetujui_pelanggan' => 1,
        ])->assertSessionHasNoErrors();

        $order = $order->fresh();
        $this->assertSame('pickup', $order->delivery_method);
        $this->assertSame(0, $order->ongkos_kirim);
        $this->assertEquals(150000, $order->total);
        $this->assertSame(60, (int) $order->lines()->sole()->quantity);
        $this->assertSame(1, $order->revisions()->count());

        // Halaman detail tetap terbuka dan menampilkan riwayat revisi Ready Stock.
        $this->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Riwayat revisi pesanan')
            ->assertSee('Pelanggan mengurangi jumlah dan mengambil sendiri.')
            ->assertDontSee('Peninjauan perubahan Custom');
    }

    public function test_head_of_warehouse_cannot_ship_while_clerk_can_with_sample_proof(): void
    {
        $product = Item::create([
            'code' => 'PRD-000020',
            'name' => 'Paperbag Delivery',
            'kind' => 'product',
            'unit' => 'pcs',
            'price' => 2500,
            'stock' => 0,
            'active' => true,
            'stock_verified_at' => now(),
            'price_verified_at' => now(),
        ]);
        Ledger::move($this->users['warehouse'], $product, 200, 'Saldo awal', 'INIT2', (string) Str::uuid());

        $sales = new Sales($this->users['sales']);
        $order = Order::findOrFail($sales->create([
            'customer_id' => $this->customer->id,
            'type' => 'ready',
            'title' => 'Ready Delivery',
            'delivery_method' => 'delivery',
            'address' => 'Jl. Pengantaran No. 9',
            'ongkos_kirim' => 20000,
            'due_date' => today()->addDays(2)->toDateString(),
            'lines' => [['item_id' => $product->id, 'quantity' => 50]],
        ], (string) Str::uuid()));
        $sales->payment($order, ['amount' => 145000, 'kind' => 'receipt', 'method' => 'transfer'], (string) Str::uuid(), true);
        $sales->confirm($order, (string) Str::uuid());

        $line = $order->lines()->sole();
        $payload = [
            'operation_token' => (string) Str::uuid(),
            'recipient' => 'Budi Santoso',
            'nama_kurir' => 'Andi Kurir',
            'use_sample_proof' => 1,
            'lines' => [['line_id' => $line->id, 'quantity' => 50]],
        ];

        // Kepala Gudang MUST be blocked on backend & UI
        $this->actingAs($this->users['warehouse'])->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Langkah berikutnya: Kirim barang ke pelanggan')
            ->assertSee('Menunggu Petugas Gudang')
            ->assertDontSee('Catat barang keluar');
        $this->actingAs($this->users['warehouse'])->post(route('warehouse.ship', $order), $payload)->assertForbidden();
        $this->actingAs($this->users['warehouse'])->post(route('warehouse.ship.preview', $order), $payload)->assertForbidden();
        $this->actingAs($this->users['warehouse'])->get(route('warehouse.ship.sample-proof', $order))->assertForbidden();

        // Petugas Gudang requires courier name for company delivery
        $this->actingAs($this->users['clerk'])->post(route('warehouse.ship', $order), array_diff_key($payload, ['nama_kurir' => true]))
            ->assertSessionHasErrors('nama_kurir');

        // Sample proof PNG endpoint works in demo/testing, blocked otherwise
        $res = $this->actingAs($this->users['clerk'])->get(route('warehouse.ship.sample-proof', $order))->assertOk();
        $this->assertSame('image/png', $res->headers->get('Content-Type'));
        $this->assertStringStartsWith("\x89PNG", $res->getContent());

        config(['app.demo_mode' => false, 'app.expo_quick_login' => false]);
        $this->assertFalse(SampleDeliveryProof::enabled());
        $this->actingAs($this->users['clerk'])->get(route('warehouse.ship.sample-proof', $order))->assertForbidden();
        config(['app.demo_mode' => true, 'app.expo_quick_login' => true]);

        // Clerk ships with sample proof -> stock decreases once, status Dikirim
        $this->actingAs($this->users['clerk'])->post(route('warehouse.ship', $order), $payload)->assertSessionHasNoErrors();
        $this->assertEquals(150, $product->fresh()->stock);
        $this->assertSame('Dikirim', $order->fresh()->label);
        $shipment = Shipment::where('order_id', $order->id)->sole();
        Storage::assertExists($shipment->bukti_keluar_path);

        // Delivery note has official logo and NO prices
        $sjHtml = $this->actingAs($this->users['clerk'])->get(route('documents.show', ['delivery', $shipment->id]))->assertOk()->getContent();
        $this->assertStringContainsString('data:image/png;base64,', $sjHtml);
        $this->assertStringNotContainsString('Rp145.000', $sjHtml);
        $this->assertStringContainsString('Andi Kurir', $sjHtml);

        // Sales confirms receipt using sample proof -> order completed, stock stays 150
        $this->actingAs($this->users['sales'])->post(route('shipments.received', $shipment), [
            'operation_token' => (string) Str::uuid(),
            'diterima_oleh' => 'Budi Santoso',
            'tanggal_diterima' => today()->toDateString(),
            'use_sample_proof' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertEquals(150, $product->fresh()->stock);
    }
}

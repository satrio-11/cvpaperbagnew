<?php

namespace Tests\Feature;

use App\Models\Agreement;
use App\Models\Bom;
use App\Models\Customer;
use App\Models\Item;
use App\Models\MaterialAddition;
use App\Models\MaterialReturn;
use App\Models\Order;
use App\Models\PriceProposal;
use App\Models\ProductionRequest;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReceipt;
use App\Models\Shipment;
use App\Models\ShipmentLine;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Ledger;
use App\Services\Production;
use App\Services\Reports;
use App\Services\Sales;
use App\Services\Warehouse;
use App\Support\Access;
use App\Support\MaterialPurchasePlan;
use App\Support\OrderNextStep;
use App\Support\MaterialRecommendation;
use App\Support\Settings;
use App\Support\ShippingTerms;
use App\Support\StockPlan;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OperationalFlowTest extends TestCase
{
    use RefreshDatabase;

    private array $users;

    private Customer $customer;

    private Supplier $supplier;

    private Item $product;

    private Item $material;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        foreach (Access::ROLES as $role => $label) {
            $this->users[$role] = User::create(['name' => $label, 'email' => $role.'@test.test', 'role' => $role, 'password' => 'test-password']);
        }
        $this->customer = Customer::create(['name' => 'Pelanggan Uji', 'address' => 'Alamat uji']);
        $this->supplier = Supplier::create(['name' => 'Supplier Uji']);
        $this->product = Item::create(['code' => 'KRAFT', 'name' => 'Paperbag Kraft', 'kind' => 'product', 'price' => 2500, 'minimum' => 120, 'target' => 200]);
        $this->material = Item::create(['code' => 'BAHAN', 'name' => 'Kraft 150 gsm', 'kind' => 'material', 'unit' => 'lembar']);
        DB::transaction(function () {
            Ledger::move($this->users['warehouse'], $this->product, 200, 'Saldo awal', 'OPEN', 'open-product');
            Ledger::move($this->users['warehouse'], $this->material, 300, 'Saldo awal', 'OPEN', 'open-material');
        });
        foreach (['custom_price' => 4000, 'discount_percent' => 5, 'deposit_percent' => 50, 'purchase_limit' => 0] as $k => $v) {
            Settings::put($k, $v);
        }
    }

    private function token(): string
    {
        return (string) Str::uuid();
    }

    private function sales(): Sales
    {
        return new Sales($this->users['sales']);
    }

    private function warehouse(): Warehouse
    {
        return new Warehouse($this->users['clerk']);
    }

    private function production(): Production
    {
        return new Production($this->users['production']);
    }

    private function operator(): Production
    {
        return new Production($this->users['operator']);
    }

    private function qc(): Production
    {
        return new Production($this->users['qc']);
    }

    private function ready(int $qty = 100, array $shipping = []): Order
    {
        return Order::find($this->sales()->create($shipping + ['customer_id' => $this->customer->id, 'type' => 'ready', 'address' => 'Alamat snapshot',
            'delivery_method' => 'pickup', 'title' => 'Ready Stock uji', 'due_date' => today()->addDays(7)->toDateString(),
            'lines' => [['item_id' => $this->product->id, 'quantity' => $qty]]], $this->token()));
    }

    private function custom(int $qty = 500, array $shipping = []): Order
    {
        return Order::find($this->sales()->create($shipping + ['customer_id' => $this->customer->id, 'type' => 'custom', 'address' => 'Alamat snapshot',
            'delivery_method' => 'pickup', 'title' => 'Custom uji', 'due_date' => today()->addDays(7)->toDateString(), 'quantity' => $qty, 'unit_price' => 4000,
            'specification' => ['material' => 'Kraft', 'grammage' => 150, 'dimensions' => '25x12x32', 'print' => 'Logo', 'handle' => 'Pilin', 'finishing' => 'Tanpa laminasi']], $this->token()));
    }

    public function test_custom_order_suggests_catalog_title_and_accepts_price_above_the_tariff(): void
    {
        $specification = ['material' => 'Kraft', 'grammage' => 150, 'dimensions' => '25 × 12 × 32 cm',
            'print' => 'Logo 1 warna', 'handle' => 'Tali kertas pilin', 'finishing' => 'Tanpa laminasi'];
        $this->product->update(['spesifikasi_bom' => $specification]);
        Item::create(['code' => 'TALI', 'name' => 'Tali katun', 'kind' => 'material']);
        Item::create(['code' => 'TALI-LAMA', 'name' => 'Tali arsip', 'kind' => 'material', 'active' => false]);

        $this->actingAs($this->users['sales'])->get(route('orders.create', ['type' => 'custom', 'produk_acuan_id' => $this->product->id]))
            ->assertOk()->assertSee('id="custom-handle"', false)->assertSee('Tali katun')->assertSee('Tali kertas pilin')->assertDontSee('Tali arsip')
            ->assertSee('data-product-name="Paperbag Kraft"', false)->assertSee('Batas bawah sesuai kebijakan: Rp3.800/pcs.');

        $payload = ['type' => 'custom', 'customer_id' => $this->customer->id, 'delivery_method' => 'pickup',
            'due_date' => today()->addWeek()->toDateString(), 'produk_acuan_id' => $this->product->id,
            'quantity' => 100, 'specification' => $specification];
        $this->post(route('orders.store'), $payload + ['operation_token' => $this->token(), 'unit_price' => 3799])
            ->assertSessionHasErrors(['unit_price' => 'Harga satuan minimal Rp3.800 per pcs sesuai batas diskon.']);
        $this->post(route('orders.store'), $payload + ['operation_token' => $this->token(), 'unit_price' => '9007199254740991'])
            ->assertSessionHasErrors('unit_price');
        $this->assertDatabaseCount('pesanan', 0);

        $response = $this->post(route('orders.store'), $payload + ['operation_token' => $this->token(), 'unit_price' => 5000]);
        $order = Order::sole();
        $response->assertRedirect(route('orders.show', $order));
        $this->assertSame($this->product->name, $order->title);
        $this->assertSame($this->customer->name, $order->customer_name);
        $this->assertEquals(4000, $order->official_unit_price);
        $this->assertEquals(500000, $order->total);
        $this->assertSame(250000, $order->confirmation_amount);

        $this->post(route('orders.action', [$order, 'revise']), $payload + ['operation_token' => $this->token(),
            'unit_price' => 10000, 'reason' => 'Harga baru disepakati pelanggan.'])->assertSessionHasNoErrors();
        $this->assertEquals(1000000, $order->fresh()->total);

        // Catalog product without saved BOM/master specs still exposes a 6-field template spec
        $pizza = Item::create([
            'code' => 'WEB-200',
            'name' => 'Kotak Kemasan Pizza',
            'kind' => 'product',
            'unit' => 'pcs',
            'price' => 3500,
            'catalog_metadata' => ['categories' => ['box-custom', 'box-ready-stock']],
        ]);
        $this->actingAs($this->users['sales'])->get(route('orders.create', ['type' => 'custom']))
            ->assertOk()
            ->assertSee('data-spec-source="master"', false)
            ->assertSee('data-spec-source="template"', false)
            ->assertSee('data-uses-handle="0"', false)
            ->assertSee('Tanpa tali');
        $ref = \App\Support\CatalogReferenceSpec::forItem($pizza);
        $this->assertSame('template', $ref['source']);
        $this->assertSame('Tanpa tali', $ref['specification']['handle']);
        $this->assertCount(6, $ref['specification']);
    }

    private function pay(Order $order, int $amount, bool $confirmed = true, string $kind = 'receipt'): void
    {
        $this->sales()->payment($order, ['amount' => $amount, 'method' => 'transfer', 'reference' => 'BANK-TEST-'.($order->payments()->count() + 1),
            'kind' => $kind, 'notes' => 'Transaksi aktual simulasi'], $this->token(), $confirmed);
    }

    private function agree(Order $order): void
    {
        $this->scheduleOrder($order);
        Storage::put('proof.png', 'example');
        Storage::put('design.png', 'example');
        $this->sales()->agreement($order, ['channel' => 'WhatsApp', 'contact' => 'Pelanggan Uji', 'agreed_at' => now(), 'proof_path' => 'proof.png', 'design_path' => 'design.png'], $this->token());
    }

    private function scheduleOrder(Order $order): void
    {
        if (\App\Models\ScheduleSlot::where('order_id', $order->id)->where('order_version', $order->version)->where('status', 'confirmed')->exists()) {
            return;
        }
        $resource = \App\Models\ScheduleResource::create(['name' => 'Antrean uji '.$order->id.' v'.$order->version, 'notes' => 'Resource terpisah untuk fixture regresi.']);
        $service = new \App\Services\Scheduling($this->users['production']);
        $service->propose(['schedule_resource_id' => $resource->id, 'order_id' => $order->id,
            'start_date' => today(), 'end_date' => today()->addDays(7), 'material_due_date' => today(), 'reason' => 'Jadwal simulasi regresi.'], $this->token());
    }

    private function acceptTransfers(): void
    {
        foreach (\App\Models\MaterialTransferLine::with(['transfer', 'receipts'])->get() as $line) {
            if ($line->transfer->issued_at && $line->remaining > 0) {
                (new \App\Services\MaterialHandover($this->users['operator']))->receive($line, $line->remaining, 'Fisik diperiksa dalam simulasi uji.', $this->token());
            }
        }
    }

    private function completeReceipt(Order $order): void
    {
        Storage::put('receipt.png', 'Bukti simulasi penerimaan pengujian.');
        foreach ($order->pendingReceipts()->get() as $shipment) {
            $this->sales()->confirmReceipt($shipment, ['diterima_oleh' => 'Penerima uji', 'tanggal_diterima' => today()->toDateString(),
                'sumber_konfirmasi' => 'tanda_tangan', 'bukti_penerimaan_path' => 'receipt.png'], $this->token());
        }
    }

    private function work(Order $order, int $materialQty = 520, array $stages = ['Potong', 'Cetak', 'QC final']): WorkOrder
    {
        $need = $order->lines()->first()->productionRequest;

        return WorkOrder::find($this->production()->issue($need, ['quantity' => $order->lines->sum('quantity'),
            'operator_id' => $this->users['operator']->id, 'start_date' => today(), 'due_date' => today()->addDays(7),
            'priority' => 'normal', 'quality_standard' => 'Rapi, kuat, dan sesuai spesifikasi.', 'materials' => [['item_id' => $this->material->id, 'quantity' => $materialQty]], 'stages' => $stages], $this->token()));
    }

    private function invalid(callable $callback, string $message = ''): void
    {
        try {
            $callback();
            $this->fail('Tindakan yang tidak sah harus ditolak.');
        } catch (ValidationException $e) {
            if ($message) {
                $this->assertStringContainsString($message, $e->getMessage());
            } else {
                $this->assertNotEmpty($e->errors());
            }
        }
    }

    private function confirmedCustom(int $qty = 500): Order
    {
        $o = $this->custom($qty);
        $this->agree($o);
        $this->pay($o, $qty * 2000);
        $this->sales()->confirm($o, $this->token());

        return $o;
    }

    public function test_ready_stock_keeps_physical_stock_until_actual_handover_and_is_idempotent(): void
    {
        $o = $this->ready();
        $this->pay($o, 250000);
        $token = $this->token();
        $this->sales()->confirm($o, $token);
        $this->sales()->confirm($o, $token);
        $this->assertEquals(200, $this->product->fresh()->stock);
        $this->assertEquals(100, $this->product->fresh()->reserved);
        $this->assertEquals(100, $this->product->fresh()->available);
        $ship = ['recipient' => 'Pelanggan', 'lines' => [['line_id' => $o->lines->first()->id, 'quantity' => 100]]];
        $t = $this->token();
        $this->warehouse()->ship($o, $ship, $t);
        $this->warehouse()->ship($o, $ship, $t);
        $this->assertEquals(100, $this->product->fresh()->stock);
        $this->assertEquals(0, $this->product->fresh()->reserved);
        $this->completeReceipt($o);
        $this->assertEquals('completed', $o->fresh()->status);
        $this->assertEquals(1, StockMovement::where('type', 'Pengeluaran penjualan')->count());
    }

    public function test_unverified_payment_does_not_authorize_order(): void
    {
        $o = $this->ready();
        $this->pay($o, 250000, false);
        $this->invalid(fn () => $this->sales()->confirm($o, $this->token()));
        $this->assertEquals(0, $o->fresh()->paid);
        $this->assertEquals(0, $this->product->fresh()->reserved);
        $this->pay($o, 100000);
        $this->assertSame(100000, $o->fresh()->paid);
        $this->invalid(fn () => $this->sales()->confirm($o, $this->token()), 'belum memenuhi syarat pengesahan');
    }

    public function test_rejected_payment_does_not_count(): void
    {
        $o = $this->ready();
        $this->pay($o, 250000, false);
        $this->sales()->verify($o->payments()->first(), false, $this->token(), 'Dana tidak masuk');
        $this->assertEquals(0, $o->fresh()->paid);
        $this->invalid(fn () => $this->sales()->confirm($o, $this->token()));
    }

    public function test_competing_orders_cannot_oversell_and_real_money_stays_visible(): void
    {
        $a = $this->ready(150);
        $b = $this->ready(100);
        $this->pay($a, 375000);
        $this->pay($b, 250000);
        $this->sales()->confirm($a, $this->token());
        $this->invalid(fn () => $this->sales()->confirm($b, $this->token()));
        $this->assertEquals(250000, $b->fresh()->paid);
        $this->assertEquals(150, $this->product->fresh()->reserved);
        $this->assertEquals('draft', $b->fresh()->status);
    }

    public function test_cancellation_releases_reservation_and_refund_is_a_separate_verified_transaction(): void
    {
        $o = $this->ready();
        $this->pay($o, 250000);
        $this->sales()->confirm($o, $this->token());
        $this->sales()->cancel($o, 'Pelanggan membatalkan', $this->token());
        $this->assertEquals(0, $this->product->fresh()->reserved);
        $this->assertEquals(200, $this->product->fresh()->stock);
        $this->assertEquals(250000, $o->fresh()->paid);
        $this->pay($o, 250000, true, 'refund');
        $this->assertEquals(0, $o->fresh()->paid);
        $this->assertCount(2, $o->fresh()->payments);
        $this->invalid(fn () => $this->pay($o, 1, true, 'refund'));
    }

    public function test_excess_payment_is_recorded_without_changing_sale_total(): void
    {
        $o = $this->ready();
        $this->invalid(fn () => $this->pay($o, 300000), 'melebihi sisa tagihan');
        $this->assertEquals(0, $o->fresh()->paid);
        $this->assertEquals(250000, $o->fresh()->total);
    }

    public function test_shipping_cannot_exceed_allocation_or_use_another_order_line(): void
    {
        $o = $this->ready();
        $other = $this->ready(1);
        $this->pay($o, 250000);
        $this->sales()->confirm($o, $this->token());
        foreach ([['line_id' => $o->lines->first()->id, 'quantity' => 101], ['line_id' => $other->lines->first()->id, 'quantity' => 1]] as $row) {
            $this->invalid(fn () => $this->warehouse()->ship($o, ['recipient' => 'A', 'lines' => [$row]], $this->token()));
        }
        $this->assertEquals(200, $this->product->fresh()->stock);
        $this->assertDatabaseCount('penyerahan', 0);
    }

    public function test_custom_requires_current_agreement_and_minimum_verified_deposit(): void
    {
        $o = $this->custom();
        $this->pay($o, 999999);
        $this->invalid(fn () => $this->sales()->confirm($o, $this->token()));
        $this->agree($o);
        $this->invalid(fn () => $this->sales()->confirm($o, $this->token()));
        $this->pay($o, 1);
        $t = $this->token();
        $this->sales()->confirm($o, $t);
        $this->sales()->confirm($o, $t);
        $this->assertDatabaseCount('kebutuhan_produksi', 1);
        $this->assertDatabaseCount('spk_produksi', 0);
    }

    public function test_agreement_missing_evidence_is_rejected(): void
    {
        $o = $this->custom();
        $this->invalid(fn () => $this->sales()->agreement($o, ['channel' => 'WhatsApp', 'contact' => 'A', 'agreed_at' => now()], $this->token()));
        $this->assertDatabaseCount('kesepakatan_custom', 0);
    }

    public function test_revision_preserves_old_agreement_and_requires_new_version(): void
    {
        $o = $this->custom();
        $this->agree($o);
        $this->pay($o, 1000000);
        $spec = $o->specification;
        $spec['print'] = 'Logo 2 warna';
        $this->sales()->revise($o, ['specification' => $spec, 'reason' => 'Revisi logo sebelum SPK', 'quantity' => 500, 'unit_price' => 4000, 'due_date' => today()->addDays(8)], $this->token());
        $this->assertEquals(2, $o->fresh()->version);
        $this->assertNull($o->fresh()->current_agreement);
        $this->assertEquals('Logo', Agreement::first()->snapshot['specification']['print']);
        $this->invalid(fn () => $this->sales()->confirm($o, $this->token()));
    }

    public function test_master_price_and_address_changes_do_not_rewrite_transaction_history(): void
    {
        $o = $this->ready();
        $this->product->update(['price' => 9999]);
        $this->customer->update(['address' => 'Alamat lain']);
        $this->assertEquals(250000, $o->fresh()->total);
        $this->assertEquals(2500, $o->lines->first()->unit_price);
        $this->assertEquals('Alamat snapshot', $o->fresh()->address);
    }

    public function test_partial_purchase_receipt_rejection_and_supplier_return_keep_obligation_open(): void
    {
        $id = (new Warehouse($this->users['warehouse']))->purchase(['supplier_id' => $this->supplier->id, 'expected_date' => today(),
            'reason' => 'Kekurangan bahan SPK', 'channel' => 'WhatsApp', 'lines' => [['item_id' => $this->material->id, 'quantity' => 250, 'unit_price' => 1200]]], $this->token());
        $po = PurchaseOrder::find($id);
        $this->releasePurchase($po);
        $line = $po->lines->first();
        $t = $this->token();
        $d = ['accepted' => 240, 'rejected' => 10, 'reference' => 'SJ-001', 'notes' => '10 lembar basah'];
        $this->warehouse()->receivePurchase($line, $d, $t);
        $this->warehouse()->receivePurchase($line, $d, $t);
        $this->assertEquals(540, $this->material->fresh()->stock);
        $this->assertEquals('partial', $po->fresh()->status);
        $this->assertEquals(10, $line->quantity - $line->fresh()->accepted);
        $receipt = $line->receipts()->first();
        $this->warehouse()->returnSupplier($receipt, 10, 'Dikembalikan basah', $this->token());
        $this->assertEquals(540, $this->material->fresh()->stock);
        $this->invalid(fn () => $this->warehouse()->returnSupplier($receipt, 1, 'Melebihi retur', $this->token()));
        $this->warehouse()->receivePurchase($line, ['accepted' => 10, 'rejected' => 0, 'reference' => 'PENGGANTI', 'notes' => 'Pengganti layak'], $this->token());
        $this->assertEquals('completed', $po->fresh()->status);
        $this->assertEquals(550, $this->material->fresh()->stock);
    }

    private function releasePurchase(PurchaseOrder $po): void
    {
        $assistant = new Warehouse($this->users['assistant']);
        $assistant->reviewPurchase($po, true, 'Jumlah dan kebutuhan sudah dicek.', $this->token());
        $assistant->contactSupplier($po, ['channel' => 'Email', 'contact' => 'Kontak uji', 'notes' => 'PO dikirim melalui email.'], true, $this->token());
    }

    public function test_legacy_purchase_requires_one_assistant_approval_and_supplier_dispatch(): void
    {
        Settings::put('purchase_limit', 100000);
        $po = PurchaseOrder::find((new Warehouse($this->users['warehouse']))->purchase(['supplier_id' => $this->supplier->id, 'expected_date' => today(),
            'reason' => 'Kekurangan bahan SPK', 'channel' => 'Email', 'lines' => [['item_id' => $this->material->id, 'quantity' => 250, 'unit_price' => 1200]]], $this->token()));
        $this->assertEquals('requested', $po->status);
        $this->invalid(fn () => $this->warehouse()->receivePurchase($po->lines->first(), ['accepted' => 1, 'rejected' => 0, 'reference' => 'x', 'notes' => 'layak'], $this->token()));
        $url = route('purchases.action', [$po, 'review']);
        $review = fn () => ['operation_token' => $this->token(), 'decision' => 'accept', 'reason' => 'Alasan disetujui'];
        foreach (['admin', 'warehouse', 'leader'] as $role) {
            $this->actingAs($this->users[$role])->post($url, $review())->assertForbidden();
        }
        $po->update(['status' => 'verified']);
        $this->actingAs($this->users['assistant'])->get(route('purchases.index', ['status' => 'requested']))->assertOk()->assertSee($po->number);
        $this->assertNull($po->approved_by);
        $this->actingAs($this->users['assistant'])->post($url, $review())->assertSessionHasNoErrors();
        $this->assertEquals('supplier', $po->fresh()->status);
        $this->assertNull($po->fresh()->sent_at);
        $this->invalid(fn () => $this->warehouse()->receivePurchase($po->lines->first(), ['accepted' => 1, 'rejected' => 0, 'reference' => 'x', 'notes' => 'layak'], $this->token()));
        $this->actingAs($this->users['assistant'])->post(route('purchases.action', [$po, 'contact']), [
            'operation_token' => $this->token(), 'intent' => 'dispatch',
        ])->assertSessionHasNoErrors();
        $this->assertEquals('ordered', $po->fresh()->status);
        $this->assertEquals($this->users['assistant']->id, $po->fresh()->approved_by);
    }

    public function test_only_leader_can_approve_assistant_price_proposal_for_new_orders(): void
    {
        $existingOrder = $this->ready();
        $form = ['operation_token' => $this->token(), 'item_id' => $this->product->id,
            'price' => 2800, 'reason' => 'Penyesuaian biaya produksi'];
        foreach (['warehouse', 'leader', 'admin', 'sales'] as $role) {
            $this->actingAs($this->users[$role])->post(route('pricing.store'), $form)->assertForbidden();
        }
        $this->actingAs($this->users['assistant'])->post(route('pricing.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('pricing.store'), $form)->assertSessionHasNoErrors();
        $proposal = PriceProposal::sole();
        $this->assertSame('pending', $proposal->status);
        $this->assertEquals(2500, $this->product->fresh()->price);
        $this->assertNull($this->product->fresh()->price_verified_at);
        $this->assertDatabaseHas('notifikasi_antardivisi', [
            'user_id' => $this->users['leader']->id, 'subject_id' => $proposal->id, 'event_key' => 'price_proposed',
        ]);
        $this->get(route('pricing.index'))->assertOk()->assertSee('Menunggu persetujuan')->assertDontSee('Setujui harga');

        $url = route('pricing.decide', $proposal);
        $decision = ['operation_token' => $this->token(), 'decision' => 'approve', 'price' => 9900];
        foreach (['assistant', 'admin', 'sales', 'warehouse'] as $role) {
            $this->actingAs($this->users[$role])->post($url, $decision)->assertForbidden();
        }
        $this->actingAs($this->users['leader'])->get(route('pricing.index'))->assertOk()->assertSee('Setujui harga')->assertDontSee('Kirim ke Pimpinan');
        $this->post($url, $decision)->assertSessionHasNoErrors();
        $this->post($url, $decision)->assertSessionHasNoErrors();
        $this->post($url, ['operation_token' => $this->token(), 'decision' => 'approve'])->assertSessionHasErrors('operation');
        $this->assertEquals(2800, $this->product->fresh()->price);
        $this->assertNotNull($this->product->fresh()->price_verified_at);
        $this->assertSame('approved', $proposal->fresh()->status);
        $this->assertEquals($this->users['leader']->id, $proposal->fresh()->decided_by);
        $this->assertNotNull($proposal->fresh()->decided_at);
        $this->assertDatabaseHas('notifikasi_antardivisi', [
            'user_id' => $this->users['assistant']->id, 'subject_id' => $proposal->id, 'event_key' => 'price_decided',
        ]);
        $this->assertEquals(2500, $existingOrder->lines()->first()->unit_price);
        $this->assertEquals(2800, $this->ready()->lines()->first()->unit_price);
    }

    public function test_rejected_and_stale_price_proposals_do_not_change_prices(): void
    {
        $this->actingAs($this->users['assistant']);
        foreach ([4200, 4500] as $price) {
            $this->post(route('pricing.store'), [
                'operation_token' => $this->token(), 'item_id' => 'custom', 'price' => $price, 'reason' => 'Penyesuaian tarif produksi',
            ])->assertSessionHasNoErrors();
        }
        $this->assertEquals(4000, Settings::get('custom_price'));
        [$first, $second] = PriceProposal::orderBy('id')->get();

        $this->actingAs($this->users['leader']);
        $this->post(route('pricing.decide', $first), [
            'operation_token' => $this->token(), 'decision' => 'approve',
        ])->assertSessionHasNoErrors();
        $url = route('pricing.decide', $second);
        $this->post($url, ['operation_token' => $this->token(), 'decision' => 'approve'])->assertSessionHasErrors('operation');
        $this->post($url, ['operation_token' => $this->token(), 'decision' => 'reject'])->assertSessionHasErrors('decision_note');
        $this->post($url, [
            'operation_token' => $this->token(), 'decision' => 'reject', 'decision_note' => 'Harga acuan sudah berubah.',
        ])->assertSessionHasNoErrors();
        $this->assertEquals(4200, Settings::get('custom_price'));
        $this->assertSame('rejected', $second->fresh()->status);
        $this->assertSame('Harga acuan sudah berubah.', $second->fresh()->decision_note);
        $this->actingAs($this->users['assistant'])->get(route('pricing.index', ['proposal' => $second->id]))
            ->assertOk()->assertSee('Ditolak')->assertSee('Harga acuan sudah berubah.');
    }

    public function test_sales_confirms_legacy_evidence_and_assistant_can_only_monitor(): void
    {
        $order = $this->ready();
        $this->pay($order, 250000, false);
        $payment = $order->payments()->first();
        Storage::put('payments/example.png', 'fixture');
        $payment->update(['proof_path' => 'payments/example.png']);
        $url = route('payments.verify', $payment);
        $proof = route('attachments.show', ['payment', $payment->id]);
        $data = ['operation_token' => $this->token(), 'decision' => 'accept'];
        foreach (['assistant', 'leader', 'admin', 'qc', 'clerk'] as $role) {
            $this->actingAs($this->users[$role])->post($url, $data)->assertForbidden();
        }
        $this->get($proof)->assertForbidden();
        $this->actingAs($this->users['assistant'])->get($proof)->assertDownload();
        $this->get(route('payments.index'))->assertOk()->assertSee($order->number)->assertDontSee($url, false);
        $this->assertEquals('pending', $payment->fresh()->status);
        $this->assertNull($payment->fresh()->verified_at);
        $this->assertEquals(0, $order->fresh()->paid);
        $this->actingAs($this->users['sales'])->get(route('payments.index'))->assertForbidden();
        $this->get($proof)->assertDownload();
        $this->get(route('orders.show', $order))->assertOk()->assertSee($url, false);
        $this->post($url, $data)->assertSessionHasNoErrors();
        $this->post($url, $data)->assertSessionHasNoErrors();
        $this->assertEquals(250000, $order->fresh()->paid);
        $this->assertEquals($this->users['sales']->id, $payment->fresh()->verified_by);
    }

    public function test_sales_records_received_money_once_and_keeps_it_if_combined_confirmation_runs_out_of_stock(): void
    {
        $existing = $this->ready(150);
        $this->pay($existing, 375000);
        $this->sales()->confirm($existing, $this->token());
        $order = $this->ready();
        $url = route('orders.action', [$order, 'payment']);
        $form = ['operation_token' => $this->token(), 'confirmation_token' => $this->token(), 'intent' => 'confirm_order',
            'kind' => 'receipt', 'method' => 'transfer', 'amount' => 250000, 'reference' => 'MUTASI-001',
            'proof' => UploadedFile::fake()->image('bukti-mutasi.png', 160, 100)];
        $this->actingAs($this->users['assistant'])->post($url, $form)->assertForbidden();
        $this->actingAs($this->users['sales'])->post($url, array_diff_key($form, ['proof' => true]))->assertSessionHasErrors('proof');
        $this->actingAs($this->users['sales'])->post($url, $form)->assertSessionHasErrors('operation');
        $this->assertEquals('draft', $order->fresh()->status);
        $this->assertSame(250000, $order->fresh()->paid);
        $this->assertEquals(150, $this->product->fresh()->reserved);
        $payment = $order->payments()->sole();
        $this->assertEquals($this->users['sales']->id, $payment->verified_by);
        $this->assertNotNull($payment->verified_at);
        $this->post($url, $form)->assertSessionHasErrors('operation');
        $this->post($url, array_replace($form, ['operation_token' => $this->token(), 'intent' => 'received',
            'reference' => 'mutasi-001']))->assertSessionHasErrors('operation');
        $this->assertCount(1, $order->payments()->get());

        $this->sales()->cancel($existing, 'Stok simulasi dilepas', $this->token());
        $this->post($url, $form)->assertSessionHasNoErrors();
        $this->assertEquals('confirmed', $order->fresh()->status);
        $this->assertCount(1, $order->payments()->get());
        $this->assertEquals(200, $this->product->fresh()->stock);
        $this->assertEquals(100, $this->product->fresh()->reserved);
    }

    public function test_ready_stock_appears_in_outbound_queue_after_full_payment_and_sales_confirmation(): void
    {
        $order = $this->ready();
        $order->update(['deposit_percent' => 50]);
        $confirm = route('orders.action', [$order, 'confirm']);
        $queue = route('warehouse.tasks', ['group' => 'out', 'q' => $order->number]);
        $detail = route('orders.show', ['order' => $order, 'list' => ['group' => 'out', 'tab' => 'pelanggan', 'q' => $order->number]]);
        $handoverLink = 'href="'.e($detail).'#pengiriman"';
        $this->pay($order, 125000);
        $this->actingAs($this->users['sales'])->get(route('orders.show', $order))->assertOk()
            ->assertSee('Catat pembayaran')->assertDontSee('Simpan bukti sementara')->assertDontSee($confirm, false);
        $this->post($confirm, ['operation_token' => $this->token()])->assertSessionHasErrors('operation');
        $this->actingAs($this->users['clerk'])->get($queue)->assertOk()->assertDontSee($handoverLink, false);
        $this->assertEquals(0, $this->product->fresh()->reserved);

        $this->pay($order, 125000);
        $this->actingAs($this->users['sales'])->get(route('orders.show', $order))->assertOk()
            ->assertSee('Lunas dan stok mencukupi.')->assertSee($confirm, false);
        $this->actingAs($this->users['clerk'])->get($queue)->assertOk()->assertDontSee($handoverLink, false);
        $this->actingAs($this->users['sales'])->post($confirm, ['operation_token' => $this->token()])
            ->assertSessionHas('success', 'Pesanan disahkan. Gudang dapat mencarinya di Barang keluar.');
        $this->assertEquals(200, $this->product->fresh()->stock);
        $this->assertEquals(100, $this->product->fresh()->reserved);

        $this->actingAs($this->users['clerk'])->get($queue)->assertOk()->assertSee($handoverLink, false)
            ->assertSee('Siap diserahkan')->assertSee('Serahkan pesanan');
        $this->get($detail)->assertOk()->assertSee('Catat barang keluar')->assertSee(e($queue).'#pengiriman', false);
        $this->post(route('warehouse.ship', $order), ['operation_token' => $this->token(), 'recipient' => 'Penerima uji',
            'lines' => [['line_id' => $order->lines()->sole()->id, 'quantity' => 100]]])->assertSessionHasNoErrors();
        $this->get($queue)->assertOk()->assertSee('Tidak ada pesanan yang sesuai');
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertEquals(100, $this->product->fresh()->stock);
        $this->assertEquals(0, $this->product->fresh()->reserved);
    }

    public function test_shipping_policy_is_owned_by_assistant_and_locked_into_agreed_orders(): void
    {
        $order = $this->ready(100, ['delivery_method' => 'delivery', 'ongkos_kirim' => 20000]);
        $pickup = $this->ready(100, ['ongkos_kirim' => 9000]);
        $this->assertSame(0, $pickup->ongkos_kirim);
        $this->assertEquals(250000, $pickup->total);
        $form = array_replace(ShippingTerms::DEFAULTS, ['minimum_antar' => 30000, 'gratis_ongkir' => true,
            'minimum_belanja_gratis' => 500000, 'reason' => 'Kebijakan pengiriman baru', 'operation_token' => $this->token()]);
        foreach (['leader', 'sales', 'warehouse', 'clerk', 'admin'] as $role) {
            $this->actingAs($this->users[$role])->post(route('pricing.shipping'), $form)->assertForbidden();
        }
        $this->actingAs($this->users['assistant'])->get(route('pricing.index'))->assertOk()->assertSee('Kebijakan pengiriman');
        $this->post(route('pricing.shipping'), $form)->assertSessionHasNoErrors();
        $this->assertEquals(270000, $order->fresh()->total);
        $this->assertSame(0, $order->fresh()->ketentuan_pengiriman['kebijakan']['minimum_antar']);
        $this->invalid(fn () => $this->ready(100, ['delivery_method' => 'delivery', 'ongkos_kirim' => 20000]), 'minimal Rp30.000');
        $this->invalid(fn () => $this->ready(100, ['delivery_method' => 'delivery', 'ongkos_kirim' => -1]), 'minimal Rp0');
        $this->invalid(fn () => $this->ready(100, ['delivery_method' => 'delivery', 'address' => ' ']));
        $free = $this->ready(200, ['delivery_method' => 'delivery', 'ongkos_kirim' => 40000]);
        $this->assertSame(0, $free->ongkos_kirim);
        $this->assertSame('gratis', $free->ketentuan_pengiriman['pembayaran']);
        $this->invalid(fn () => $this->ready(100, ['delivery_method' => 'expedition']), 'tersedia');
        $this->actingAs($this->users['sales'])->get(route('orders.create'))
            ->assertOk()
            ->assertSee('Diambil sendiri')
            ->assertSee('Diantar perusahaan')
            ->assertDontSee('Jasa ekspedisi')
            ->assertDontSee('value="expedition"', false)
            ->assertDontSee('bayar_ekspedisi_langsung', false);
    }

    public function test_company_delivery_charges_full_bill_once_and_waits_for_each_shipment_receipt(): void
    {
        $order = $this->ready(100, ['delivery_method' => 'delivery', 'ongkos_kirim' => 20000]);
        $this->assertSame(250000, $order->subtotal_produk);
        $this->assertSame(270000, $order->confirmation_amount);
        $this->pay($order, 250000);
        $this->invalid(fn () => $this->sales()->confirm($order, $this->token()), 'Lunasi Ready Stock');
        $this->pay($order, 20000);
        $this->sales()->confirm($order, $this->token());
        $line = $order->lines()->sole();
        $dispatch = ['recipient' => 'Penerima tujuan', 'lines' => [['line_id' => $line->id, 'quantity' => 60]]];
        $this->actingAs($this->users['clerk'])->post(route('warehouse.ship.preview', $order), $dispatch + ['operation_token' => $this->token()])
            ->assertOk()->assertSee('Nama: __________________');
        $this->assertSame(0, $order->shipments()->count());
        $this->assertEquals(200, $this->product->fresh()->stock);
        foreach ([60, 40] as $quantity) {
            $this->warehouse()->ship($order, ['recipient' => 'Penerima tujuan', 'nama_kurir' => 'Kurir Uji '.$quantity,
                'lines' => [['line_id' => $line->id, 'quantity' => $quantity]]], $this->token());
            $this->assertEquals(270000, $order->fresh()->total);
        }
        $this->assertEquals(100, $this->product->fresh()->stock);
        $this->assertEquals(0, $this->product->fresh()->reserved);
        $this->assertSame('Dikirim', $order->fresh()->label);
        [$first, $second] = $order->shipments()->orderBy('id')->get();
        $this->assertSame(['Kurir Uji 60', 'Kurir Uji 40'], [$first->nama_kurir, $second->nama_kurir]);
        $url = route('shipments.received', $first);
        $data = ['operation_token' => $this->token(), 'diterima_oleh' => 'Penerima aktual', 'catatan_penerimaan' => 'Dikonfirmasi pelanggan.',
            'tanggal_diterima' => today()->toDateString(), 'sumber_konfirmasi' => 'whatsapp', 'bukti_penerimaan' => UploadedFile::fake()->image('receipt.png'), 'bukti_penerimaan_path' => 'proof.png'];
        foreach (['leader', 'assistant', 'clerk', 'warehouse', 'production', 'operator', 'qc', 'admin'] as $role) {
            $this->actingAs($this->users[$role])->post($url, $data)->assertForbidden();
        }
        $movements = StockMovement::count();
        $this->actingAs($this->users['clerk'])->get(route('warehouse.tasks', ['group' => 'out']))->assertOk()->assertSee('Lihat status');
        $this->get(route('documents.show', ['delivery', $first->id]))->assertOk()->assertSee('Diantar perusahaan')->assertSee('Alamat snapshot')->assertSee('Dikirim')->assertSee('Kurir Uji 60');
        $this->get(route('documents.show', ['delivery', $first->id]))->assertOk()
            ->assertSeeInOrder(['Saat barang keluar dari Gudang', 'Saat barang sampai tujuan', 'Petugas Gudang', 'Kurir perusahaan', 'Pelanggan / penerima aktual']);
        $this->get(route('documents.show', ['delivery', $first->id, 'pdf' => 1]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('orders.show', $order))->assertOk()->assertDontSee($url, false);
        $this->actingAs($this->users['sales'])->get(route('orders.index', ['penerimaan' => 'menunggu']))->assertOk()->assertSee($order->number);
        $this->post($url, array_diff_key($data, ['bukti_penerimaan' => true]))->assertSessionHasErrors('bukti_penerimaan');
        $this->assertSame($movements, StockMovement::count());
        $this->post($url, $data)->assertSessionHasNoErrors();
        $this->post($url, $data)->assertSessionHasNoErrors();
        $this->post($url, array_replace($data, ['operation_token' => $this->token()]))->assertSessionHasErrors('operation');
        $this->assertSame('confirmed', $order->fresh()->status);
        $this->post(route('shipments.received', $second), array_replace($data, ['operation_token' => $this->token()]))->assertSessionHasNoErrors();
        $this->completeReceipt($order);
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame($movements, StockMovement::count());
        $this->assertSame('Penerima aktual', $first->fresh()->diterima_oleh);
        $this->assertSame('whatsapp', $first->fresh()->sumber_konfirmasi);
        $this->assertEquals($this->users['sales']->id, $first->fresh()->dikonfirmasi_oleh);
        $this->assertNotNull($first->fresh()->dikonfirmasi_pada);
        $this->actingAs($this->users['sales'])->get(route('documents.show', ['invoice', $order->id]))->assertOk()->assertSee('Rp270.000')->assertSee('Rp20.000');
        $this->actingAs($this->users['leader'])->get(route('reports', ['module' => 'sales']))->assertOk()->assertSee('Total tagihan')->assertSee('Rp270.000');
    }

    public function test_legacy_expedition_order_keeps_original_fee_and_can_be_completed(): void
    {
        $order = $this->custom(500, ['delivery_method' => 'delivery', 'ongkos_kirim' => 50000]);
        $order->update([
            'delivery_method' => 'expedition',
            'ketentuan_pengiriman' => ['pembayaran' => 'bersama_pelunasan', 'kebijakan' => ShippingTerms::DEFAULTS],
        ]);
        $order = $order->fresh();
        $this->assertSame(2000000, $order->subtotal_produk);
        $this->assertEquals(2050000, $order->total);
        $this->assertSame(1025000, $order->confirmation_amount);
        $this->actingAs($this->users['sales'])->get(route('documents.show', ['quotation', $order->id]))
            ->assertOk()->assertSee('Rp1.025.000')->assertSee('Rp2.050.000')->assertSee('Jasa ekspedisi');
        $this->agree($order);
        $this->assertEquals(50000, $order->agreements()->sole()->snapshot['ongkos_kirim']);
        $this->pay($order, 1025000);
        $this->sales()->confirm($order, $this->token());
        $this->assertSame(1025000, $order->fresh()->outstanding);
        $work = $this->work($order, 100, ['QC final']);
        $this->warehouse()->issueMaterial($work->materials()->sole(), 100, $this->token());
        $this->acceptTransfers();
        $stage = $work->stages()->sole();
        $this->operator()->start($stage, $this->token());
        $this->operator()->submit($stage, 500, null, 'Hasil siap diperiksa.', $this->token());
        $this->qc()->inspect($stage->submissions()->sole(), ['passed' => 500, 'failed' => 0], $this->token());
        $this->production()->handoverOutput($work, 500, 'Hasil fisik diajukan untuk pemeriksaan.', $this->token());
        $this->assertSame('Jemput hasil produksi', OrderNextStep::for($order->fresh())['title']);
        // Penjualan cukup melihat proses berjalan; rincian tugas bagian lain tidak ditampilkan.
        $this->actingAs($this->users['sales'])->get(route('orders.show', $order))->assertOk()
            ->assertSee('Proses saat ini')->assertSee('Sedang diproduksi')
            ->assertDontSee('Langkah berikutnya')->assertDontSee('Jemput hasil produksi')->assertDontSee('Menunggu Petugas Gudang');
        $this->actingAs($this->users['clerk'])->post(route('warehouse.output', $work), ['quantity' => 500, 'use_sample_proof' => 1, 'operation_token' => $this->token()])
            ->assertSessionHasNoErrors()->assertSessionHas('success', fn ($message) => str_contains($message, $order->number.': Catat pelunasan (menunggu Penjualan)'));
        $this->get(route('warehouse.tasks', ['group' => 'in', 'tab' => 'produksi', 'sub' => 'riwayat']))->assertOk()
            ->assertSee($work->number)->assertSee('Catat pelunasan')->assertSee('Menunggu Penjualan');
        $this->actingAs($this->users['sales'])->get(route('orders.show', $order))->assertOk()
            ->assertSee('Catat pelunasan')->assertSee('Giliran Anda')->assertDontSee('Langkah berikutnya');
        $data = ['recipient' => 'Pelanggan QC', 'nama_ekspedisi' => 'Ekspedisi Uji', 'reference' => 'RESI-123',
            'lines' => [['line_id' => $order->lines()->sole()->id, 'quantity' => 500]]];
        $this->pay($order, 1000000);
        $this->invalid(fn () => $this->warehouse()->ship($order, $data, $this->token()), 'belum lunas');
        $this->assertDatabaseMissing('notifikasi_antardivisi', ['event_key' => 'order_ready_to_ship']);
        $this->pay($order, 25000);
        $this->assertDatabaseHas('notifikasi_antardivisi', ['user_id' => $this->users['clerk']->id, 'event_key' => 'order_ready_to_ship']);
        $this->actingAs($this->users['clerk'])->get(route('warehouse.tasks', ['group' => 'out']))->assertOk()
            ->assertSee('Siap diserahkan')->assertSee('Kirim barang ke pelanggan');
        $this->warehouse()->ship($order, $data, $this->token());
        $shipment = $order->shipments()->sole();
        $this->assertSame('Ekspedisi Uji', $shipment->nama_ekspedisi);
        $this->assertSame('RESI-123', $shipment->reference);
        $this->actingAs($this->users['clerk'])->get(route('documents.show', ['delivery', $shipment->id]))
            ->assertOk()->assertSee('Pihak ekspedisi')->assertSee('RESI-123')->assertDontSee('Kurir perusahaan');
        $this->get(route('documents.show', ['delivery', $shipment->id, 'pdf' => 1]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->sales()->confirmReceipt($shipment, ['diterima_oleh' => 'Pelanggan QC', 'tanggal_diterima' => today()->toDateString(), 'sumber_konfirmasi' => 'resi', 'bukti_penerimaan' => UploadedFile::fake()->image('receipt.png'), 'bukti_penerimaan_path' => 'proof.png'], $this->token());
        $this->completeReceipt($order);
        $this->assertSame('completed', $order->fresh()->status);
    }

    public function test_receipt_proof_is_private_and_refund_in_transit_blocks_completion_until_paid(): void
    {
        Storage::fake('local');
        $order = $this->ready(100, ['delivery_method' => 'delivery', 'ongkos_kirim' => 20000]);
        $this->pay($order, 270000);
        $this->sales()->confirm($order, $this->token());
        $this->warehouse()->ship($order, ['recipient' => 'Pelanggan', 'nama_kurir' => 'Kurir Uji', 'lines' => [
            ['line_id' => $order->lines()->sole()->id, 'quantity' => 100],
        ]], $this->token());
        $shipment = $order->shipments()->sole();
        $this->pay($order, 50000, true, 'refund');
        $url = route('shipments.received', $shipment);
        $data = ['operation_token' => $this->token(), 'diterima_oleh' => 'Penerima aktual', 'sumber_konfirmasi' => 'telepon',
            'tanggal_diterima' => today()->toDateString(), '_dialog' => 'terima-'.$shipment->id, 'surat_jalan_lengkap' => 1];
        $this->actingAs($this->users['sales'])->from(route('orders.show', $order))
            ->post($url, array_replace($data, ['tanggal_diterima' => today()->subDay()->toDateString()]))
            ->assertRedirect(route('orders.show', $order))->assertSessionHasErrors('tanggal_diterima')
            ->assertSessionHasInput('_dialog', 'terima-'.$shipment->id);
        $this->post($url, array_replace($data, ['tanggal_diterima' => today()->addDay()->toDateString()]))->assertSessionHasErrors('tanggal_diterima');
        $this->assertNull($shipment->fresh()->waktu_diterima);

        $movements = StockMovement::count();
        $this->post($url, $data + ['bukti_penerimaan' => UploadedFile::fake()->image('tanda-terima.png')])->assertSessionHasNoErrors();
        $this->post($url, $data + ['bukti_penerimaan' => UploadedFile::fake()->image('percobaan-ulang.png')])->assertSessionHasNoErrors();
        Storage::disk('local')->assertExists($shipment->fresh()->bukti_penerimaan_path);
        $this->assertCount(1, Storage::disk('local')->files('customer-receipts'));
        $this->assertSame('Diterima', $shipment->fresh()->label);
        $this->assertSame('confirmed', $order->fresh()->status);
        $this->assertSame('Menunggu pelunasan', $order->fresh()->label);
        $proof = route('shipments.proof', $shipment);
        $this->get($proof)->assertOk()->assertDownload();
        foreach (['warehouse', 'clerk', 'leader', 'assistant'] as $role) {
            $this->actingAs($this->users[$role])->get($proof)->assertForbidden();
        }
        $this->pay($order, 50000);
        $this->completeReceipt($order);
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame($movements, StockMovement::count());
    }

    public function test_shipping_revision_to_pickup_waives_fee_and_requires_agreement_before_dispatch(): void
    {
        $order = $this->ready(100, ['delivery_method' => 'delivery', 'ongkos_kirim' => 20000]);
        $this->pay($order, 270000);
        $revision = route('orders.action', [$order, 'revise-shipping']);
        $data = ['operation_token' => $this->token(), 'delivery_method' => 'pickup',
            'reason' => 'Pelanggan memilih mengambil sendiri.'];
        $this->actingAs($this->users['sales'])->post($revision, $data)->assertSessionHasErrors('disetujui_pelanggan');
        $this->post($revision, $data + ['disetujui_pelanggan' => 1])->assertSessionHasNoErrors();
        $this->assertSame('pickup', $order->fresh()->delivery_method);
        $this->assertEquals(250000, $order->fresh()->total);
        $this->assertSame(0, $order->fresh()->ongkos_kirim);
        $this->assertSame('ambil_sendiri', $order->fresh()->ketentuan_pengiriman['pembayaran']);
        $this->assertSame(20000, $order->fresh()->overpaid);
        $this->assertEquals(20000, $order->revisions()->sole()->proposal['sebelum']['ongkos_kirim']);
        $this->sales()->confirm($order->fresh(), $this->token());
        $line = $order->lines()->sole();
        $this->warehouse()->ship($order, ['recipient' => 'Penerima uji', 'lines' => [['line_id' => $line->id, 'quantity' => 100]]], $this->token());
        $this->post($revision, array_replace($data, ['operation_token' => $this->token(), 'disetujui_pelanggan' => 1]))->assertSessionHasErrors('operation');
        $this->invalid(fn () => $this->sales()->cancel($order, 'Barang sudah keluar', $this->token()));
        $shipment = $order->shipments()->sole();
        $this->assertNotNull($shipment->waktu_diterima);
        $this->warehouse()->returnCustomer($shipment->lines()->sole(), 10, 10, 'Pelanggan mengembalikan.', $this->token());
        $this->pay($order, 45000, true, 'refund');
        $this->assertEquals(110, $this->product->fresh()->stock);
        $this->assertSame(225000, $order->fresh()->paid);
        $this->assertEquals(250000, $order->fresh()->total);
    }

    public function test_refund_after_partial_shipment_rechecks_funds_without_reversing_stock(): void
    {
        $order = $this->ready();
        $this->pay($order, 250000);
        $this->sales()->confirm($order, $this->token());
        $line = $order->lines()->first();
        $ship = ['recipient' => 'Pelanggan', 'lines' => [['line_id' => $line->id, 'quantity' => 25]]];
        $this->warehouse()->ship($order, $ship, $this->token());
        $url = route('orders.action', [$order, 'payment']);
        $refund = ['operation_token' => $this->token(), 'intent' => 'received', 'kind' => 'refund',
            'amount' => 50000, 'method' => 'transfer', 'reference' => 'PENGEMBALIAN-1', 'notes' => 'Refund simulasi telah ditransfer'];
        $this->actingAs($this->users['sales'])->post($url, array_replace($refund, ['intent' => 'pending']))->assertSessionHasErrors('operation');
        $this->post($url, array_replace($refund, ['amount' => 250001]))->assertSessionHasErrors('operation');
        $this->post($url, $refund)->assertSessionHasNoErrors();
        $this->post($url, $refund)->assertSessionHasNoErrors();
        $this->assertSame(200000, $order->fresh()->paid);
        $this->assertEquals(25, $line->fresh()->delivered);
        $this->assertEquals(175, $this->product->fresh()->stock);
        $this->assertEquals(75, $this->product->fresh()->reserved);
        $this->invalid(fn () => $this->warehouse()->ship($order, $ship, $this->token()), 'belum lunas');
        $this->assertEquals(1, $order->shipments()->count());
    }

    public function test_payment_policy_only_changes_future_custom_orders(): void
    {
        $before = $this->custom();
        $policy = ['operation_token' => $this->token(), 'deposit_percent' => 60,
            'discount_percent' => 10, 'reason' => 'Ketetapan simulasi pembayaran'];
        $this->actingAs($this->users['leader'])->post(route('pricing.policy'), $policy)->assertForbidden();
        $this->actingAs($this->users['assistant'])->post(route('pricing.policy'), $policy)->assertSessionHasNoErrors();
        $this->assertEquals(50, $before->fresh()->deposit_percent);
        $this->assertEquals(60, $this->custom()->deposit_percent);
        $this->get(route('pricing.index'))->assertOk()->assertSee('50% → 60%');
    }

    public function test_final_rework_and_combined_evidence_preserve_unique_custom_output(): void
    {
        $order = $this->custom();
        $this->scheduleOrder($order);
        $url = route('orders.action', [$order, 'agreement']);
        $input = ['operation_token' => $this->token(), 'channel' => 'WhatsApp', 'contact' => 'Pelanggan Uji',
            'agreed_at' => now()->subMinute()->format('Y-m-d H:i')];
        $this->actingAs($this->users['sales'])->post($url, $input + [
            'proof' => UploadedFile::fake()->image('kesepakatan-dan-desain.png'),
        ])->assertSessionHasNoErrors();
        $this->post($url, $input + [
            'proof' => UploadedFile::fake()->image('pengiriman-ulang.png'),
            'design' => UploadedFile::fake()->image('desain-ulang.png'),
        ])->assertSessionHasNoErrors();
        $this->assertCount(1, Storage::files('agreements'));
        $this->assertSame([], Storage::files('designs'));
        $agreement = $order->fresh()->current_agreement;
        $this->assertEquals($agreement->proof_path, $agreement->design_path);
        $preview = route('attachments.show', ['design', $agreement->id, 'preview' => 1]);
        $this->get($preview)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($this->users['assistant'])->get($preview)->assertForbidden();
        $this->pay($order, 1000000);
        $this->sales()->confirm($order, $this->token());
        $work = $this->work($order, 150, ['QC final']);
        $this->warehouse()->issueMaterial($work->materials->first(), 150, $this->token());
        $this->acceptTransfers();
        $stage = $work->stages()->first();
        $this->operator()->start($stage, $this->token());
        $this->operator()->submit($stage, 500, null, 'Hasil final diperiksa', $this->token());
        $first = $stage->submissions()->first();
        $this->qc()->inspect($first, ['passed' => 480, 'failed' => 20, 'defect' => 'Lem terlepas', 'cause' => 'proses'], $this->token());
        $this->operator()->submit($stage, 20, $first->id, 'Lem sudah diperbaiki', $this->token());
        $this->qc()->inspect($stage->submissions()->latest('id')->first(), ['passed' => 20, 'failed' => 0], $this->token());
        $this->assertEquals(500, $work->fresh()->final_passed);
        $this->actingAs($this->users['qc'])->get(route('quality.index', ['history' => 1]))->assertOk()
            ->assertSee($work->number);
        $this->get(route('documents.show', ['qc', $first->inspections()->sole()->id]))->assertOk()
            ->assertSee('Lem terlepas');
    }

    public function test_material_shortage_blocks_start_and_partial_issues_cannot_exceed_requirement(): void
    {
        $o = $this->confirmedCustom();
        $w = $this->work($o);
        $stage = $w->stages->first();
        $this->invalid(fn () => $this->operator()->start($stage, $this->token()));
        $this->invalid(fn () => $this->warehouse()->issueMaterial($w->materials->first(), 520, $this->token()));
        $this->warehouse()->issueMaterial($w->materials->first(), 100, $this->token());
        $this->acceptTransfers();
        $this->assertEquals(200, $this->material->fresh()->stock);
        $this->invalid(fn () => $this->operator()->start($stage, $this->token()));
    }

    public function test_custom_end_to_end_with_partial_qc_rework_returned_material_and_final_payment(): void
    {
        $o = $this->confirmedCustom();
        $w = $this->work($o);
        DB::transaction(fn () => Ledger::move($this->users['warehouse'], $this->material, 240, 'Penerimaan uji', 'PO-TEST', 'receipt-test'));
        $this->warehouse()->issueMaterial($w->materials->first(), 520, $this->token());
        $this->acceptTransfers();
        $this->assertEquals(20, $this->material->fresh()->stock);
        foreach ($w->stages as $i => $stage) {
            $this->operator()->start($stage, $this->token());
            $this->operator()->submit($stage, 500, null, 'Tahap selesai', $this->token());
            $sub = $stage->submissions()->latest('id')->first();
            if ($i === 0) {
                $this->qc()->inspect($sub, ['passed' => 200, 'failed' => 0], $this->token());
                $this->qc()->inspect($sub, ['passed' => 280, 'failed' => 20, 'defect' => 'Lem lepas', 'cause' => 'proses'], $this->token());
                $this->operator()->submit($stage, 20, $sub->id, 'Lem diperbaiki', $this->token());
                $retry = $stage->submissions()->latest('id')->first();
                $this->qc()->inspect($retry, ['passed' => 20, 'failed' => 0], $this->token());
                $this->assertEquals(500, $stage->fresh()->passed);
                $this->assertEquals(0, $stage->fresh()->rework);
                $this->invalid(fn () => $this->operator()->submit($stage, 1, $sub->id, 'Duplikasi rework', $this->token()));
            } else {
                $this->qc()->inspect($sub, ['passed' => 500, 'failed' => 0], $this->token());
            }
        }
        $this->production()->handoverOutput($w, 500, 'Hasil fisik diajukan untuk pemeriksaan.', $this->token());
        $this->warehouse()->receiveOutput($w, 500, 'Diterima baik', $this->token());
        $customItem = $o->lines->first()->item;
        $this->assertEquals(500, $customItem->fresh()->stock);
        $this->assertEquals(500, $customItem->fresh()->reserved);
        $this->assertEquals(0, $customItem->fresh()->available);
        $this->assertEquals(200, $this->product->fresh()->stock);
        $this->invalid(fn () => $this->warehouse()->receiveOutput($w, 1, 'Berlebih', $this->token()));
        $ship = ['recipient' => 'Pelanggan', 'lines' => [['line_id' => $o->lines->first()->id, 'quantity' => 500]]];
        $this->invalid(fn () => $this->warehouse()->ship($o, $ship, $this->token()));
        $m = $w->materials->first();
        $this->invalid(fn () => $this->production()->close($w, 'Bahan belum selesai', $this->token()), 'masih tersisa 520');
        $this->pay($o, 1000000);
        $this->actingAs($this->users['clerk'])->get(route('production.show', $w))->assertForbidden();
        $this->get(route('orders.show', $o))->assertOk()->assertSee('id="pengiriman"', false)->assertSee('Catat barang keluar');
        $this->post(route('warehouse.ship', $o), $ship + ['operation_token' => $this->token()])->assertSessionHasNoErrors();
        $this->completeReceipt($o);
        $this->assertEquals('completed', $o->fresh()->status);
        $this->assertEquals('running', $w->fresh()->status);
        $this->assertEquals(520, $m->fresh()->unreconciled);
        $this->warehouse()->returnMaterial($m, 15, 'Sisa layak diperiksa', $this->token());
        $this->operator()->reconcile($m, 505, 0, $this->token());
        $this->assertEquals(35, $this->material->fresh()->stock);
        $this->production()->close($w, 'Seluruh target dan bahan selesai', $this->token());
        $this->completeReceipt($o);
        $this->assertEquals('completed', $o->fresh()->status);
        $this->assertEquals(0, $customItem->fresh()->stock);
        $this->assertEquals(0, $o->fresh()->outstanding);
        foreach (Item::all() as $item) {
            $this->assertEquals((float) $item->stock, (float) StockMovement::where('item_id', $item->id)->sum('quantity'));
        }
    }

    public function test_qc_cannot_exceed_queue_and_next_stage_cannot_exceed_passed_units(): void
    {
        $o = $this->confirmedCustom(20);
        $w = $this->work($o, 20);
        $this->warehouse()->issueMaterial($w->materials->first(), 20, $this->token());
        $this->acceptTransfers();
        $stage = $w->stages->first();
        $this->operator()->start($stage, $this->token());
        $this->operator()->submit($stage, 20, null, 'Selesai', $this->token());
        $sub = $stage->submissions()->first();
        $this->invalid(fn () => $this->qc()->inspect($sub, ['passed' => 21, 'failed' => 0], $this->token()));
        $this->qc()->inspect($sub, ['passed' => 10, 'failed' => 10, 'defect' => 'Sobek', 'cause' => 'bahan'], $this->token());
        $next = $w->stages[1];
        $this->operator()->start($next, $this->token());
        $this->invalid(fn () => $this->operator()->submit($next, 11, null, 'Berlebih', $this->token()));
        $this->invalid(fn () => $this->warehouse()->receiveOutput($w, 1, 'Belum final', $this->token()));
    }

    public function test_scrap_requires_qc_proposal_and_head_decision_and_shortage_survives_closure(): void
    {
        $o = $this->confirmedCustom(10);
        $w = $this->work($o, 10, ['QC final']);
        $m = $w->materials->first();
        $this->warehouse()->issueMaterial($m, 10, $this->token());
        $this->acceptTransfers();
        $stage = $w->stages->first();
        $this->operator()->start($stage, $this->token());
        $this->operator()->submit($stage, 10, null, 'Selesai', $this->token());
        $sub = $stage->submissions()->first();
        $this->qc()->inspect($sub, ['passed' => 8, 'failed' => 2, 'defect' => 'Sobek permanen', 'cause' => 'bahan'], $this->token());
        $this->qc()->proposeScrap($sub, 2, 'Tidak dapat direkat ulang', $this->token());
        $this->invalid(fn () => $this->operator()->submit($stage, 1, $sub->id, 'Sedang diusulkan rusak', $this->token()));
        $this->production()->decideScrap($sub, true, 'Sobek dan tidak layak dipakai', $this->token());
        $this->production()->handoverOutput($w, 8, 'Hasil fisik diajukan untuk pemeriksaan.', $this->token(), allowShortage: true);
        $this->warehouse()->receiveOutput($w, 8, '8 hasil baik diterima', $this->token());
        $this->operator()->reconcile($m, 8, 2, $this->token());
        $this->production()->close($w, 'Kurang 2 pcs akibat rusak permanen', $this->token(), allowShortage: true);
        $this->assertEquals(2, $w->productionRequest->fresh()->remaining);
    }

    public function test_restock_is_customer_free_and_receipt_increases_standard_stock(): void
    {
        $id = (new Warehouse($this->users['warehouse']))->restock($this->product, 100, 'Mencapai target stok', $this->token());
        $need = ProductionRequest::find($id);
        $this->assertNull($need->order_line_id);
        $w = WorkOrder::find($this->production()->issue($need, ['quantity' => 100, 'operator_id' => $this->users['operator']->id, 'start_date' => today(), 'due_date' => today()->addDays(7),
            'priority' => 'normal', 'quality_standard' => 'Rapi dan kuat sesuai standar.', 'materials' => [['item_id' => $this->material->id, 'quantity' => 104]], 'stages' => ['QC final']], $this->token()));
        $this->warehouse()->issueMaterial($w->materials->first(), 104, $this->token());
        $this->acceptTransfers();
        $s = $w->stages->first();
        $this->operator()->start($s, $this->token());
        $this->operator()->submit($s, 100, null, 'Hasil restock selesai', $this->token());
        $this->qc()->inspect($s->submissions()->first(), ['passed' => 100, 'failed' => 0], $this->token());
        $this->production()->handoverOutput($w, 100, 'Hasil fisik diajukan untuk pemeriksaan.', $this->token());
        $this->warehouse()->receiveOutput($w, 100, 'Diterima stok standar', $this->token());
        $this->assertEquals(300, $this->product->fresh()->stock);
        $this->assertEquals(0, $this->product->fresh()->reserved);
    }

    public function test_stock_opname_rejects_changed_baseline_and_counts_below_active_reservation(): void
    {
        $o = $this->ready();
        $this->pay($o, 250000);
        $this->sales()->confirm($o, $this->token());
        $s = new Warehouse($this->users['warehouse']);
        $this->invalid(fn () => $s->adjust($this->product, 200, 99, 'Koreksi stok fisik', $this->token()));
        DB::transaction(fn () => Ledger::move($this->users['warehouse'], $this->product, 10, 'Penerimaan', 'x', 'test-extra'));
        $this->invalid(fn () => $s->adjust($this->product, 200, 200, 'Saldo acuan lama', $this->token()));
        $this->assertEquals(210, $this->product->fresh()->stock);
    }

    public function test_return_customer_inspection_only_adds_accepted_units_and_cannot_repeat(): void
    {
        $o = $this->ready();
        $this->pay($o, 250000);
        $this->sales()->confirm($o, $this->token());
        $this->warehouse()->ship($o, ['recipient' => 'A', 'lines' => [['line_id' => $o->lines->first()->id, 'quantity' => 100]]], $this->token());
        $sl = ShipmentLine::first();
        $this->completeReceipt($o);
        $this->warehouse()->returnCustomer($sl, 10, 7, '7 layak 3 ditahan', $this->token());
        $this->assertEquals(107, $this->product->fresh()->stock);
        $this->invalid(fn () => $this->warehouse()->returnCustomer($sl, 91, 91, 'Melebihi pengeluaran', $this->token()));
        $this->actingAs($this->users['warehouse'])->get(route('warehouse.tasks', ['group' => 'in', 'tab' => 'retur']))
            ->assertOk()->assertSee($sl->shipment->number)->assertSee('3 tidak layak jual');
    }

    public function test_delivered_order_is_listed_once_in_outgoing_history_and_not_as_return(): void
    {
        $o = $this->ready();
        $this->pay($o, 250000);
        $this->sales()->confirm($o, $this->token());
        $out = ['group' => 'out', 'tab' => 'pelanggan'];
        $this->actingAs($this->users['warehouse'])->get(route('warehouse.tasks', $out))->assertOk()->assertSee($o->number);

        $this->warehouse()->ship($o, ['recipient' => 'A', 'lines' => [['line_id' => $o->lines->first()->id, 'quantity' => 100]]], $this->token());
        $this->get(route('warehouse.tasks', $out))->assertOk()->assertSee($o->number);
        $this->completeReceipt($o);

        $this->get(route('warehouse.tasks', $out))->assertOk()->assertSee('Tidak ada pesanan yang sesuai');
        $this->get(route('warehouse.tasks', $out + ['sub' => 'riwayat']))->assertOk()->assertSee($o->number);
        $this->get(route('warehouse.tasks', ['group' => 'in', 'tab' => 'retur']))->assertOk()
            ->assertDontSee('Pesanan terkirim')->assertSee('Belum ada retur');
    }

    public function test_inventory_lists_only_shared_stock_without_custom_results(): void
    {
        $work = $this->work($this->confirmedCustom(10), 10, ['QC final']);
        $custom = $work->productionRequest->item;
        $this->assertSame('custom', $custom->kind);
        $this->actingAs($this->users['warehouse'])->get(route('inventory.index', ['q' => $custom->code]))
            ->assertOk()->assertDontSee('Hasil Custom')->assertDontSee(route('inventory.show', $custom), false);
        $this->get(route('inventory.index', ['q' => $this->product->code]))->assertOk()->assertSee($this->product->name);
    }

    public function test_server_authorization_prevents_operator_qc_and_sales_warehouse_mutations(): void
    {
        $this->actingAs($this->users['operator'])->get(route('quality.index'))->assertForbidden();
        $this->actingAs($this->users['sales'])->get(route('purchases.create'))->assertForbidden();
        $this->actingAs($this->users['clerk'])->get(route('settings'))->assertForbidden();
        $this->actingAs($this->users['qc'])->post(route('master.save', 'products'), ['name' => 'Hacked'])->assertForbidden();
        $this->actingAs($this->users['sales'])->post(route('inventory.action', [$this->product, 'adjust']), ['operation_token' => $this->token(), 'baseline' => 200, 'counted' => 300, 'reason' => 'Tidak berhak'])->assertForbidden();
    }

    public function test_private_attachments_and_financial_data_are_hidden_from_production_roles(): void
    {
        $o = $this->confirmedCustom();
        $w = $this->work($o);
        $this->actingAs($this->users['production'])->get(route('orders.show', $o))->assertOk()
            ->assertDontSee('Riwayat pembayaran')->assertDontSee('BANK-TEST')->assertDontSee('Alamat snapshot')->assertDontSee('Nota pesanan');
        $this->get(route('attachments.show', ['proof', Agreement::first()->id]))->assertForbidden();
        $this->actingAs($this->users['qc'])->get(route('orders.show', $o))->assertForbidden();
        $this->get(route('production.show', $w))->assertOk()->assertSee('Standar mutu')->assertDontSee('Bahan & realisasi');
        $this->get(route('documents.show', ['work', $w->id]))->assertForbidden();
        $this->post(route('stages.action', [$w->stages()->first(), 'start']))->assertForbidden();
        $this->actingAs($this->users['operator'])->get(route('production.show', $w))->assertOk()->assertSee('Standar mutu');
        $this->get(route('orders.show', $o))->assertForbidden();
        $this->get(route('attachments.show', ['design', $w->agreement_id]))->assertDownload();
        $other = User::create(['name' => 'Other', 'email' => 'other@test.test', 'role' => 'operator', 'password' => 'password']);
        $this->actingAs($other)->get(route('production.show', $w))->assertForbidden();
        $this->get(route('attachments.show', ['design', Agreement::first()->id]))->assertForbidden();
        $this->get(route('references.show', $w->number))->assertForbidden();
        $this->get(route('search', ['q' => $w->number]))->assertOk()->assertDontSee(route('production.show', $w), false);
    }

    public function test_role_navigation_and_module_urls_use_the_same_permissions(): void
    {
        $modules = ['orders.index', 'catalog', 'bom.index', 'production.index', 'quality.index', 'inventory.index', 'purchases.index', 'warehouse.tasks', 'reports', 'settings', 'pricing.index', 'payments.index'];
        $allowed = [
            'sales' => ['orders.index', 'catalog'],
            'leader' => ['reports', 'pricing.index'],
            'assistant' => ['reports', 'purchases.index', 'pricing.index', 'payments.index'],
            'production' => ['bom.index', 'production.index', 'reports'],
            'operator' => ['production.index'],
            'qc' => ['production.index', 'quality.index'],
            'warehouse' => ['inventory.index', 'purchases.index', 'warehouse.tasks', 'reports'],
            'clerk' => ['inventory.index', 'purchases.index', 'warehouse.tasks'],
            'admin' => ['settings'],
        ];

        foreach ($allowed as $role => $visibleModules) {
            $this->actingAs($this->users[$role]);
            $dashboard = $this->followingRedirects()->get('/')->assertOk();
            foreach ($modules as $module) {
                $url = route($module);
                if (in_array($module, $visibleModules, true)) {
                    $navUrl = match (true) {
                        $module === 'warehouse.tasks' => route('warehouse.tasks', ['group' => 'in']),
                        $module === 'reports' && $role === 'warehouse' => route('reports', ['module' => 'inventory']),
                        default => $url,
                    };
                    if (
                        ($module === 'purchases.index' && $role === 'clerk')
                        || ($module === 'bom.index' && $role === 'production')
                        || ($module === 'production.index' && $role === 'qc')
                    ) {
                        $dashboard->assertDontSee('href="'.$url.'"', false);
                    } elseif ($module !== 'purchases.index' || $role !== 'leader') {
                        $dashboard->assertSee('href="'.$navUrl.'"', false);
                    }
                    $this->get($url)->assertOk();
                } else {
                    $dashboard->assertDontSee('href="'.$url.'"', false);
                    $this->get($url)->assertForbidden();
                }
            }
        }
    }

    public function test_supervisors_can_access_all_reports_without_performing_operational_tasks(): void
    {
        $order = $this->confirmedCustom();
        $work = $this->work($order);

        foreach (['leader', 'assistant'] as $role) {
            $this->actingAs($this->users[$role])->get('/')->assertOk()->assertSee($role === 'leader' ? 'Status operasional' : 'Pekerjaan Asisten Pimpinan');
            $this->get(route('reports'))->assertOk()->assertSee('module=production')->assertSee('module=warehouse')
                ->assertDontSee('Cari dokumen atau item');
            foreach (array_keys(Access::REPORTS) as $module) {
                $this->get(route('reports', ['module' => $module, 'print' => 1]))->assertOk();
                $this->get(route('reports', ['module' => $module, 'export' => 'csv']))->assertDownload();
            }
            foreach ([
                route('orders.show', $order), route('production.show', $work), route('references.show', $work->number),
                route('search', ['q' => $order->number]), route('attachments.show', ['design', $work->agreement_id]),
                route('documents.show', ['invoice', $order->id]), route('master.index', 'users'),
            ] as $url) {
                $this->get($url)->assertForbidden();
            }
            $this->post(route('stages.action', [$work->stages->first(), 'start']))->assertForbidden();
            $this->post(route('settings.save'))->assertForbidden();
        }
    }

    public function test_operator_submission_appears_in_qc_queue_and_can_continue_to_next_stage(): void
    {
        $work = $this->work($this->confirmedCustom(), 150, ['Cetak', 'QC final']);
        [$stage, $final] = $work->stages->all();
        $queue = route('quality.index');
        $detail = route('production.show', $work);
        $start = route('stages.action', [$stage, 'start']);
        $submit = route('stages.action', [$stage, 'submit']);
        $startFinal = route('stages.action', [$final, 'start']);

        $this->actingAs($this->users['operator'])->get($detail)->assertOk()->assertSee('Menunggu Gudang')
            ->assertDontSee($start, false);
        $this->warehouse()->issueMaterial($work->materials->first(), 150, $this->token());
        $this->acceptTransfers();
        $this->actingAs($this->users['qc'])->get($queue)->assertOk()->assertSee('Antrean QC kosong')
            ->assertDontSee($work->number);
        $this->post($start)->assertForbidden();

        $this->actingAs($this->users['operator'])->get($detail)->assertOk()->assertSee($start, false)
            ->assertDontSee($startFinal, false);
        $this->post($start, ['operation_token' => $this->token()])->assertRedirect($detail.'#tahap-'.$stage->id);
        $this->get($detail)->assertOk()->assertSee('Catat &amp; ajukan QC', false);
        $this->actingAs($this->users['qc'])->get($queue)->assertOk()->assertSee('Antrean QC kosong');
        $this->post($submit)->assertForbidden();

        // Hasil tidak boleh diajukan tanpa bukti bertanda tangan Operator.
        $this->actingAs($this->users['operator'])->get($detail)->assertSee('Bukti bertanda tangan Operator')->assertSee('data-proof-form="stage-submission"', false);
        $this->post($submit, ['operation_token' => $this->token(), 'quantity' => 20, 'notes' => 'Tanpa bukti.'])->assertSessionHasErrors('bukti_pengajuan');
        $this->assertSame(0, $stage->submissions()->count());
        $this->get(route('stages.sample-proof', [$stage, 'quantity' => 20]))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('stages.submission-preview', [$stage, 'quantity' => 20]))->assertOk()->assertSee('Lembar Pengajuan Pemeriksaan QC')->assertSee('DRAF');
        $this->actingAs($this->users['qc'])->get(route('stages.sample-proof', $stage))->assertForbidden();

        $this->actingAs($this->users['operator'])->post($submit, [
            'operation_token' => $this->token(), 'quantity' => 20, 'notes' => 'Hasil cetak siap diperiksa.', 'use_sample_proof' => 1,
        ])->assertSessionHas('success', 'Hasil masuk antrean pemeriksaan Staf QC.');
        $inspect = route('quality.action', [$stage->submissions()->first(), 'inspect']);
        $inspection = ['operation_token' => $this->token(), 'passed' => 12, 'failed' => 0, 'bukti_qc' => UploadedFile::fake()->image('qc-1.png'), 'from_queue' => 1];
        $this->post($inspect, $inspection)->assertForbidden();

        $submission = $stage->submissions()->first();
        $proof = route('attachments.show', ['submission-proof', $submission->id, 'preview' => 1]);
        $this->assertStringStartsWith('qc-submissions/', $submission->bukti_pengajuan_path);
        $this->actingAs($this->users['sales'])->get($proof)->assertForbidden();
        $this->actingAs($this->users['qc'])->get($proof)->assertOk();
        $this->get(route('documents.show', ['qc-submission', $submission->id]))->assertOk()->assertSee('Operator Produksi')->assertDontSee('Staf QC Pemeriksa');

        $this->actingAs($this->users['qc'])->get($queue)->assertOk()->assertSee('20 pcs belum diperiksa')->assertSee('Lihat bukti')
            ->assertSee('Hasil cetak siap diperiksa.')->assertSee($inspect, false);
        $this->post($inspect, $inspection)->assertRedirect($queue);
        $this->get($queue)->assertOk()->assertSee('8 pcs belum diperiksa');
        $this->post($inspect, ['operation_token' => $this->token(), 'passed' => 8, 'failed' => 0, 'bukti_qc' => UploadedFile::fake()->image('qc-2.png'), 'from_queue' => 1])->assertRedirect($queue);
        $this->get($queue)->assertOk()->assertSee('Antrean QC kosong')->assertDontSee($inspect, false);
        $this->actingAs($this->users['operator'])->get($detail)->assertOk()->assertSee($startFinal, false);
    }

    public function test_sales_and_warehouse_only_see_related_data_across_modules(): void
    {
        $draft = $this->ready();
        $order = $this->confirmedCustom();
        $work = $this->work($order);
        $this->actingAs($this->users['sales'])->get(route('orders.show', $order))->assertOk()
            ->assertSee($work->number)->assertDontSee(route('production.show', $work), false);
        $this->get(route('production.show', $work))->assertForbidden();
        $this->get(route('documents.show', ['work', $work->id]))->assertForbidden();
        $this->post(route('warehouse.ship', $order))->assertForbidden();
        $this->get(route('attachments.show', ['design', $work->agreement_id]))->assertDownload();
        $this->get(route('search', ['q' => $this->material->code]))->assertOk()->assertDontSee($this->material->name);
        $this->get(route('search', ['q' => $this->product->code]))->assertOk()->assertSee($this->product->name);

        $this->actingAs($this->users['clerk'])->get(route('orders.show', $draft))->assertForbidden();
        $this->get(route('search', ['q' => $draft->number]))->assertOk()->assertDontSee(route('orders.show', $draft), false);
        $this->get(route('warehouse.tasks', ['group' => 'out']))->assertOk()->assertSee($order->number)->assertDontSee($draft->number);
        $this->get(route('orders.show', $order))->assertOk()->assertSee('Ambil di pabrik')->assertDontSee('Alamat snapshot')
            ->assertSee('Belum lunas')->assertDontSee('BANK-TEST')->assertDontSee('Riwayat pembayaran');
        $this->get(route('production.show', $work))->assertForbidden();
        $this->get(route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan']))->assertOk()->assertSee($work->number);
        $this->get(route('attachments.show', ['design', $work->agreement_id]))->assertForbidden();
        $this->get(route('documents.show', ['work', $work->id]))->assertForbidden();
    }

    public function test_clerk_reads_released_purchase_quantities_without_financial_details(): void
    {
        $warehouse = new Warehouse($this->users['warehouse']);
        $data = ['supplier_id' => $this->supplier->id, 'expected_date' => today()->toDateString(), 'reason' => 'Persediaan Kraft', 'channel' => 'Email',
            'lines' => [['item_id' => $this->material->id, 'quantity' => 20, 'unit_price' => 12345]]];
        $released = PurchaseOrder::findOrFail($warehouse->purchase($data, $this->token()));
        $this->releasePurchase($released);
        $pending = PurchaseOrder::findOrFail($warehouse->purchase($data + ['supply_override' => 'Pengadaan terpisah untuk sampel supplier.'], $this->token()));

        $this->actingAs($this->users['clerk'])->get(route('purchases.index'))->assertOk()
            ->assertSee($released->number)->assertDontSee($pending->number)->assertDontSee('Nilai PO');
        $this->get(route('purchases.show', $pending))->assertForbidden();
        $this->get(route('purchases.show', $released))->assertOk()
            ->assertSee('Konfirmasi penerimaan')->assertDontSee('Rp12.345')->assertDontSee('Rp246.900');
        $this->get(route('documents.show', ['purchase', $released->id]))->assertForbidden();
        $this->actingAs($this->users['assistant'])->get(route('purchases.show', $pending))->assertOk()->assertSee('Rp246.900');
        $this->get(route('purchases.index'))->assertOk()->assertSee($pending->number)->assertSee($released->number);
        $this->actingAs($this->users['warehouse'])->get(route('documents.show', ['purchase', $released->id]))->assertOk()->assertSee('Rp12.345');
    }

    public function test_stock_limits_are_audited_and_only_warehouse_head_can_change_them(): void
    {
        $url = route('inventory.action', [$this->material, 'limits']);
        $data = ['minimum' => '300.000', 'target' => '410.125', 'operation_token' => $this->token()];
        $balance = $this->material->fresh()->only(['stock', 'reserved', 'unit', 'price']);
        $movements = StockMovement::count();
        foreach (['clerk', 'leader', 'assistant', 'production', 'admin'] as $role) {
            $this->actingAs($this->users[$role])->post($url, $data)->assertForbidden();
            $this->get(route('purchases.create', ['item_id' => $this->material->id, 'recommendation' => 1]))->assertForbidden();
        }
        $this->actingAs($this->users['warehouse']);
        $this->get(route('inventory.show', $this->material))->assertOk()->assertSee('Atur target stok');
        $this->post($url, array_replace($data, ['minimum' => '-1']))->assertSessionHasErrors('minimum');
        $this->post($url, array_replace($data, ['target' => '299.900']))->assertSessionHasErrors('target');
        $this->post($url, array_replace($data, ['target' => '410.0123']))->assertSessionHasErrors('target');
        $this->post(route('inventory.action', [$this->product, 'limits']), $data)->assertSessionHasErrors('target');
        $this->post($url, $data)->assertRedirect(route('inventory.show', $this->material));
        $this->get(route('inventory.index', ['kind' => 'material', 'filter' => 'minimum']))->assertOk()->assertSee('Batas minimum')->assertSee($this->material->name);
        $this->assertSame('minimum', $this->material->fresh()->stock_state);
        $this->assertSame($balance, $this->material->fresh()->only(['stock', 'reserved', 'unit', 'price']));
        $this->assertSame($movements, StockMovement::count());
        $this->assertDatabaseHas('jejak_audit', ['subject_type' => 'item', 'subject_id' => $this->material->id, 'action' => 'Batas stok diperbarui']);
        $this->assertDatabaseCount('pesanan_pembelian', 0);
        $this->actingAs($this->users['clerk'])->get(route('inventory.show', $this->material))->assertOk()->assertSee('Batas minimum')->assertDontSee('Simpan batas stok');
        $this->actingAs($this->users['leader'])->get(route('reports', ['module' => 'inventory']))->assertOk()->assertSee('Batas minimum');
        $empty = Item::create(['kind' => 'material', 'name' => 'Bahan kosong', 'code' => 'KOSONG']);
        $this->assertSame('empty', $empty->fresh()->stock_state);
        $this->assertSame(0.0, MaterialPurchasePlan::forItems(collect([$empty->fresh()]))[$empty->id]['suggested']);
    }

    public function test_material_purchase_suggestion_tracks_approval_receipts_and_closed_remainders(): void
    {
        $head = new Warehouse($this->users['warehouse']);
        $assistant = new Warehouse($this->users['assistant']);
        $head->adjust($this->material, 300, 80, 'Hitung ulang Kraft untuk uji', $this->token());
        $head->stockLimits($this->material, 100, 300, $this->token());
        $this->material->update(['supplier_id' => $this->supplier->id]);
        $plan = fn () => MaterialPurchasePlan::forItems(collect([$this->material->fresh()]))[$this->material->id];
        $this->assertSame('low', $this->material->fresh()->stock_state);
        $this->assertSame(220.0, $plan()['suggested']);
        $this->actingAs($this->users['warehouse'])->get(route('dashboard'))->assertOk()->assertSee('Saran beli 220 lembar');
        $this->get(route('purchases.create', ['item_id' => $this->material->id, 'recommendation' => 1]))->assertOk()->assertSee('Saran pembelian Kraft 150 gsm 220 lembar');
        $this->assertDatabaseCount('pesanan_pembelian', 0);
        $request = ['supplier_id' => $this->supplier->id, 'expected_date' => today()->toDateString(), 'reason' => 'Stok Kraft rendah', 'channel' => 'Email',
            'recommendation_item_id' => $this->material->id, 'lines' => [['item_id' => $this->material->id, 'quantity' => 220, 'unit_price' => 1000]]];
        $token = $this->token();
        $pending = PurchaseOrder::findOrFail($head->purchase($request, $token));
        $this->assertSame($pending->id, $head->purchase($request, $token));
        $this->assertSame(220.0, $plan()['pending']);
        $this->assertSame(80.0, $plan()['projection']);
        $this->assertSame(0.0, $plan()['suggested']);
        $this->invalid(fn () => $head->purchase($request, $this->token()), 'saran terbaru 0 lembar');
        $assistant->reviewPurchase($pending, false, 'Periksa penawaran lain.', $this->token());
        $this->assertSame(220.0, $plan()['suggested']);

        foreach ([150, 20] as $quantity) {
            $request['lines'][0]['quantity'] = $quantity;
            $sent = PurchaseOrder::findOrFail($head->purchase($request, $this->token()));
            $assistant->reviewPurchase($sent, true, 'Sesuai kebutuhan.', $this->token());
            $this->assertSame((float) $quantity, $plan()['pending']);
            $this->assertSame(0.0, $plan()['ordered']);
            $assistant->contactSupplier($sent, ['channel' => 'Email'], true, $this->token());
            $this->assertSame(80.0 + $quantity, $plan()['projection']);
            $this->assertSame(0.0, $plan()['suggested']);
            $this->assertSame('low', $this->material->fresh()->stock_state);
            if ($quantity === 20) {
                $line = $sent->lines()->firstOrFail();
                $this->warehouse()->receivePurchase($line, ['accepted' => 9.5, 'rejected' => 2, 'reference' => 'PAR-20', 'notes' => 'Parsial layak dan ditolak.'], $this->token());
                $this->assertSame(89.5, $this->material->fresh()->available);
                $this->assertSame(10.5, $plan()['ordered']);
                $this->assertSame(100.0, $plan()['projection']);
                $this->warehouse()->returnSupplier($line->receipts()->firstOrFail(), 2, 'Bahan ditolak dikembalikan.', $this->token());
                $this->assertSame(10.5, $plan()['ordered']);
                $this->assertSame(89.5, $this->material->fresh()->available);
            }
            $head->closePurchase($sent, 'Supplier tidak melanjutkan sisa PO.', $this->token());
            $this->assertSame(0.0, $plan()['ordered']);
        }
        $this->assertSame(210.5, $plan()['suggested']);
    }

    public function test_material_plan_counts_remaining_spk_demand_and_checks_po_deadline(): void
    {
        $head = new Warehouse($this->users['warehouse']);
        $head->stockLimits($this->material, 100, 300, $this->token());
        $work = $this->work($this->confirmedCustom());
        $plan = fn () => MaterialPurchasePlan::forItems(collect([$this->material->fresh()]))[$this->material->id];
        $this->assertSame('safe', $this->material->fresh()->stock_state);
        $this->assertSame(220.0, $plan()['shortage']);
        $this->assertSame(520.0, $plan()['suggested']);
        $this->assertSame($work->id, $plan()['work']->id);
        $this->actingAs($this->users['production'])->get(route('production.show', $work))->assertOk()->assertDontSee('Bebas 300 lembar');
        $this->actingAs($this->users['warehouse'])->get(route('production.show', $work))->assertForbidden();
        $this->actingAs($this->users['warehouse'])->get(route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan']))->assertOk()->assertSee('Kurang 220 lembar');
        $this->warehouse()->issueMaterial($work->materials()->firstOrFail(), 100, $this->token());
        $this->acceptTransfers();
        $this->assertSame(420.0, $plan()['demand']);
        $this->assertSame(-220.0, $plan()['projection']);
        $sent = PurchaseOrder::findOrFail($head->purchase(['supplier_id' => $this->supplier->id, 'expected_date' => $work->due_date->copy()->addDay()->toDateString(),
            'work_order_id' => $work->id, 'reason' => 'Kebutuhan produksi Kraft', 'channel' => 'Email',
            'lines' => [['item_id' => $this->material->id, 'quantity' => 520, 'unit_price' => 1000]]], $this->token()));
        $this->releasePurchase($sent);
        $this->assertSame(0.0, $plan()['suggested']);
        $this->assertSame(220.0, $plan()['deadline_gap']);
        $sent->update(['expected_date' => $work->due_date]);
        $this->assertSame(0.0, $plan()['deadline_gap']);
        $sent->update(['expected_date' => today()->subDay()]);
        $this->assertSame(520.0, $plan()['overdue']);
        $this->assertSame(220.0, $plan()['deadline_gap']);
        $this->assertSame(0.0, $plan()['suggested']);
        $order = $this->ready();
        $this->pay($order, 250000);
        $this->sales()->confirm($order, $this->token());
        $this->assertSame(100, StockPlan::for($this->product)['suggested']);
        $this->assertCount(0, MaterialPurchasePlan::forItems(collect([$this->product->fresh()])));
    }

    public function test_report_export_and_screen_share_the_same_confirmed_sales_query(): void
    {
        $a = $this->ready();
        $this->ready();
        $this->pay($a, 250000);
        $this->sales()->confirm($a, $this->token());
        $this->actingAs($this->users['leader']);
        $args = ['module' => 'sales', 'from' => today()->toDateString(), 'to' => today()->toDateString()];
        $data = Reports::data('sales', $args['from'], $args['to']);
        $this->assertCount(1, $data['rows']);
        $this->assertEquals(250000, $data['rows']->first()[4]);
        $this->get(route('reports', $args))->assertOk()->assertSee($a->number)->assertSee('Rp250.000');
        $csv = $this->get(route('reports', $args + ['export' => 'csv']));
        $csv->assertOk();
        $this->assertStringContainsString($a->number, $csv->streamedContent());
        $this->get(route('documents.show', ['invoice', $a->id]))->assertForbidden();
        $this->actingAs($this->users['sales'])->get(route('documents.show', ['invoice', $a->id]))->assertOk()->assertSee('Rp250.000');
        $this->actingAs($this->users['sales'])->get(route('reports', ['module' => 'warehouse']))->assertForbidden();
    }

    public function test_catalog_exports_a4_active_products_in_all_filtered_and_selected_scopes(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAACAAAAAYCAIAAAAUMWhjAAAAJUlEQVR4nGOYUeBAU8QwasGoBaMWjFowasGoBaMWjFowY0hYAAA3XNgumwPVSQAAAABJRU5ErkJggg==');
        $this->actingAs($this->users['admin'])->post(route('master.save', ['products', $this->product->id]), [
            'name' => $this->product->name, 'code' => $this->product->code, 'color' => 'kraft', 'active' => '1',
            'material' => 'Kraft 150 gsm', 'dimensions' => '25 × 12 × 32 cm', 'location' => 'INTERNAL-ONLY',
            'photo' => UploadedFile::fake()->createWithContent('produk.png', $png),
        ])->assertRedirect(route('master.index', 'products'));
        Storage::disk('local')->assertExists($this->product->fresh()->photo_path);
        foreach (range(1, 4) as $i) {
            Item::create(['kind' => 'product', 'code' => 'PDF-'.$i, 'name' => 'Varian katalog '.$i, 'price' => 3000]);
        }
        $inactive = Item::create(['kind' => 'product', 'code' => 'PDF-OFF', 'name' => 'Produk arsip PDF', 'active' => false]);
        $this->actingAs($this->users['sales'])->get(route('catalog'))->assertOk()
            ->assertSee('Unduh katalog PDF')->assertSee('type="checkbox" name="ids[]"', false)
            ->assertDontSee($inactive->name)->assertDontSee('INTERNAL-ONLY');
        $this->get(route('catalog.photo', $this->product))->assertOk()->assertHeader('Content-Type', 'image/png');
        $renderedIds = [];
        view()->composer('documents.catalog', function ($view) use (&$renderedIds) {
            $renderedIds = $view->getData()['pages']->collapse()->pluck('item.id')->all();
        });
        foreach ([
            [['scope' => 'all'], 2],
            [['scope' => 'filtered', 'q' => 'Kraft', 'filter' => 'available'], 1],
            [['scope' => 'selected', 'ids' => [$this->product->id, Item::where('code', 'PDF-3')->firstOrFail()->id]], 1],
            [['scope' => 'selected', 'ids' => [$this->product->id, $inactive->id]], 1],
        ] as [$query, $pages]) {
            $response = $this->get(route('catalog.pdf', $query))->assertOk()->assertHeader('Content-Type', 'application/pdf')
                ->assertHeader('Content-Disposition', 'attachment; filename="Katalog_Produk_Paperbag_Abadi_'.today()->toDateString().'.pdf"');
            $this->assertStringStartsWith('%PDF-', $response->getContent());
            if ($query['scope'] === 'selected') {
                $this->assertEqualsCanonicalizing(array_diff($query['ids'], [$inactive->id]), $renderedIds);
            }
            $this->assertSame($pages, preg_match_all('/\/Type\s*\/Page\b/', $response->getContent()));
            $this->assertStringContainsString('/MediaBox [0.000 0.000 595.280 841.890]', $response->getContent());
            $this->assertTrue(str_contains($response->getContent(), '/Subtype /Image'), 'Foto produk harus tertanam di PDF.');
        }
        $this->get(route('catalog.pdf', ['scope' => 'selected', 'ids' => [$inactive->id]]))->assertRedirect(route('catalog'))->assertSessionHasErrors('catalog');
        foreach (['production', 'qc', 'clerk', 'leader'] as $role) {
            $this->actingAs($this->users[$role])->get(route('catalog.pdf', ['scope' => 'all']))->assertForbidden();
        }
    }

    public function test_bom_reference_keeps_spk_standard_and_approved_requirements_separate(): void
    {
        $saved = fn ($quantity) => ['materials' => [['material_id' => $this->material->id, 'per_unit' => $quantity]]];
        $this->actingAs($this->users['sales'])->post(route('bom.save', $this->product), $saved('1.04000'))->assertForbidden();
        $this->actingAs($this->users['production'])->post(route('bom.save', $this->product), $saved('1.04000'))->assertRedirect();
        $this->get(route('bom.index'))->assertOk()->assertSee('Terisi')->assertSee($this->product->name);
        $restock = ProductionRequest::findOrFail((new Warehouse($this->users['warehouse']))->restock($this->product, 200, 'Bahan standar uji', $this->token()));
        $this->get(route('production.create', $restock))->assertOk()->assertSee('value="208"', false);
        $data = ['quantity' => 200, 'operator_id' => $this->users['operator']->id, 'start_date' => today(),
            'due_date' => today()->addDays(7), 'priority' => 'normal', 'quality_standard' => 'Rapi dan sesuai contoh standar.',
            'materials' => [['item_id' => $this->material->id, 'quantity' => 210]], 'stages' => ['Potong', 'QC final']];
        $work = WorkOrder::findOrFail($this->production()->issue($restock, $data, $this->token()));
        $material = $work->materials()->firstOrFail();
        $this->assertEquals(208, $material->standard_quantity);
        $this->assertSame(210.0, $material->initial);
        $this->assertSame(300.0, $this->material->fresh()->available);
        $this->post(route('bom.save', $this->product), $saved('1.08000'))->assertRedirect();
        $this->assertEquals(208, $material->fresh()->standard_quantity);
        $this->assertSame(210.0, $material->fresh()->initial);
        $order = $this->confirmedCustom(30);
        $custom = $order->lines()->firstOrFail()->productionRequest;
        $this->actingAs($this->users['production'])->get(route('production.create', [$custom, 'bom_item_id' => $this->product->id]))
            ->assertOk()->assertSee('value="33"', false)->assertSee('Periksa spesifikasi acuan');
        $customWork = WorkOrder::findOrFail($this->production()->issue($custom, array_replace($data, ['quantity' => 30,
            'bom_item_id' => $this->product->id, 'tinjau_acuan' => true, 'materials' => [['item_id' => $this->material->id, 'quantity' => 36]]]), $this->token()));
        $this->assertEquals(33, $customWork->materials()->firstOrFail()->standard_quantity);
        $this->assertSame(36.0, $customWork->materials()->firstOrFail()->initial);
        $this->assertEquals(1.08, $this->product->bom()->firstOrFail()->per_unit);
        $this->warehouse()->issueMaterial($material, 200, $this->token());
        $this->acceptTransfers();
        $this->operator()->reconcile($material, 195, 5, $this->token());
        $this->get(route('production.show', $work))->assertOk()->assertSee('Pemakaian bahan')->assertSee('Selesai')->assertDontSee('terhadap awal');
    }

    public function test_operator_records_usage_of_all_materials_in_one_form(): void
    {
        $work = $this->work($this->confirmedCustom(), 20);
        $material = $work->materials()->firstOrFail();
        $this->warehouse()->issueMaterial($material, (float) $material->quantity, $this->token());
        $this->acceptTransfers();
        $issued = (float) $material->fresh()->issued;
        $url = route('production.material-usage', $work);
        $payload = fn (float $consumed, float $waste) => ['operation_token' => $this->token(), 'materials' => [$material->id => compact('consumed', 'waste')]];

        $this->actingAs($this->users['operator'])->get(route('production.show', $work))->assertOk()
            ->assertSee('material-usage-dialog')->assertSee('Belum dicatat')->assertDontSee('berselisih');
        $this->actingAs($this->users['production'])->get(route('production.show', $work))->assertOk()
            ->assertSee('Pemakaian bahan')->assertDontSee('material-usage-dialog');
        $this->post($url, $payload($issued, 0))->assertForbidden();

        $this->actingAs($this->users['operator'])->post($url, $payload($issued, 1))->assertSessionHasErrors('operation');
        $this->post($url, ['operation_token' => $this->token(), 'materials' => [999999 => ['consumed' => 1, 'waste' => 0]]])->assertSessionHasErrors('operation');
        $this->assertSame(0.0, (float) $material->fresh()->consumed);

        $this->post($url, $payload($issued - 3, 1))->assertSessionHasNoErrors();
        $this->assertSame(2.0, $material->fresh()->unreconciled);
        $this->get(route('production.show', $work))->assertSee('Sisa 2 ');
        $this->post($url, $payload($issued - 1, 1))->assertSessionHasNoErrors();
        $this->assertSame(0.0, $material->fresh()->unreconciled);
    }

    public function test_all_low_materials_can_be_bought_in_one_request(): void
    {
        $second = Item::create(['code' => 'BB-TES-2', 'name' => 'Kertas Ivory Tes', 'kind' => 'material', 'unit' => 'lembar',
            'stock' => 0, 'minimum' => 100, 'target' => 400]);
        $this->material->update(['minimum' => 5000, 'target' => 6000]);
        $need = 6000 - (float) $this->material->fresh()->available;

        $this->actingAs($this->users['warehouse'])->get(route('inventory.index'))->assertOk()
            ->assertSee('Beli semua')->assertSee(route('purchases.create', ['restock' => 1]), false);
        $form = $this->get(route('purchases.create', ['restock' => 1]))->assertOk()->assertSee('Beli bahan');
        $lines = collect($form->viewData('lines'))->keyBy('item_id');
        $this->assertSame(400.0, $lines[$second->id]['quantity']);
        $this->assertSame($need, $lines[$this->material->id]['quantity']);

        $this->post(route('purchases.store'), ['operation_token' => $this->token(), 'supplier_id' => Supplier::firstOrFail()->id,
            'expected_date' => today()->addDays(3)->toDateString(), 'channel' => 'WhatsApp',
            'lines' => $lines->map(fn ($line) => ['item_id' => $line['item_id'], 'quantity' => $line['quantity'], 'unit_price' => 500])->values()->all(),
        ])->assertSessionHasNoErrors();
        $this->assertSame($lines->count(), PurchaseOrder::latest('id')->firstOrFail()->lines()->count());

        // Bahan yang sudah diajukan tidak ditawarkan lagi.
        $this->get(route('inventory.index'))->assertOk()->assertDontSee('Beli semua');
        $this->actingAs($this->users['clerk'])->get(route('inventory.index'))->assertOk()->assertDontSee('Beli semua');
    }

    public function test_recording_usage_suggests_real_need_and_returns_leftover_directly(): void
    {
        $work = $this->work($this->confirmedCustom(), 20);
        $this->assertSame(500, (int) $work->quantity);
        $material = $work->materials()->firstOrFail();
        $material->update(['quantity' => 21, 'initial_quantity' => 21, 'dasar_perhitungan' => ['per_unit_dipilih' => 0.04, 'cadangan_dipilih' => 5]]);
        $this->warehouse()->issueMaterial($material, 21, $this->token());
        $this->acceptTransfers();

        // 21 dikirim dengan cadangan 5%, kebutuhan sebenarnya 20, jadi sisa yang disarankan 1.
        $this->assertSame(20.0, $material->fresh()->expected_usage);
        $this->assertSame(1.0, $material->fresh()->suggested_return);

        $this->operator()->start($work->stages()->orderBy('position')->firstOrFail(), $this->token());
        $url = route('production.material-usage', $work);
        foreach ($work->stages()->orderBy('position')->get() as $stage) {
            if (! $stage->started_at) {
                $this->operator()->start($stage, $this->token());
            }
            $this->operator()->submit($stage->fresh(), 500, null, 'Selesai', $this->token());
            if ($stage->requires_qc) {
                $this->qc()->inspect($stage->submissions()->sole(), ['passed' => 500, 'failed' => 0], $this->token());
            }
        }
        // Setelah pemakaian disimpan, formulir pengembalian terbuka dengan sisa yang sudah terisi.
        $this->actingAs($this->users['operator'])->post($url, ['operation_token' => $this->token(), 'materials' => [$material->id => ['consumed' => 20, 'waste' => 0]]])
            ->assertSessionHasNoErrors()->assertSessionHasInput('_dialog', 'dialog-request-srb');
        $this->assertSame(1.0, $material->fresh()->returnable);

        // Pengajuan wajib berbukti dari Produksi, lalu menunggu diambil.
        $request = ['operation_token' => $this->token(), 'lines' => [['material_requirement_id' => $material->id, 'quantity' => 1]]];
        $this->post(route('returns.request', $work), $request)->assertSessionHasErrors('bukti_kirim');
        $this->get(route('returns.sample-request-proof', ['work' => $work, 'lines' => $request['lines']]))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->post(route('returns.request', $work), $request + ['use_sample_proof' => '1'])->assertSessionHasNoErrors();
        $return = MaterialReturn::where('work_order_id', $work->id)->sole();
        $this->assertSame('Menunggu diambil Gudang', $return->label);
        $this->assertNotNull($return->bukti_kirim_path);
        $this->get(route('returns.show', $return))->assertOk()->assertSee('Batalkan pengajuan')->assertSee('Bukti dari Produksi')->assertDontSee('dialog-srb-receive');

        // Petugas Gudang mengambil semuanya sekali dengan bukti dua tanda tangan; stok bahan baku bertambah.
        $stock = (float) $this->material->fresh()->stock;
        $rows = [['line_id' => $return->lines()->sole()->id, 'quantity' => 1]];
        $this->actingAs($this->users['clerk'])->get(route('returns.show', $return))->assertOk()->assertSee('dialog-srb-receive')->assertDontSee('Batalkan pengajuan');
        $this->get(route('returns.sample-proof', ['materialReturn' => $return, 'lines' => $rows]))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->post(route('returns.receive', $return), ['operation_token' => $this->token(), 'lines' => $rows])->assertSessionHasErrors('bukti_terima');
        $this->post(route('returns.receive', $return), ['operation_token' => $this->token(), 'lines' => $rows, 'use_sample_proof' => '1'])->assertSessionHasNoErrors();
        $this->assertSame($stock + 1, (float) $this->material->fresh()->stock);
        $this->assertSame('Diterima Gudang', $return->fresh('lines')->label);

        // Kartu stok mencatat keluar dan kembalinya bahan beserta dokumennya.
        $this->get(route('inventory.show', $this->material))->assertOk()->assertSee('Bahan kembali')
            ->assertSee(route('references.show', $return->number), false)->assertSee($work->number);
        $this->get(route('references.show', $return->number))->assertRedirect(route('returns.show', $return));
    }

    public function test_custom_uses_reviewed_bom_and_counts_commitments_once_without_moving_stock(): void
    {
        $this->actingAs($this->users['sales'])->post(route('orders.store'), [
            'operation_token' => $this->token(), 'type' => 'custom', 'customer_id' => $this->customer->id,
            'title' => 'Custom acuan katalog', 'quantity' => 50, 'unit_price' => 4000, 'delivery_method' => 'pickup',
            'due_date' => today()->addDays(7)->toDateString(), 'produk_acuan_id' => $this->product->id,
            'specification' => ['material' => 'Kraft', 'grammage' => 150, 'dimensions' => '25x12x32',
                'print' => 'Logo', 'handle' => 'Pilin', 'finishing' => 'Tanpa laminasi'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $order = Order::where('title','Custom acuan katalog')->sole();
        $this->agree($order);
        $this->pay($order, 100000);
        $this->sales()->confirm($order, $this->token());
        $need = $order->lines()->sole()->productionRequest;
        $cord = Item::create(['code' => 'TALI-UJI', 'name' => 'Tali uji', 'kind' => 'material', 'unit' => 'buah', 'stock' => 100]);
        $this->actingAs($this->users['production'])->post(route('bom.save', $this->product), [
            'cocokkan_spesifikasi' => 1, 'spesifikasi' => $order->specification,
            'materials' => [['material_id' => $cord->id, 'per_unit' => '2', 'cadangan_persen' => '5', 'catatan' => 'Dua potong tali per tas.']],
        ])->assertSessionHasNoErrors();
        $restock = ProductionRequest::findOrFail((new Warehouse($this->users['warehouse']))->restock($this->product, 200, 'Komitmen lain', $this->token()));
        $inputs = ['quantity' => 10, 'operator_id' => $this->users['operator']->id, 'start_date' => today()->toDateString(),
            'due_date' => today()->addDays(7)->toDateString(), 'priority' => 'normal', 'quality_standard' => 'Periksa kerapian tali.',
            'materials' => [['item_id' => $cord->id, 'quantity' => 20]], 'stages' => \App\Models\Stage::PRODUCTION_STAGES];
        $this->production()->issue($restock, $inputs, $this->token());
        $plan = $this->get(route('production.create', $need));
        $plan->assertOk()->assertSee('value="105"', false);
        $this->assertSame($this->product->id, (int) $order->current_agreement->snapshot['produk_acuan_id']);
        $this->assertSame(20.0, MaterialPurchasePlan::forItems(collect([$cord]))[$cord->id]['demand']);
        $moves = StockMovement::count();
        $inputs['quantity'] = 50;
        $inputs['bom_item_id'] = $this->product->id;
        $inputs['bom_revision'] = MaterialRecommendation::fingerprint($this->product->fresh(['bom.material']));
        $inputs['materials'] = [['item_id' => $cord->id, 'quantity' => 108.5, 'cadangan_persen' => 8]];
        $url = route('production.store', $need);
        $this->post($url, $inputs + ['operation_token' => $this->token()])->assertSessionHasErrors('operation');
        $this->assertSame(0, $need->workOrders()->count());
        $inputs['materials'][0]['quantity'] = 108;
        $token = $this->token();
        $this->post($url, $inputs + ['operation_token' => $token])->assertSessionHasNoErrors();
        $this->post($url, $inputs + ['operation_token' => $token])->assertSessionHasNoErrors();
        $material = $need->workOrders()->sole()->materials()->sole();
        $this->assertEquals(105, $material->standard_quantity);
        $this->assertEquals(108, $material->initial);
        $this->assertEquals(108, $material->dasar_perhitungan['rekomendasi']);
        $this->assertEquals(8, $material->dasar_perhitungan['cadangan_dipilih']);
        $this->assertSame(128.0, MaterialPurchasePlan::forItems(collect([$cord]))[$cord->id]['demand']);
        $this->assertSame($moves, StockMovement::count());
        $this->assertEquals(100, $cord->fresh()->stock);
        $this->assertSame('materials', $material->workOrder->status);
        $this->actingAs($this->users['clerk'])->get(route('warehouse.tasks', ['group' => 'out']))->assertOk()->assertSee($material->workOrder->number);

        $another = $this->confirmedCustom(50);
        $otherNeed = $another->lines()->sole()->productionRequest;
        $this->actingAs($this->users['production'])->get(route('production.create', $otherNeed))->assertOk()->assertSee('value="105"', false);
        $this->product->bom()->update(['cadangan_persen' => 12]);
        $this->post(route('production.store', $otherNeed), $inputs + ['operation_token' => $this->token()])->assertSessionHasErrors('operation');
        $this->assertEquals(105, $material->fresh()->standard_quantity);
        $this->assertSame(0, $otherNeed->workOrders()->count());
    }

    public function test_bom_uses_recorded_yield_and_reserve_for_discrete_and_weight_units(): void
    {
        $glue = Item::create(['code' => 'LEM-UJI', 'name' => 'Lem uji', 'kind' => 'material', 'unit' => 'kg']);
        $paper = new Bom(['per_unit' => '0.25000', 'cadangan_persen' => 5]);
        $paper->setRelation('material', $this->material);
        $weight = new Bom(['per_unit' => '0.00351', 'cadangan_persen' => '5.25']);
        $weight->setRelation('material', $glue);
        $this->assertSame(14.0, $paper->quantityFor(50));
        $this->assertSame(13.0, $paper->quantityFor(50, 0));
        $this->assertSame(0.185, $weight->quantityFor(50));
        $this->assertSame(0.004, $weight->quantityFor(1, 0));
    }

    public function test_custom_avoids_automatically_using_bom_with_changed_or_ambiguous_specifications(): void
    {
        $order = $this->confirmedCustom(50);
        $need = $order->lines()->sole()->productionRequest;
        $this->product->update(['spesifikasi_bom' => array_replace($order->specification, ['dimensions' => '30x12x32'])]);
        $this->product->bom()->create(['material_id' => $this->material->id,'per_unit' => 1.1]);
        $this->actingAs($this->users['production'])->get(route('production.create', $need))->assertOk()
            ->assertSee('Standar bahan belum tersedia. Lengkapi kebutuhan bahan sesuai spesifikasi.')->assertDontSee('value="55"', false);
        $this->get(route('production.create', [$need, 'bom_item_id' => $this->product->id]))
            ->assertOk()->assertSee('Acuan '.$this->product->name)->assertSee('value="55"', false);
        $this->product->update(['spesifikasi_bom' => $order->specification]);
        $duplicate = Item::create(['code' => 'BOM-2', 'name' => 'BOM kedua', 'kind' => 'product', 'spesifikasi_bom' => $order->specification]);
        $duplicate->bom()->create(['material_id' => $this->material->id, 'per_unit' => 2]);
        $this->get(route('production.create', $need))->assertOk()->assertSee('Standar bahan belum tersedia. Lengkapi kebutuhan bahan sesuai spesifikasi.');
    }

    public function test_five_replacements_complete_the_original_200_piece_spk_after_partial_material_handover(): void
    {
        $work = $this->work($this->confirmedCustom(200), 200, ['Potong', 'QC final']);
        $requirement = $work->materials()->firstOrFail();
        $this->warehouse()->issueMaterial($requirement, 200, $this->token());
        $this->acceptTransfers();
        [$first, $final] = $work->stages;
        $this->operator()->start($first, $this->token());
        $this->operator()->submit($first, 200, null, 'Tahap potong batch awal', $this->token());
        $this->qc()->inspect($first->submissions()->firstOrFail(), ['passed' => 200, 'failed' => 0], $this->token());
        $this->operator()->start($final, $this->token());
        $this->operator()->submit($final, 200, null, 'Tahap akhir batch awal', $this->token());
        $failed = $final->submissions()->firstOrFail();
        $this->qc()->inspect($failed, ['passed' => 195, 'failed' => 5, 'defect' => 'Sobek', 'cause' => 'proses'], $this->token());
        $this->qc()->proposeScrap($failed, 5, 'Sobek tidak dapat diperbaiki.', $this->token());
        $this->production()->decideScrap($failed, true, 'Lima unit rusak permanen.', $this->token());
        // Cannot request STH pickup before replacement completes the 200-pc target
        $this->invalid(fn () => $this->production()->handoverOutput($work, 195, 'Belum lengkap 200 pcs', $this->token()));
        $this->assertSame(5, $work->fresh()->unplanned_replacement);
        $this->invalid(fn () => $this->operator()->submit($first, 5, null, 'Belum dibuka', $this->token()));
        $this->invalid(fn () => $this->production()->close($work, 'Target belum cukup', $this->token()), 'Target hasil belum tercapai');

        $data = ['item_id' => $this->material->id, 'quantity' => 5, 'stage_id' => $first->id,
            'qc_submission_id' => $failed->id, 'reason' => 'scrap', 'notes' => 'Gunakan kembali tali yang diperiksa layak.', 'operation_token' => $this->token()];
        $url = route('production.material.request', $work);
        $this->actingAs($this->users['operator'])->post($url, $data)->assertForbidden();
        $this->actingAs($this->users['production'])->post($url, $data)->assertRedirect();
        $this->post($url, $data)->assertRedirect();
        $this->assertDatabaseCount('tambahan_bahan_spk', 1);
        $this->invalid(fn () => $this->production()->requestMaterial($work, $data, $this->token()), 'permintaan tambahan yang belum terpenuhi');
        $addition = MaterialAddition::firstOrFail();
        $this->actingAs($this->users['clerk'])->get(route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan']))->assertOk()->assertSee('Produk rusak permanen')
            ->assertSee('action="'.route('warehouse.material.addition', $addition).'"', false);
        $this->post(route('warehouse.material.addition', $addition), ['quantity' => 2, 'use_sample_proof' => '1', 'operation_token' => $this->token()])->assertRedirect();
        $this->assertSame('Terpenuhi sebagian', $addition->fresh()->label);
        $this->invalid(fn () => $this->production()->authorizeReplacement($work, 5, 'Bahan belum lengkap', $this->token()));
        $this->warehouse()->issueAddition($addition, 3, $this->token());
        $this->acceptTransfers();
        $this->assertSame(95.0, $this->material->fresh()->available);
        $this->assertEquals(205, $requirement->fresh()->issued);

        $empty = Item::create(['kind' => 'material', 'name' => 'Tali kosong', 'code' => 'TALI-UJI', 'unit' => 'pcs']);
        $this->production()->requestMaterial($work, array_replace($data, ['item_id' => $empty->id, 'reason' => 'damage', 'quantity' => 2]), $this->token());
        $emptyRequest = MaterialAddition::whereKeyNot($addition->id)->firstOrFail();
        $this->invalid(fn () => $this->warehouse()->issueAddition($emptyRequest, 1, $this->token()));
        $this->assertSame(2.0, MaterialPurchasePlan::forItems(collect([$empty->fresh()]))[$empty->id]['suggested']);
        $this->production()->cancelMaterial($emptyRequest, 'Tali lama telah diperiksa dan layak.', $this->token());
        $this->assertSame(0.0, MaterialPurchasePlan::forItems(collect([$empty->fresh()]))[$empty->id]['suggested']);
        $this->production()->authorizeReplacement($work, 5, 'Kertas baru, tali lama diperiksa layak.', $this->token());
        $this->invalid(fn () => $this->production()->authorizeReplacement($work, 1, 'Tidak boleh ganda', $this->token()));
        $this->assertSame(195, $work->fresh()->final_passed);
        $this->invalid(fn () => $this->operator()->submit($final, 5, null, 'Belum lolos tahap pertama', $this->token()));
        $this->operator()->submit($first, 5, null, 'Pengganti tahap potong', $this->token());
        $this->qc()->inspect($first->submissions()->latest('id')->firstOrFail(), ['passed' => 5, 'failed' => 0], $this->token());
        $this->operator()->submit($final, 5, null, 'Pengganti siap QC final', $this->token());
        $this->qc()->inspect($final->submissions()->latest('id')->firstOrFail(), ['passed' => 5, 'failed' => 0], $this->token());
        $this->assertSame(200, $work->fresh()->final_passed);
        $this->assertEquals(200, $work->fresh()->quantity);
        $this->production()->handoverOutput($work, 200, 'Hasil lengkap 200 pcs diajukan untuk penjemputan.', $this->token());
        $this->warehouse()->receiveOutput($work, 200, 'Hasil lengkap diterima.', $this->token());
        $this->operator()->reconcile($requirement, 200, 5, $this->token());
        $this->production()->close($work, 'Target awal sudah terpenuhi.', $this->token());
        $this->assertSame('closed', $work->fresh()->status);
    }

    public function test_supplier_receipt_uses_internal_number_and_keeps_replacement_on_the_original_po(): void
    {
        $po = PurchaseOrder::findOrFail((new Warehouse($this->users['warehouse']))->purchase(['supplier_id' => $this->supplier->id,
            'expected_date' => today(), 'reason' => 'Uji QC bahan supplier', 'channel' => 'Email',
            'lines' => [['item_id' => $this->material->id, 'quantity' => 1198, 'unit_price' => 1100]]], $this->token()));
        $this->releasePurchase($po);
        $line = $po->lines()->firstOrFail();
        $url = route('purchases.receive', $line);
        $first = ['accepted' => 1000, 'rejected' => 198, 'operation_token' => $this->token()];
        $this->actingAs($this->users['sales'])->post($url, $first)->assertForbidden();
        $this->actingAs($this->users['clerk'])->post($url, $first)->assertSessionHasErrors('rejection_reason');
        $first['rejection_reason'] = 'Kertas basah saat tiba.';
        $first['proof'] = UploadedFile::fake()->createWithContent('nota.pdf', "%PDF-1.4\n%%EOF");
        $this->post($url, $first)->assertRedirect();
        $this->post($url, $first)->assertRedirect();
        $receipt = PurchaseReceipt::firstOrFail();
        $this->assertDatabaseCount('penerimaan_pembelian', 1);
        $this->assertMatchesRegularExpression('/^PB-\d{8}$/', $receipt->number);
        $this->assertNull($receipt->reference);
        $this->assertNull($receipt->notes);
        $this->get(route('purchases.receipt.proof', $receipt))->assertDownload($receipt->number.'.pdf');
        $this->assertSame(1300.0, $this->material->fresh()->available);
        $this->assertSame('partial', $po->fresh()->status);
        foreach ([100, 98] as $quantity) {
            $this->post($url, ['accepted' => $quantity, 'rejected' => 0, 'use_sample_proof' => 1, 'operation_token' => $this->token()])->assertRedirect();
        }
        $this->actingAs($this->users['clerk'])->post($url, ['accepted' => 1, 'rejected' => 0, 'operation_token' => $this->token()])->assertSessionHasErrors('proof');
        $this->assertSame('completed', $po->fresh()->status);
        $this->get(route('warehouse.tasks', ['group' => 'in', 'tab' => 'pembelian', 'sub' => 'riwayat']))->assertOk()
            ->assertSee($po->number)->assertSee('198 ditolak')->assertSee($this->users['clerk']->name)->assertSee(route('purchases.receipt.proof', [$receipt, 'preview' => 1]));
        $this->get(route('purchases.show', $po))->assertOk()->assertSee('Riwayat penerimaan')->assertDontSee('Kanal pengiriman')->assertDontSee('Total nilai PO');
        $this->assertEquals(1198, $line->fresh()->accepted);
        $this->assertSame(1498.0, $this->material->fresh()->available);
        $this->assertDatabaseCount('pesanan_pembelian', 1);
        $this->assertDatabaseCount('penerimaan_pembelian', 3);
        $this->actingAs($this->users['sales'])->get(route('purchases.receipt.proof', $receipt))->assertForbidden();
    }

    public function test_paid_off_running_order_can_no_longer_be_revised(): void
    {
        $order = $this->confirmedCustom(10);
        $this->actingAs($this->users['sales'])->get(route('orders.show', $order))->assertOk()->assertSee('Revisi pesanan');

        $this->pay($order, 20000);
        $this->assertSame(0, $order->fresh()->outstanding);
        $this->get(route('orders.show', $order))->assertOk()
            ->assertDontSee('Revisi pesanan')
            ->assertDontSee('dialog-revise-custom')
            ->assertDontSee('dialog-revise-order');

        $shipping = ['delivery_method' => 'pickup', 'due_date' => today()->addDays(8)->toDateString(),
            'disetujui_pelanggan' => 1, 'reason' => 'Pelanggan meminta perubahan.'];
        $design = ['quantity' => 12, 'unit_price' => 4000, 'due_date' => today()->addDays(8)->toDateString(),
            'specification' => $order->specification, 'reason' => 'Pelanggan meminta perubahan.'];
        foreach (['revise-order' => $shipping, 'revise-shipping' => $shipping, 'revise' => $design] as $action => $data) {
            $this->post(route('orders.action', [$order, $action]), $data + ['operation_token' => $this->token()])
                ->assertSessionHasErrors(['operation' => 'Pesanan yang sudah lunas tidak dapat direvisi.']);
        }
        $this->assertSame('confirmed', $order->fresh()->status);
        $this->assertSame(0, $order->revisions()->count());
    }

    public function test_confirmed_custom_is_revised_directly_until_work_order_is_issued(): void
    {
        $o = $this->confirmedCustom(10);
        $need = $o->lines()->sole()->productionRequest;
        $data = ['quantity' => 12, 'unit_price' => 4000, 'due_date' => today()->addDays(8)->toDateString(),
            'specification' => $o->specification, 'reason' => 'Jumlah ditambah sebelum pekerjaan dimulai'];
        $this->actingAs($this->users['sales'])->post(route('orders.action', [$o, 'revise']), $data + ['operation_token' => $this->token()])->assertSessionHasNoErrors();

        // Langsung menjadi versi baru yang menunggu kesepakatan, tanpa peninjauan Produksi.
        $o = $o->fresh();
        $this->assertSame('draft', $o->status);
        $this->assertSame(2, $o->version);
        $this->assertEquals(48000, $o->total);
        $this->assertEquals(20000, $o->paid);
        $this->assertSame(1, $o->agreements()->count());
        $this->assertNull($o->current_agreement);
        $this->invalid(fn () => $this->work($o, 12, ['QC final']));

        // Setelah disepakati ulang, kebutuhan produksi yang sama memakai jumlah terbaru.
        $this->agree($o);
        $this->pay($o, 4000);
        $this->sales()->confirm($o->fresh(), $this->token());
        $this->assertSame(1, ProductionRequest::where('order_line_id', $need->order_line_id)->count());
        $this->assertSame(12, (int) $need->fresh()->quantity);

        // SPK terbit: revisi ditutup dan pekerjaan berjalan tanpa penahanan.
        $work = $this->work($o->fresh(), 12, ['QC final']);
        $this->assertFalse($o->fresh()->can_revise);
        $this->get(route('orders.show', $o))->assertOk()->assertDontSee('dialog-revise-custom');
        $this->post(route('orders.action', [$o, 'revise']), $data + ['operation_token' => $this->token()])
            ->assertSessionHasErrors(['operation' => 'SPK sudah terbit sehingga pesanan tidak dapat direvisi.']);
        $this->assertSame('confirmed', $o->fresh()->status);

        // Pesanan selesai bukan alasan SPK ditahan.
        $o->fresh()->update(['status' => 'completed']);
        $this->assertFalse($work->fresh()->isHeld());
        foreach (['operator', 'production'] as $role) {
            $this->actingAs($this->users[$role])->get(route('production.show', $work))->assertOk()
                ->assertDontSee('Ditahan')->assertDontSee('Pesanan tidak aktif');
        }
        $this->actingAs($this->users['production'])->get(route('production.need', $need))->assertOk()
            ->assertDontSee('Menunggu kesiapan pesanan');
    }

    public function test_operator_history_lists_only_own_finished_work(): void
    {
        $work = $this->work($this->confirmedCustom(10), 10, ['QC final']);
        $this->actingAs($this->users['operator'])->get(route('production.index'))->assertOk()->assertSee($work->number);
        $this->get(route('production.history'))->assertOk()->assertSee('Belum ada pekerjaan selesai')->assertDontSee($work->number);

        // Hasil sudah diterima, tetapi pemakaian bahan belum dicatat: tampil di riwayat dan tetap menjadi tugas.
        $work->update(['received' => 10]);
        $material = $work->materials()->firstOrFail();
        $material->update(['issued' => 10]);
        $this->get(route('production.history'))->assertOk()->assertSee($work->number)->assertSee('1 bahan belum dicatat');
        $this->get(route('production.index'))->assertOk()->assertSee($work->number)->assertSee('1 bahan belum dicatat');

        // Setelah bahan dicatat, pekerjaan hanya ada di riwayat.
        $material->update(['consumed' => 10]);
        $this->get(route('production.history'))->assertOk()->assertSee($work->number)->assertSee('Sudah dicatat');
        $this->get(route('production.index'))->assertOk()->assertDontSee($work->number);
        $this->get(route('production.show', ['work' => $work, 'dari' => 'riwayat']))->assertOk()->assertSee('Kembali ke riwayat');

        // Kepala Produksi melihat riwayat semua Operator; SPK yang ditutup hanya tampil di sana.
        $this->actingAs($this->users['production'])->get(route('production.history'))->assertOk()
            ->assertSee($work->number)->assertSee('Operator: '.$this->users['operator']->name)->assertSee('SPK siap ditutup');
        $this->get(route('production.index'))->assertOk()->assertSee($work->number);
        $work->update(['status' => 'closed']);
        $this->get(route('production.history'))->assertOk()->assertSee($work->number)->assertDontSee('SPK siap ditutup');
        $this->get(route('production.index'))->assertOk()->assertDontSee($work->number);
        $this->get(route('production.show', ['work' => $work, 'dari' => 'riwayat']))->assertOk()->assertSee('Kembali ke riwayat');
        $this->actingAs($this->users['operator']);

        // Milik Operator lain tidak terlihat, dan peran lain tidak memiliki menu ini.
        $work->update(['operator_id' => User::factory()->create(['role' => 'operator'])->id]);
        $this->get(route('production.history'))->assertOk()->assertDontSee($work->number);
        $this->actingAs($this->users['qc'])->get(route('production.history'))->assertForbidden();
    }

    public function test_database_guards_reject_negative_stock_even_outside_services(): void
    {
        $this->expectException(QueryException::class);
        DB::table('barang')->where('id', $this->product->id)->update(['stock' => -1]);
    }

    public function test_all_role_dashboards_and_operational_pages_render_from_demo_data(): void
    {
        // Existing fixture already has users with different emails. Demo accounts are isolated and valid.
        $this->seed(DemoSeeder::class);
        $this->seed(\Database\Seeders\ExceptionDemoSeeder::class);
        $exceptionWork = WorkOrder::latest('id')->firstOrFail();
        $this->assertSame(\App\Models\Stage::QC_CHECKPOINTS, $exceptionWork->stages->pluck('name')->all());
        $this->assertSame(18, $exceptionWork->final_passed);
        $this->assertSame(2, $exceptionWork->scrapped);
        foreach (Access::ROLES as $role => $label) {
            $user = User::where('email', $role.'@paperbag.test')->first();
            $this->actingAs($user)->followingRedirects()->get('/')->assertOk();
        }
        $this->actingAs(User::where('email', 'sales@paperbag.test')->first());
        foreach (['/penjualan/pesanan', '/penjualan/pesanan/buat', '/penjualan/katalog', '/master/customers', '/master/customers/buat'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/laporan')->assertForbidden();
        $catalog = Item::where('catalog_source_id', 'like', 'taskainmurah:%')->where('active', true);
        $this->assertEquals(109, (clone $catalog)->whereRaw('stock > reserved')->where('price', '>', 0)->count());
        $this->assertEquals(51, (clone $catalog)->whereNotNull('photo_path')->count());
        $this->assertDatabaseMissing('barang', ['code' => 'PB-KRF-M']);
        $batik = $catalog->where('code', 'WEB-183')->firstOrFail();
        $changes = $batik->movements()->count();
        $this->seed(\Database\Seeders\CatalogDemoSeeder::class);
        $this->assertEquals($changes, $batik->movements()->count());
        $this->get(route('catalog', ['q' => 'Tb 1 Batik', 'category' => 'paper']))
            ->assertOk()->assertSee('Tas Kertas Kraft Motif Batik TB 1');
        $this->get(route('catalog.photo', $batik))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        foreach (Order::all() as $order) {
            $this->get(route('orders.show', $order))->assertOk();
        }
        $this->actingAs(User::where('email', 'production@paperbag.test')->first());
        $this->get('/produksi')->assertOk();
        foreach (WorkOrder::all() as $work) {
            $this->get(route('production.show', $work))->assertOk();
        }
        $this->actingAs(User::where('email', 'warehouse@paperbag.test')->first());
        foreach (['/gudang/persediaan', '/gudang/pekerjaan', '/gudang/pengadaan', '/gudang/pengadaan/buat', '/master/items', '/master/suppliers'] as $url) {
            $this->get($url)->assertOk();
        }
        foreach (PurchaseOrder::all() as $po) {
            $this->get(route('purchases.show', $po))->assertOk();
        }
        $this->actingAs(User::where('email', 'admin@paperbag.test')->first());
        $this->get('/pengaturan')->assertOk();
        $this->get('/master/users')->assertOk();
    }

    public function test_waiting_stock_is_included_once_and_reduction_preserves_real_payment(): void
    {
        $o = $this->ready(250);
        $this->pay($o, 625000);
        $this->sales()->waitStock($o, 'Pelanggan memilih menunggu stok', $this->token());
        $plan = StockPlan::for($this->product);
        $this->assertEquals(250, $plan['waiting']);
        $this->assertEquals(250, $plan['suggested']);
        (new Warehouse($this->users['warehouse']))->restock($this->product, 250, 'Cukup untuk stok dan pesanan menunggu', $this->token());
        $plan = StockPlan::for($this->product);
        $this->assertEquals(0, $plan['suggested']);
        $this->sales()->adjustReady($o, [['line_id' => $o->lines->first()->id, 'quantity' => 100]], 'Pelanggan mengurangi pesanan', $this->token());
        $this->assertEquals(250000, $o->fresh()->total);
        $this->assertEquals(625000, $o->fresh()->paid);
        $this->assertEquals('Siap disahkan', $o->fresh()->label);
    }

    public function test_idempotency_token_cannot_be_reused_for_a_different_command(): void
    {
        $o = $this->ready();
        $token = $this->token();
        $this->sales()->payment($o, ['amount' => 250000, 'method' => 'cash', 'reference' => 'CASH', 'notes' => 'Diterima petugas'], $token);
        $this->invalid(fn () => $this->sales()->cancel($o, 'Token untuk tindakan berbeda', $token));
        $this->assertEquals('draft', $o->fresh()->status);
    }

    public function test_http_validates_integer_product_quantities_and_privately_stores_evidence(): void
    {
        $this->actingAs($this->users['sales'])->post(route('orders.store'), ['operation_token' => $this->token(), 'type' => 'ready', 'customer_id' => $this->customer->id,
            'title' => 'Jumlah tidak sah', 'address' => 'A', 'delivery_method' => 'pickup', 'due_date' => today()->addDay()->toDateString(),
            'lines' => [['item_id' => $this->product->id, 'quantity' => 1.5]]])->assertSessionHasErrors('lines.0.quantity');
        $o = $this->custom();
        $this->actingAs($this->users['sales'])->post(route('orders.action', [$o, 'agreement']), [
            'operation_token' => $this->token(), 'channel' => 'WhatsApp', 'contact' => 'Pelanggan', 'agreed_at' => now()->toDateTimeString(),
            'proof' => UploadedFile::fake()->create('malware.php', 2, 'application/x-php'),
            'design' => UploadedFile::fake()->image('design.png')])->assertSessionHasErrors('proof');
        $this->assertDatabaseCount('kesepakatan_custom', 0);
    }

    public function test_fractional_material_quantities_keep_three_decimal_ledger_balance(): void
    {
        $o = $this->confirmedCustom(1);
        $need = $o->lines->first()->productionRequest;
        $w = WorkOrder::find($this->production()->issue($need, ['quantity' => 1, 'operator_id' => $this->users['operator']->id,
            'start_date' => today(), 'due_date' => today()->addDays(7), 'priority' => 'normal', 'quality_standard' => 'Standar mutu bahan pecahan.',
            'materials' => [['item_id' => $this->material->id, 'quantity' => 0.999]], 'stages' => ['QC final']], $this->token()));
        foreach (range(1, 3) as $i) {
            $this->warehouse()->issueMaterial($w->materials->first(), 0.333, $this->token());
            $this->acceptTransfers();
        }
        $this->assertEquals(299.001, $this->material->fresh()->stock);
        $this->assertEquals(0.999, $w->materials->first()->fresh()->issued);
        $this->assertEquals($this->material->fresh()->stock, round(StockMovement::where('item_id', $this->material->id)->sum('quantity'), 3));
    }
}

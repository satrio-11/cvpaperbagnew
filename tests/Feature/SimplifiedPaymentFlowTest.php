<?php

namespace Tests\Feature;

use App\Models\Agreement;
use App\Models\Customer;
use App\Models\InterdivisionNotification;
use App\Models\Item;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ProductionRequest;
use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use App\Models\User;
use App\Support\Access;
use App\Support\SamplePaymentProof;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SimplifiedPaymentFlowTest extends TestCase
{
    use RefreshDatabase;

    private array $users = [];

    private Customer $customer;

    private Item $product;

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

        $this->product = Item::create([
            'code' => 'PRD-PAY-01',
            'name' => 'Paperbag Kraft',
            'kind' => 'product',
            'unit' => 'pcs',
            'price' => 2500,
            'stock' => 200,
            'active' => true,
            'stock_verified_at' => now(),
            'price_verified_at' => now(),
        ]);

        ScheduleResource::create(['name' => 'Lini Utama', 'notes' => 'Kapasitas pengujian']);
    }

    private function createReadyOrder(int $qty = 100): Order
    {
        $order = Order::create([
            'number' => 'SO-PAY-'.Str::upper(Str::random(5)),
            'type' => 'ready',
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->name,
            'title' => 'Ready Stock Uji',
            'delivery_method' => 'pickup',
            'address' => '',
            'ongkos_kirim' => 0,
            'ketentuan_pengiriman' => ['pembayaran' => 'ambil_sendiri'],
            'due_date' => today()->addDays(2),
            'total' => $qty * 2500,
            'deposit_percent' => 100,
            'created_by' => $this->users['sales']->id,
            'requires_schedule' => false,
        ]);
        $order->lines()->create([
            'item_id' => $this->product->id,
            'name' => $this->product->name,
            'quantity' => $qty,
            'unit_price' => 2500,
        ]);

        return $order;
    }

    private function createCustomOrder(bool $agreed = true): Order
    {
        $customItem = Item::create([
            'code' => 'CUS-'.Str::upper(Str::random(5)),
            'name' => 'Paperbag Custom',
            'kind' => 'custom',
            'unit' => 'pcs',
            'material' => 'Kraft',
            'dimensions' => '25 × 12 × 32 cm',
            'price' => 4000,
        ]);
        $order = Order::create([
            'number' => 'SO-CUS-'.Str::upper(Str::random(5)),
            'type' => 'custom',
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->name,
            'title' => 'Custom Uji',
            'delivery_method' => 'pickup',
            'address' => '',
            'ongkos_kirim' => 0,
            'ketentuan_pengiriman' => ['pembayaran' => 'ambil_sendiri'],
            'due_date' => today()->addDays(7),
            'total' => 2000000,
            'deposit_percent' => 50,
            'specification' => [
                'material' => 'Kraft',
                'grammage' => 150,
                'dimensions' => '25 × 12 × 32 cm',
                'print' => 'Cetak logo — 1 warna',
                'handle' => 'Tali kertas pilin',
                'finishing' => 'Lipat standar',
            ],
            'created_by' => $this->users['sales']->id,
            'requires_schedule' => false,
        ]);
        $order->lines()->create([
            'item_id' => $customItem->id,
            'name' => $customItem->name,
            'quantity' => 500,
            'unit_price' => 4000,
        ]);

        if ($agreed) {
            Storage::put('agreements/final.png', 'fixture');
            Agreement::create([
                'order_id' => $order->id,
                'version' => 1,
                'snapshot' => ['specification' => $order->specification, 'total' => 2000000],
                'channel' => 'WhatsApp',
                'contact' => '081234567890',
                'agreed_at' => now(),
                'proof_path' => 'agreements/final.png',
                'design_path' => 'agreements/final.png',
                'created_by' => $this->users['sales']->id,
            ]);
        }

        return $order;
    }

    public function test_ready_stock_transfer_and_cash_payments_auto_confirm_and_notify_warehouse(): void
    {
        $transferOrder = $this->createReadyOrder(100);
        $this->actingAs($this->users['sales'])
            ->post(route('orders.action', [$transferOrder, 'payment']), [
                'operation_token' => (string) Str::uuid(),
                'kind' => 'receipt',
                'method' => 'transfer',
                'amount' => 250000,
                'proof' => UploadedFile::fake()->image('transfer.png', 200, 120),
            ])->assertSessionHasNoErrors();

        $transferOrder = $transferOrder->fresh();
        $this->assertSame('confirmed', $transferOrder->status);
        $this->assertSame(250000, $transferOrder->paid);
        $this->assertSame(0, $transferOrder->outstanding);
        $p1 = $transferOrder->payments()->sole();
        $this->assertStringStartsWith('TRF-', $p1->reference);
        Storage::assertExists($p1->proof_path);
        $this->assertTrue(InterdivisionNotification::where('event_key', 'ready_confirmed')
            ->where('subject_id', $transferOrder->id)->exists());

        // Ready stock with cash & sample proof
        $cashOrder = $this->createReadyOrder(50);
        $this->post(route('orders.action', [$cashOrder, 'payment']), [
            'operation_token' => (string) Str::uuid(),
            'kind' => 'receipt',
            'method' => 'cash',
            'amount' => 125000,
            'use_sample_proof' => 1,
        ])->assertSessionHasNoErrors();

        $cashOrder = $cashOrder->fresh();
        $this->assertSame('confirmed', $cashOrder->status);
        $p2 = $cashOrder->payments()->sole();
        $this->assertStringStartsWith('KAS-', $p2->reference);
        Storage::assertExists($p2->proof_path);
    }

    public function test_custom_dp_full_and_final_payments_behave_properly(): void
    {
        // 1. Custom without agreement records DP without prematurely confirming
        $unagreed = $this->createCustomOrder(false);
        $this->actingAs($this->users['sales'])
            ->post(route('orders.action', [$unagreed, 'payment']), [
                'operation_token' => (string) Str::uuid(),
                'kind' => 'receipt',
                'method' => 'transfer',
                'amount' => 1000000,
                'use_sample_proof' => 1,
            ])->assertSessionHasNoErrors();
        $this->assertSame('draft', $unagreed->fresh()->status);
        $this->assertSame(1000000, $unagreed->fresh()->paid);
        $this->assertSame(1000000, $unagreed->fresh()->outstanding);

        // 2. Custom with agreement auto-confirms on DP and creates ProductionRequest
        $agreed = $this->createCustomOrder(true);
        $this->post(route('orders.action', [$agreed, 'payment']), [
            'operation_token' => (string) Str::uuid(),
            'kind' => 'receipt',
            'method' => 'transfer',
            'amount' => 1000000,
            'proof' => UploadedFile::fake()->image('dp.png', 180, 120),
        ])->assertSessionHasNoErrors();
        $this->assertSame('confirmed', $agreed->fresh()->status);
        $this->assertSame(1, ProductionRequest::where('order_line_id', $agreed->lines()->sole()->id)->count());

        // Second payment (settlement)
        $this->post(route('orders.action', [$agreed, 'payment']), [
            'operation_token' => (string) Str::uuid(),
            'kind' => 'receipt',
            'method' => 'cash',
            'amount' => 1000000,
            'use_sample_proof' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame(0, $agreed->fresh()->outstanding);

        // 3. Custom full payment upfront
        $full = $this->createCustomOrder(true);
        $this->post(route('orders.action', [$full, 'payment']), [
            'operation_token' => (string) Str::uuid(),
            'kind' => 'receipt',
            'method' => 'transfer',
            'amount' => 2000000,
            'use_sample_proof' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('confirmed', $full->fresh()->status);
        $this->assertSame(0, $full->fresh()->outstanding);
    }

    public function test_payment_validation_guards_idempotency_and_role_isolation(): void
    {
        $order = $this->createReadyOrder(100);
        $url = route('orders.action', [$order, 'payment']);

        // Missing proof rejected
        $this->actingAs($this->users['sales'])->post($url, [
            'operation_token' => (string) Str::uuid(),
            'kind' => 'receipt',
            'method' => 'transfer',
            'amount' => 250000,
        ])->assertSessionHasErrors('proof');

        // Overpayment rejected
        $this->post($url, [
            'operation_token' => (string) Str::uuid(),
            'kind' => 'receipt',
            'method' => 'transfer',
            'amount' => 250001,
            'proof' => UploadedFile::fake()->image('over.png', 100, 100),
        ])->assertSessionHasErrors('operation');

        // Sample proof blocked when demo/expo disabled
        config(['app.demo_mode' => false, 'app.expo_quick_login' => false]);
        $this->assertFalse(SamplePaymentProof::enabled());
        $this->get(route('orders.sample-payment-proof', $order))->assertForbidden();
        $this->post($url, [
            'operation_token' => (string) Str::uuid(),
            'kind' => 'receipt',
            'method' => 'transfer',
            'amount' => 250000,
            'use_sample_proof' => 1,
        ])->assertSessionHasErrors('proof');

        config(['app.demo_mode' => true, 'app.expo_quick_login' => true]);

        // Unauthorized roles blocked on backend
        foreach (['assistant', 'leader', 'warehouse', 'clerk', 'production', 'operator', 'qc', 'admin'] as $role) {
            $this->actingAs($this->users[$role])->post($url, [
                'operation_token' => (string) Str::uuid(),
                'kind' => 'receipt',
                'method' => 'transfer',
                'amount' => 250000,
                'use_sample_proof' => 1,
            ])->assertForbidden();
        }

        // Duplicate submit with same operation_token is idempotent
        $token = (string) Str::uuid();
        $confirmToken = (string) Str::uuid();
        $payload = [
            'operation_token' => $token,
            'confirmation_token' => $confirmToken,
            'kind' => 'receipt',
            'method' => 'transfer',
            'amount' => 250000,
            'use_sample_proof' => 1,
        ];
        $this->actingAs($this->users['sales'])->post($url, $payload)->assertSessionHasNoErrors();
        $this->actingAs($this->users['sales'])->post($url, $payload)->assertSessionHasNoErrors();
        $this->assertSame(1, $order->payments()->count());
        $this->assertSame(100, $this->product->fresh()->reserved);

        // Assistant can view payment history and preview proof, but cannot mutate
        $payment = $order->payments()->sole();
        $this->actingAs($this->users['assistant'])->get(route('payments.index'))->assertOk()->assertSee($payment->reference);
        $this->actingAs($this->users['assistant'])->get(route('attachments.show', ['payment', $payment->id, 'preview' => 1]))->assertOk();
        $this->actingAs($this->users['sales'])->get(route('attachments.show', ['payment', $payment->id, 'preview' => 1]))->assertOk();
        $this->actingAs($this->users['clerk'])->get(route('attachments.show', ['payment', $payment->id, 'preview' => 1]))->assertForbidden();
    }

    public function test_sample_proof_endpoint_returns_valid_png(): void
    {
        $order = $this->createReadyOrder(100);
        $res = $this->actingAs($this->users['sales'])
            ->get(route('orders.sample-payment-proof', ['order' => $order, 'amount' => 250000, 'method' => 'transfer']))
            ->assertOk();
        $this->assertSame('image/png', $res->headers->get('Content-Type'));
        $this->assertStringStartsWith("\x89PNG", $res->getContent());
    }
}

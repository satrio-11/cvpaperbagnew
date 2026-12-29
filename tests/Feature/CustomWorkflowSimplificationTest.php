<?php

namespace Tests\Feature;

use App\Models\Agreement;
use App\Models\Customer;
use App\Models\InterdivisionNotification;
use App\Models\Item;
use App\Models\Order;
use App\Models\ProductionRequest;
use App\Models\ScheduleResource;
use App\Models\User;
use App\Services\Production;
use App\Services\Warehouse;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomWorkflowSimplificationTest extends TestCase
{
    use RefreshDatabase;

    private function seedActors(): array
    {
        Storage::fake('local');
        config(['app.demo_mode' => true, 'app.expo_quick_login' => true]);
        Settings::put('custom_price', 4000);
        Settings::put('discount_percent', 5);
        Settings::put('deposit_percent', 50);

        $sales = User::factory()->create(['role' => 'sales', 'active' => true, 'name' => 'Nadia Putri']);
        $production = User::factory()->create(['role' => 'production', 'active' => true]);
        $operator = User::factory()->create(['role' => 'operator', 'active' => true]);
        $qc = User::factory()->create(['role' => 'qc', 'active' => true]);
        $warehouse = User::factory()->create(['role' => 'warehouse', 'active' => true]);
        $clerk = User::factory()->create(['role' => 'clerk', 'active' => true]);

        $customer = Customer::create([
            'name' => 'Kedai Kopi Nusantara',
            'phone' => '081111222333',
            'address' => 'Jl. Kopi No. 1',
        ]);

        return compact('sales', 'production', 'operator', 'qc', 'warehouse', 'clerk', 'customer');
    }

    private function createCustomOrder(array $actors, string $delivery = 'pickup'): Order
    {
        $payload = [
            'operation_token' => (string) Str::uuid(),
            'type' => 'custom',
            'customer_id' => $actors['customer']->id,
            'title' => 'Paperbag Custom',
            'delivery_method' => $delivery,
            'address' => $delivery === 'delivery' ? 'Jl. Kopi No. 1' : '',
            'ongkos_kirim' => 0,
            'due_date' => now()->addDays(7)->toDateString(),
            'quantity' => 500,
            'unit_price' => 4000,
            'specification' => [
                'material' => 'Kraft cokelat',
                'grammage' => 150,
                'length_cm' => 25,
                'width_cm' => 12,
                'height_cm' => 32,
                'print_type' => 'Sablon',
                'print_color' => '1 warna',
                'handle' => 'Tali kertas pilin',
                'finishing' => 'Tanpa laminasi',
            ],
            'sample_references' => ['logo-kedai-kopi'],
            'design_notes' => 'Logo di tengah depan',
        ];

        $this->actingAs($actors['sales'])->post(route('orders.store'), $payload)->assertSessionHasNoErrors()->assertRedirect();

        return Order::latest('id')->firstOrFail();
    }

    public function test_custom_ui_buttons_are_unified_and_sales_timeline_has_seven_stages_without_jargon(): void
    {
        $actors = $this->seedActors();
        $order = $this->createCustomOrder($actors);

        $res = $this->actingAs($actors['sales'])->get(route('orders.show', $order))->assertOk();
        $res->assertSee('Catat kesepakatan')
            ->assertDontSee('Unggah desain draf')
            ->assertDontSee('Lembar persetujuan')
            ->assertDontSee('PDF persetujuan')
            ->assertSee('Revisi pesanan')
            ->assertDontSee('Revisi desain &amp; spesifikasi', false)
            ->assertDontSee('Catat pengembalian dana')
            ->assertSee('Menunggu penjadwalan')
            ->assertSee('1. Pesanan dibuat')
            ->assertSee('2. Kesepakatan pelanggan')
            ->assertSee('3. Pembayaran DP')
            ->assertSee('4. Produksi')
            ->assertSee('5. Pelunasan')
            ->assertSee('6. Penyerahan barang')
            ->assertSee('7. Pesanan selesai')
            ->assertDontSee('SPK &amp; Bahan (STB)', false)
            ->assertDontSee('Serah Hasil (STH)', false);

        // Nota pesanan + Lembar persetujuan include Unduh PDF inside doc viewer
        $this->actingAs($actors['sales'])->get(route('documents.show', ['agreement', $order->id]))
            ->assertOk()
            ->assertSee('Unduh PDF');
    }

    public function test_dp_before_agreement_waits_then_agreement_with_sample_proof_auto_confirms_once(): void
    {
        $actors = $this->seedActors();
        $order = $this->createCustomOrder($actors);

        // 1. Sample agreement proof endpoint works in demo mode, 403 outside demo
        $pngRes = $this->actingAs($actors['sales'])->get(route('orders.sample-agreement-proof', $order))->assertOk();
        $this->assertSame('image/png', $pngRes->headers->get('Content-Type'));
        $this->assertStringStartsWith("\x89PNG", $pngRes->getContent());

        config(['app.demo_mode' => false, 'app.expo_quick_login' => false]);
        $this->actingAs($actors['sales'])->get(route('orders.sample-agreement-proof', $order))->assertForbidden();
        config(['app.demo_mode' => true, 'app.expo_quick_login' => true]);

        // 2. Pay less than minimum DP (Rp500.000 < Rp1.000.000) -> stays draft, no ProductionRequest
        $this->actingAs($actors['sales'])->post(route('orders.action', [$order, 'payment']), [
            'operation_token' => (string) Str::uuid(),
            'kind' => 'receipt',
            'method' => 'transfer',
            'amount' => 500000,
            'proof' => UploadedFile::fake()->image('dp1.png'),
        ])->assertRedirect();
        $this->assertSame('draft', $order->fresh()->status);
        $this->assertSame(0, ProductionRequest::count());

        // 3. Pay remaining DP (Rp500.000 -> total Rp1.000.000) BEFORE agreement -> still draft!
        $this->actingAs($actors['sales'])->post(route('orders.action', [$order, 'payment']), [
            'operation_token' => (string) Str::uuid(),
            'kind' => 'receipt',
            'method' => 'transfer',
            'amount' => 500000,
            'proof' => UploadedFile::fake()->image('dp2.png'),
        ])->assertRedirect();
        $this->assertSame('draft', $order->fresh()->status);
        $this->assertSame(0, ProductionRequest::count());

        // 4. Now record agreement using sample proof + reuse initial design reference -> AUTO CONFIRMS & creates 1 ProductionRequest!
        $this->actingAs($actors['sales'])->post(route('orders.action', [$order, 'agreement']), [
            'operation_token' => (string) Str::uuid(),
            'channel' => 'WhatsApp',
            'contact' => 'Kedai Kopi Nusantara',
            'agreed_at' => now()->format('Y-m-d H:i'),
            'use_sample_proof' => '1',
            'use_design_reference' => '1',
        ])->assertRedirect();

        $fresh = $order->fresh();
        $this->assertSame('confirmed', $fresh->status);
        $this->assertSame(1, Agreement::where('order_id', $order->id)->count());
        $this->assertSame(1, ProductionRequest::where('type', 'custom')->count());
        $agreement = Agreement::where('order_id', $order->id)->firstOrFail();
        $this->assertNotSame($agreement->proof_path, $agreement->design_path);
        Storage::disk('local')->assertExists($agreement->proof_path);
        Storage::disk('local')->assertExists($agreement->design_path);

        // Preview returns inline (not download attachment) when ?preview=1
        $preview = $this->actingAs($actors['sales'])
            ->get(route('attachments.show', ['proof', $agreement->id, 'preview' => 1]))
            ->assertOk();
        $this->assertStringStartsWith('inline', (string) $preview->headers->get('Content-Disposition'));

        // Button now reads "Catat pelunasan" for remaining Rp1.000.000!
        $this->actingAs($actors['sales'])->get(route('orders.show', $fresh))
            ->assertOk()
            ->assertSee('Catat pelunasan');

        // Confirm production role got notified
        $this->assertTrue(
            InterdivisionNotification::where('user_id', $actors['production']->id)
                ->where('event_key', 'custom_confirmed')
                ->where('subject_id', $order->id)
                ->exists()
        );
    }

    public function test_full_payment_upfront_completes_dp_and_settlement_stages_and_output_notifies_sales(): void
    {
        $actors = $this->seedActors();
        $order = $this->createCustomOrder($actors);

        // Agreement first
        $this->actingAs($actors['sales'])->post(route('orders.action', [$order, 'agreement']), [
            'operation_token' => (string) Str::uuid(),
            'channel' => 'Email',
            'contact' => 'Owner Kopi',
            'agreed_at' => now()->format('Y-m-d H:i'),
            'use_sample_proof' => '1',
        ])->assertRedirect();
        $this->assertSame('draft', $order->fresh()->status);

        // Full payment upfront (Rp2.000.000) -> auto-confirms & marks BOTH DP and Pelunasan done
        $this->actingAs($actors['sales'])->post(route('orders.action', [$order, 'payment']), [
            'operation_token' => (string) Str::uuid(),
            'kind' => 'receipt',
            'method' => 'transfer',
            'amount' => 2000000,
            'use_sample_proof' => '1',
        ])->assertRedirect();

        $fresh = $order->fresh()->load('payments', 'agreements', 'lines.productionRequest');
        $this->assertSame('confirmed', $fresh->status);
        $this->assertSame(0, $fresh->outstanding);

        $timeline = \App\Support\OrderTimeline::forOrder($fresh, $actors['sales']);
        $this->assertSame('done', collect($timeline)->firstWhere('key', 'dp')['state']);
        $this->assertSame('done', collect($timeline)->firstWhere('key', 'settlement')['state']);
        $this->assertSame('Lunas di awal', collect($timeline)->firstWhere('key', 'dp')['detail']);

        // No "Catat pembayaran" or "Catat pelunasan" shown anymore!
        $this->actingAs($actors['sales'])->get(route('orders.show', $fresh))
            ->assertOk()
            ->assertDontSee('Catat pelunasan')
            ->assertDontSee('Catat pengembalian dana');

        // Custom item must NOT appear in Ready Stock catalog products
        $customItem = $fresh->lines->first()->item;
        $this->assertSame('custom', $customItem->kind);
        $this->actingAs($actors['sales'])->get(route('orders.create'))
            ->assertOk()
            ->assertDontSee($customItem->code);

        // Verify Warehouse receiveOutput notifies Sales!
        $req = $fresh->lines->first()->productionRequest;
        $material = Item::create(['code' => 'MAT-TST-1', 'name' => 'Kraft Uji', 'kind' => 'material', 'unit' => 'lembar', 'stock' => 1000]);
        $resource = ScheduleResource::create(['name' => 'Antrean Uji', 'notes' => 'Uji', 'active' => true]);
        $prod = new Production($actors['production']);
        $workId = $prod->issue($req, [
            'quantity' => 500,
            'operator_id' => $actors['operator']->id,
            'schedule_resource_id' => $resource->id,
            'start_date' => now()->toDateString(),
            'due_date' => now()->addDays(3)->toDateString(),
            'material_due_date' => now()->toDateString(),
            'quality_standard' => 'Sesuai contoh',
            'priority' => 'normal',
            'materials' => [['item_id' => $material->id, 'quantity' => 100]],
        ], (string) Str::uuid());

        $work = \App\Models\WorkOrder::with('stages')->findOrFail($workId);
        // Set legacy flag off for concise test setup of receiving output
        $work->update(['requires_material_receipt' => false, 'status' => 'running']);
        foreach ($work->stages as $stage) {
            if ($stage->is_final) {
                $stage->submissions()->create([
                    'submitted_by' => $actors['operator']->id,
                    'quantity' => 500,
                    'reviewed' => 500,
                    'passed' => 500,
                    'failed' => 0,
                ]);
            }
        }
        (new Warehouse($actors['clerk']))->receiveOutput($work->fresh(), 500, 'Diterima utuh', (string) Str::uuid());

        $this->assertTrue(
            InterdivisionNotification::where('user_id', $actors['sales']->id)
                ->where('event_key', 'custom_output_received')
                ->where('subject_id', $order->id)
                ->exists()
        );
    }
}

<?php

namespace Tests\Feature;

use App\Models\Agreement;
use App\Models\Item;
use App\Models\MaterialRequirement;
use App\Models\Order;
use App\Models\ProductionRequest;
use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use App\Models\Stage;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Production;
use App\Services\Sales;
use App\Support\MaterialRecommendation;
use App\Support\OrderTimeline;
use App\Support\ProductionStatus;
use Database\Seeders\CategoryBomDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductionAccessAndBomTest extends TestCase
{
    use RefreshDatabase;

    private array $users = [];

    private Item $materialPaper;

    private Item $materialHandle;

    private Item $materialGlue;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        foreach (['sales', 'production', 'operator', 'qc', 'warehouse', 'clerk', 'assistant', 'leader'] as $role) {
            $this->users[$role] = User::create([
                'name' => ucfirst($role).' Test',
                'email' => $role.'@test.local',
                'role' => $role,
                'password' => 'password',
                'active' => true,
            ]);
        }
        $this->materialPaper = Item::create(['code' => 'BB-ART-210', 'name' => 'Kertas Art Paper / Ivory 210 gsm', 'kind' => 'material', 'unit' => 'lembar', 'stock' => 200, 'minimum' => 100]);
        $this->materialHandle = Item::create(['code' => 'BB-TKR-01', 'name' => 'Tali kur katun', 'kind' => 'material', 'unit' => 'meter', 'stock' => 1000, 'minimum' => 100]);
        $this->materialGlue = Item::create(['code' => 'BB-LEM-01', 'name' => 'Lem paperbag', 'kind' => 'material', 'unit' => 'kg', 'stock' => 20, 'minimum' => 5]);
        ScheduleResource::create(['name' => 'Antrean utama', 'notes' => 'Resource produksi utama.', 'active' => true]);
    }

    private function token(): string
    {
        return (string) Str::uuid();
    }

    private function createCustomOrder(array $specOverrides = [], array $categories = ['tas-kertas-custom']): Order
    {
        $sales = new Sales($this->users['sales']);
        $customer = \App\Models\Customer::create(['name' => 'Kedai Kopi Demo', 'phone' => '08123456789', 'address' => 'Jl. Rahasia Pelanggan No. 99']);
        $spec = array_replace([
            'material' => 'Ivory',
            'grammage' => 210,
            'dimensions' => '25 × 12 × 32 cm',
            'print' => 'Sablon 1 warna',
            'handle' => 'Tali kur',
            'finishing' => 'Laminasi doff',
        ], $specOverrides);
        $product = Item::create([
            'code' => 'CAT-'.Str::upper(Str::random(4)),
            'name' => in_array('box-custom', $categories, true) ? 'Box Custom' : 'Paperbag Custom',
            'kind' => 'product',
            'unit' => 'pcs',
            'price' => 4000,
            'active' => true,
            'catalog_metadata' => ['categories' => $categories],
        ]);
        $id = $sales->create([
            'type' => 'custom',
            'customer_id' => $customer->id,
            'delivery_method' => 'delivery',
            'address' => 'Jl. Rahasia Pelanggan No. 99',
            'ongkos_kirim' => 50000,
            'title' => 'Pesanan Custom Uji',
            'due_date' => now()->addDays(7)->toDateString(),
            'specification' => $spec,
            'produk_acuan_id' => $product->id,
            'quantity' => 500,
            'unit_price' => 4000,
            'notes' => 'Catatan produksi',
        ], $this->token());
        $order = Order::findOrFail($id);
        $proof = UploadedFile::fake()->image('proof.png')->store('proofs', 'local');
        $design = UploadedFile::fake()->image('design.png')->store('designs', 'local');
        $sales->agreement($order, [
            'channel' => 'WhatsApp',
            'contact' => 'Budi Kopi',
            'agreed_at' => now()->toDateTimeString(),
            'proof_path' => $proof,
            'design_path' => $design,
        ], $this->token());
        $payProof = UploadedFile::fake()->image('dp.png')->store('payments', 'local');
        $sales->payment($order, [
            'kind' => 'receipt',
            'method' => 'transfer',
            'amount' => 1025000,
            'reference' => 'TRF-SECRET-999',
            'proof_path' => $payProof,
        ], $this->token(), true);
        $sales->confirm($order->fresh(), $this->token());

        return $order->fresh(['lines.productionRequest', 'agreements', 'payments']);
    }

    public function test_production_head_sees_production_workspace_without_financial_or_address_data(): void
    {
        $order = $this->createCustomOrder();
        $need = $order->lines->first()->productionRequest;

        // Dedicated need route
        $this->actingAs($this->users['production'])->get(route('production.need', $need))
            ->assertOk()
            ->assertSee($need->number)
            ->assertSee('Kedai Kopi Demo')
            ->assertSee('1. Kebutuhan produksi diterima')
            ->assertSee('7. Serah hasil ke Gudang')
            ->assertDontSee('Pembayaran DP')
            ->assertDontSee('Pelunasan')
            ->assertDontSee('Jl. Rahasia Pelanggan No. 99')
            ->assertDontSee('TRF-SECRET-999')
            ->assertDontSee('Rp2.050.000')
            ->assertDontSee('Rp1.025.000')
            ->assertDontSee('Nota pesanan');

        // Direct orders.show URL renders the same stripped production workspace
        $this->get(route('orders.show', $order))
            ->assertOk()
            ->assertDontSee('Riwayat pembayaran')
            ->assertDontSee('TRF-SECRET-999')
            ->assertDontSee('Jl. Rahasia Pelanggan No. 99')
            ->assertDontSee('Rp2.050.000')
            ->assertDontSee('Nota pesanan');

        // Financial documents & private attachments stay forbidden
        foreach (['invoice', 'quotation', 'agreement'] as $doc) {
            $this->get(route('documents.show', [$doc, $order->id]))->assertForbidden();
        }
        $this->get(route('attachments.show', ['payment', $order->payments->first()->id]))->assertForbidden();
        $this->get(route('attachments.show', ['proof', $order->agreements->first()->id]))->assertForbidden();
        $this->get(route('attachments.show', ['design', $order->agreements->first()->id]))->assertOk();
    }

    public function test_category_bom_seeder_is_idempotent_and_auto_fills_spk_with_conditional_filtering(): void
    {
        $this->seed(CategoryBomDemoSeeder::class);
        $countFirst = Item::where('kind', 'material')->count();
        $this->seed(CategoryBomDemoSeeder::class);
        $this->assertSame(3, Item::where('kind', 'bom_template')->count());
        $this->assertSame($countFirst, Item::where('kind', 'material')->count());
        $this->assertGreaterThanOrEqual(40, $countFirst);

        // Box order should pick BOM Kategori Box, exclude handle/tali, and omit Finishing penali
        $boxOrder = $this->createCustomOrder([
            'material' => 'Duplex',
            'grammage' => 250,
            'handle' => 'Tanpa tali',
        ], ['box-custom']);
        $boxNeed = $boxOrder->lines->first()->productionRequest;

        $resolved = MaterialRecommendation::resolve($boxNeed, MaterialRecommendation::candidates());
        $this->assertSame('category', $resolved['source']);
        $this->assertTrue($resolved['is_estimate']);
        $this->assertSame('BOM kategori Box & kemasan', $resolved['source_label']);
        $this->assertFalse($resolved['applicable_lines']->contains(fn ($l) => str_contains(strtolower($l->material->name), 'tali')));

        $boxPlan = Stage::planFor($boxNeed, MaterialRecommendation::specification($boxNeed));
        $this->assertNotContains('Finishing penali', $boxPlan['stages']);
        $this->assertSame(['Finishing pelipat', 'Sebelum packing'], $boxPlan['required_qc']);

        // Mismatched category template (e.g. Paperbag template on Box need) is ignored by resolver and rejected on issue
        $pbTpl = Item::where('code', 'TPL-BOM-PAPERBAG')->with('bom')->first();
        if ($pbTpl) {
            $fallback = MaterialRecommendation::resolve($boxNeed, MaterialRecommendation::candidates(), $pbTpl->id);
            $this->assertSame('TPL-BOM-BOX', $fallback['bom']?->code);
        }

        // SPK form opens pre-filled and renders cleanly without Ganti acuan switcher or BOM category badge
        $this->actingAs($this->users['production'])->get(route('production.create', $boxNeed))
            ->assertOk()
            ->assertDontSee('BOM kategori Box &amp; kemasan', false)
            ->assertDontSee('Ganti acuan')
            ->assertDontSee('dialog-bom-ref')
            ->assertSee('Pembentukan &amp; perakitan', false)
            ->assertDontSee('Finishing penali');

        if ($pbTpl) {
            $this->post(route('production.store', $boxNeed), [
                'operation_token' => $this->token(),
                'quantity' => $boxNeed->remaining,
                'operator_id' => $this->users['operator']->id,
                'start_date' => today()->toDateString(),
                'due_date' => today()->addDays(4)->toDateString(),
                'priority' => 'normal',
                'quality_standard' => 'Cek tolak template kategori salah.',
                'bom_item_id' => $pbTpl->id,
                'bom_revision' => MaterialRecommendation::fingerprint($pbTpl),
                'materials' => [['item_id' => $pbTpl->bom->first()->material_id, 'quantity' => 10]],
                'stages' => $boxPlan['stages'],
            ])->assertSessionHasErrors('operation');
        }

        // Issuing Box SPK without Finishing penali succeeds!
        $tpl = Item::where('code', 'TPL-BOM-BOX')->with('bom')->firstOrFail();
        $materials = $tpl->bom->map(fn ($line) => [
            'item_id' => $line->material_id,
            'quantity' => $line->quantityFor($boxNeed->remaining),
            'cadangan_persen' => (float) $line->cadangan_persen,
        ])->values()->all();

        $this->post(route('production.store', $boxNeed), [
            'operation_token' => $this->token(),
            'quantity' => $boxNeed->remaining,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today()->toDateString(),
            'due_date' => today()->addDays(4)->toDateString(),
            'priority' => 'normal',
            'quality_standard' => 'Potongan presisi, lem kuat, perakitan rapi tanpa cacat.',
            'bom_item_id' => $tpl->id,
            'bom_revision' => MaterialRecommendation::fingerprint($tpl),
            'materials' => $materials,
            'stages' => $boxPlan['stages'],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $work = WorkOrder::with('stages', 'materials')->sole();
        $this->assertNotContains('Finishing penali', $work->stages->pluck('name')->all());
        $this->assertSame('Menunggu bahan', ProductionStatus::forWorkOrder($work)['label']);

        // Editing category BOM later does NOT mutate the issued SPK's requirements
        $origQty = (float) $work->materials->first()->quantity;
        $tpl->bom()->first()->update(['per_unit' => 9.99]);
        $this->assertSame($origQty, (float) $work->fresh('materials')->materials->first()->quantity);
    }

    public function test_paperbag_without_handle_and_print_omits_print_and_handle_stages_and_ambiguous_material_flags(): void
    {
        $this->seed(CategoryBomDemoSeeder::class);
        $order = $this->createCustomOrder([
            'material' => 'Art Paper / Ivory',
            'grammage' => 210,
            'print' => 'Polos tanpa cetak',
            'handle' => 'Tanpa tali',
        ]);
        $need = $order->lines->first()->productionRequest;

        $resolved = MaterialRecommendation::resolve($need, MaterialRecommendation::candidates());
        $this->assertTrue($resolved['ambiguous_material']);
        $this->assertSame('category', $resolved['source']);
        $this->assertFalse($resolved['applicable_lines']->contains(fn ($l) => str_contains(strtolower($l->material->name), 'tali')));

        $plan = Stage::planFor($need, MaterialRecommendation::specification($need));
        $this->assertSame(['Potong & persiapan', 'Finishing pelipat', 'Sebelum packing'], $plan['stages']);
        $this->assertSame(['Finishing pelipat', 'Sebelum packing'], $plan['required_qc']);
    }

    public function test_production_status_transitions_reflect_actual_transactions(): void
    {
        $order = $this->createCustomOrder();
        $need = $order->lines->first()->productionRequest;

        $this->assertSame('Menunggu penjadwalan', ProductionStatus::forNeed($need)['label']);

        $slot = ScheduleSlot::create([
            'schedule_resource_id' => ScheduleResource::first()->id,
            'order_id' => $order->id,
            'order_version' => $order->version,
            'production_request_id' => $need->id,
            'start_date' => today(),
            'end_date' => today()->addDays(2),
            'material_due_date' => today(),
            'status' => 'confirmed',
            'created_by' => $this->users['production']->id,
            'confirmed_by' => $this->users['production']->id,
            'reason' => 'Uji jadwal',
        ]);

        $this->assertSame('Terjadwal · Menunggu SPK', ProductionStatus::forNeed($need, $slot)['label']);

        $prod = new Production($this->users['production']);
        $workId = $prod->issue($need, [
            'quantity' => 500,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today()->toDateString(),
            'due_date' => today()->addDays(2)->toDateString(),
            'priority' => 'normal',
            'quality_standard' => 'Ukuran sesuai, lem kuat, tali kokoh.',
            'materials' => [['item_id' => $this->materialPaper->id, 'quantity' => 500]],
        ], $this->token());
        $work = WorkOrder::with('stages.submissions', 'materials')->findOrFail($workId);

        $this->assertSame('Menunggu bahan', ProductionStatus::forWorkOrder($work)['label']);

        // Even if status column is 'running', no started stage & missing materials cannot show 'Dalam produksi'
        $work->update(['status' => 'running', 'requires_material_receipt' => false]);
        MaterialRequirement::where('work_order_id', $work->id)->update(['issued' => 500]);
        $work = $work->fresh(['stages.submissions', 'materials']);
        $this->assertSame('Siap produksi', ProductionStatus::forWorkOrder($work)['label']);

        // Once a stage actually has started_at, status becomes Dalam produksi
        $work->stages->first()->update(['started_at' => now()]);
        $this->assertSame('Dalam produksi', ProductionStatus::forWorkOrder($work->fresh(['stages.submissions', 'materials']))['label']);

        $timeline = OrderTimeline::forProduction($need->fresh(['workOrders.stages.submissions', 'workOrders.materials', 'orderLine.order']), $slot);
        $this->assertCount(7, $timeline);
        $this->assertSame('1. Kebutuhan produksi diterima', $timeline[0]['label']);
        $this->assertSame('7. Serah hasil ke Gudang', $timeline[6]['label']);
    }
}

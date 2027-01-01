<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\Order;
use App\Models\ProductionRequest;
use App\Models\User;
use App\Support\MaterialCatalog;
use App\Support\MaterialRecommendation;
use Database\Seeders\CategoryBomDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MaterialMasterAndBomIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private array $users = [];
    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['sales', 'warehouse', 'clerk', 'production', 'operator', 'qc', 'assistant', 'leader', 'admin'] as $role) {
            $this->users[$role] = User::factory()->create([
                'name' => 'User '.ucfirst($role),
                'role' => $role,
                'active' => true,
            ]);
        }
        $this->customer = Customer::create([
            'name' => 'Kedai Uji Bahan',
            'phone' => '081234567890',
            'address' => 'Jl. Uji No. 1',
        ]);
        $this->seed(CategoryBomDemoSeeder::class);
    }

    public function test_seeder_is_idempotent_and_preserves_legacy_ambiguous_item(): void
    {
        $legacy = Item::create([
            'code' => 'BB-ART-210',
            'name' => 'Kertas Art Paper / Ivory 210 gsm',
            'kind' => 'material',
            'unit' => 'lembar',
            'material' => 'Art Paper / Ivory',
            'stock' => 450,
            'reserved' => 0,
            'minimum' => 100,
            'target' => 300,
            'location' => 'Gudang utama',
            'active' => true,
        ]);

        $countBefore = Item::where('kind', 'material')->count();
        $this->seed(CategoryBomDemoSeeder::class);
        $countAfter = Item::where('kind', 'material')->count();

        $this->assertSame($countBefore, $countAfter);
        $this->assertSame(450.0, (float) $legacy->fresh()->stock);
        $this->assertTrue(MaterialCatalog::isLegacyAmbiguous($legacy->fresh()));

        // Legacy ambiguous item excluded from Custom dropdowns, while Ivory 250 & Duplex 250 are available
        $grammages = MaterialCatalog::customGrammages();
        $this->assertArrayHasKey('Ivory', $grammages);
        $this->assertContains(250, $grammages['Ivory']);
        $this->assertContains(350, $grammages['Ivory']); // 0-stock registered material remains selectable!
        $this->assertArrayHasKey('Duplex', $grammages);
        $this->assertContains(250, $grammages['Duplex']);
        $this->assertContains(350, $grammages['Duplex']);
        $this->assertArrayNotHasKey('Art Paper / Ivory', $grammages);

        // Template Paperbag must NOT point to legacy BB-ART-210
        $tpl = Item::where('code', 'TPL-BOM-PAPERBAG')->with('bom.material')->firstOrFail();
        $this->assertFalse($tpl->bom->contains(fn ($line) => $line->material->code === 'BB-ART-210'));
    }

    public function test_custom_create_allows_zero_stock_registered_material_and_rejects_unregistered_combo(): void
    {
        // 0-stock registered Ivory 350 gsm must be accepted for Custom order
        $zeroStock = Item::where('code', 'BB-IVR-350')->firstOrFail();
        $this->assertSame(0.0, (float) $zeroStock->stock);

        $this->actingAs($this->users['sales'])->get(route('orders.create', ['type' => 'custom']))
            ->assertOk()
            ->assertSee('data-material-type-meta', false)
            ->assertSee('Ivory')
            ->assertSee('Duplex')
            ->assertSee('Spunbond')
            ->assertDontSee('Art Paper / Ivory');

        $this->actingAs($this->users['sales'])->post(route('orders.store'), [
            'operation_token' => (string) Str::uuid(),
            'type' => 'custom',
            'customer_id' => $this->customer->id,
            'delivery_method' => 'pickup',
            'due_date' => now()->addDays(7)->toDateString(),
            'material_source' => 'master',
            'specification' => [
                'material' => 'Ivory',
                'grammage' => 350,
                'length_cm' => 25,
                'width_cm' => 12,
                'height_cm' => 32,
                'print_type' => 'Cetak logo',
                'print_color' => '2 warna',
                'handle' => 'Tali kertas pilin',
                'finishing' => 'Laminasi glossy',
            ],
            'quantity' => 100,
            'unit_price' => 5000,
        ])->assertRedirect();

        $this->assertSame(1, Order::count());

        // Unregistered combination (Ivory 299 gsm) must be rejected cleanly
        $this->actingAs($this->users['sales'])->post(route('orders.store'), [
            'operation_token' => (string) Str::uuid(),
            'type' => 'custom',
            'customer_id' => $this->customer->id,
            'delivery_method' => 'pickup',
            'due_date' => now()->addDays(7)->toDateString(),
            'material_source' => 'master',
            'specification' => [
                'material' => 'Ivory',
                'grammage' => 299,
                'length_cm' => 25,
                'width_cm' => 12,
                'height_cm' => 32,
                'print_type' => 'Polos',
                'print_color' => 'Tanpa cetak',
                'handle' => 'Tali kur',
                'finishing' => 'Tanpa laminasi',
            ],
            'quantity' => 100,
            'unit_price' => 5000,
        ])->assertSessionHasErrors(['specification.grammage']);
    }

    public function test_category_bom_resolver_substitutes_exact_material_handle_lamination_and_ink(): void
    {
        $product = Item::create([
            'code' => 'CUSTOM-TEST-PB',
            'name' => 'Paperbag Custom Ivory',
            'kind' => 'product',
            'unit' => 'pcs',
            'price' => 0,
            'active' => false,
        ]);
        $need = new ProductionRequest([
            'number' => 'KEB-TEST-1',
            'type' => 'custom',
            'item_id' => $product->id,
            'quantity' => 100,
            'due_date' => now()->addDays(7)->toDateString(),
        ]);
        $need->setRelation('item', $product);

        // Ivory 250 gsm + Tali kertas pilin + Laminasi glossy + Cetak logo
        $order = new Order([
            'type' => 'custom',
            'specification' => [
                'material' => 'Ivory',
                'grammage' => 250,
                'dimensions' => '25 × 12 × 32 cm',
                'print' => 'Cetak logo — 2 warna',
                'handle' => 'Tali kertas pilin',
                'finishing' => 'Laminasi glossy',
            ],
        ]);
        $line = new \App\Models\OrderLine(['quantity' => 100]);
        $line->setRelation('order', $order);
        $need->setRelation('orderLine', $line);

        $resolved = MaterialRecommendation::resolve($need, collect());
        $codes = $resolved['applicable_lines']->map(fn ($l) => $l->material->code)->all();

        $this->assertSame('category', $resolved['source']);
        $this->assertContains('BB-IVR-250', $codes);
        $this->assertNotContains('BB-DPX-250', $codes); // Must NEVER substitute Duplex 250 for Ivory 250!
        $this->assertNotContains('BB-IVR-210', $codes);
        $this->assertContains('BB-TAL-01', $codes);
        $this->assertContains('BB-LMG-01', $codes);
        $this->assertContains('BB-TNT-01', $codes);
        $this->assertEmpty($resolved['missing_materials']);

        // Box Duplex 300 gsm + Tanpa tali + Polos + Tanpa laminasi
        $orderBox = new Order([
            'type' => 'custom',
            'specification' => [
                'material' => 'Duplex',
                'grammage' => 300,
                'dimensions' => '20 × 20 × 10 cm',
                'print' => 'Polos',
                'handle' => 'Tanpa tali',
                'finishing' => 'Tanpa laminasi',
            ],
        ]);
        $lineBox = new \App\Models\OrderLine(['quantity' => 100]);
        $lineBox->setRelation('order', $orderBox);
        $need->setRelation('orderLine', $lineBox);
        $product->name = 'Box Kemasan Duplex';

        $resolvedBox = MaterialRecommendation::resolve($need, collect());
        $boxCodes = $resolvedBox['applicable_lines']->map(fn ($l) => $l->material->code)->all();

        $this->assertContains('BB-DPX-300', $boxCodes);
        $this->assertContains('BB-LBX-01', $boxCodes);
        $this->assertNotContains('BB-TKR-01', $boxCodes);
        $this->assertNotContains('BB-TAL-01', $boxCodes);
        $this->assertNotContains('BB-TNT-01', $boxCodes);
        $this->assertNotContains('BB-LMG-01', $boxCodes);
        $this->assertNotContains('BB-LMD-01', $boxCodes);

        // Unregistered Ivory 299 gsm must warn and NOT substitute Duplex or Kraft
        $orderMissing = new Order([
            'type' => 'custom',
            'specification' => [
                'material' => 'Ivory',
                'grammage' => 299,
                'dimensions' => '25 × 12 × 32 cm',
                'print' => 'Polos',
                'handle' => 'Tali kur',
                'finishing' => 'Tanpa laminasi',
            ],
        ]);
        $lineMissing = new \App\Models\OrderLine(['quantity' => 100]);
        $lineMissing->setRelation('order', $orderMissing);
        $need->setRelation('orderLine', $lineMissing);
        $product->name = 'Paperbag Ivory 299';

        $resolvedMissing = MaterialRecommendation::resolve($need, collect());
        $missingCodes = $resolvedMissing['applicable_lines']->map(fn ($l) => $l->material->code)->all();
        $this->assertNotEmpty($resolvedMissing['missing_materials']);
        $this->assertNotContains('BB-IVR-210', $missingCodes);
        $this->assertNotContains('BB-DPX-250', $missingCodes);
    }

    public function test_master_materials_auto_code_duplicate_guard_filtering_and_rbac(): void
    {
        // Only warehouse/admin can manage /master/items
        foreach (['clerk', 'sales', 'production', 'operator', 'qc'] as $role) {
            $this->actingAs($this->users[$role])->get(route('master.index', 'items'))->assertForbidden();
            $this->actingAs($this->users[$role])->post(route('master.save', 'items'), [
                'material_type' => 'Ivory',
                'grammage' => 280,
                'minimum' => 50,
                'target' => 200,
            ])->assertForbidden();
        }

        // Warehouse sees clean table without Lokasi column and with group filter
        $this->actingAs($this->users['warehouse'])->get(route('master.index', ['items', 'group' => 'kain']))
            ->assertOk()
            ->assertSee('Kain Spunbond 75 gsm')
            ->assertDontSee('Kertas Ivory 250 gsm')
            ->assertDontSee('<th>Lokasi</th>', false)
            ->assertDontSee('BOM Kategori');

        // Auto-generate code & name on create
        $this->actingAs($this->users['warehouse'])->post(route('master.save', 'items'), [
            'material_type' => 'Ivory',
            'grammage' => 280,
            'minimum' => 50,
            'target' => 200,
        ])->assertRedirect(route('master.index', 'items'));

        $created = Item::where('code', 'BB-IVR-280')->first();
        $this->assertNotNull($created);
        $this->assertSame('Kertas Ivory 280 gsm', $created->name);
        $this->assertSame('lembar', $created->unit);
        $this->assertSame('Gudang utama', $created->location);

        // Duplicate material_type + grammage must be rejected
        $this->actingAs($this->users['warehouse'])->post(route('master.save', 'items'), [
            'material_type' => 'Ivory',
            'grammage' => 280,
            'minimum' => 50,
            'target' => 200,
        ])->assertSessionHasErrors(['grammage']);
    }

    public function test_warehouse_restock_flows_to_production_and_spk_form_is_clean_with_all_materials(): void
    {
        $this->seed(CategoryBomDemoSeeder::class);

        // Product created via master form selects from registered master materials
        $this->actingAs($this->users['sales'])->get(route('master.create', 'products'))
            ->assertOk()
            ->assertSee('Karton Duplex 350 gsm')
            ->assertSee('Kertas Kraft 150 gsm');

        $this->post(route('master.save', 'products'), [
            'name' => 'Box Hampers Duplex 350',
            'color' => 'kraft',
            'material' => 'Karton Duplex 350 gsm',
            'length_cm' => 24,
            'width_cm' => 24,
            'height_cm' => 10,
            'active' => 1,
        ])->assertRedirect(route('master.index', 'products'));

        $product = Item::where('name', 'Box Hampers Duplex 350')->firstOrFail();

        // Low stock threshold
        $this->actingAs($this->users['warehouse'])->post(route('inventory.action', [$product, 'limits']), [
            'operation_token' => (string) Str::uuid(),
            'minimum' => 50,
            'target' => 200,
        ])->assertRedirect();

        // Kepala Gudang requests restock -> creates ProductionRequest & notifies Kepala Produksi
        $this->actingAs($this->users['warehouse'])->post(route('inventory.action', [$product, 'restock']), [
            'operation_token' => (string) Str::uuid(),
            'quantity' => 150,
            'reason' => 'Stok menipis perlu restock',
        ])->assertRedirect();

        $need = \App\Models\ProductionRequest::where('item_id', $product->id)->where('type', 'restock')->sole();
        $this->assertSame(150, $need->quantity);

        $this->assertDatabaseHas('interdivision_notifications', [
            'user_id' => $this->users['production']->id,
            'event_key' => 'restock_requested',
            'subject_id' => $need->id,
        ]);

        // Duplicate unplanned restock while pending SPK stays visible and shows clean validation error
        $this->actingAs($this->users['warehouse'])->from(route('inventory.show', $product))
            ->post(route('inventory.action', [$product, 'restock']), [
                '_dialog' => 'dialog-restock',
                'operation_token' => (string) Str::uuid(),
                'quantity' => 50,
                'reason' => 'Ulangi permintaan',
            ])->assertSessionHasErrors('operation');

        // Production sees the restock in SPK list, opens SPK form without removed clutter, and issues SPK cleanly
        $this->actingAs($this->users['production'])->get(route('production.index'))
            ->assertOk()
            ->assertSee($need->number)
            ->assertSee('Box Hampers Duplex 350');

        $spkPage = $this->get(route('production.create', $need))
            ->assertOk()
            ->assertSee('data-use-recommendation', false)
            ->assertSee('Rekomendasi bahan')
            ->assertSee('Belum ada bahan dipilih')
            ->assertSee('data-bom-recommendation-template', false)
            ->assertSee('Karton Duplex 350 gsm')
            ->assertSee('Lem box')
            ->assertDontSee('BOM kategori Box &amp; kemasan', false)
            ->assertDontSee('Bahan belum terdaftar di master')
            ->assertDontSee('Standar mutu / catatan QC (opsional)');
        // Verify visible tbody[data-lines] starts empty before clicking Rekomendasi bahan
        $html = $spkPage->getContent();
        $this->assertMatchesRegularExpression('/<tbody[^>]*data-lines[^>]*>\s*<\/tbody>/', $html);

        $resolved = MaterialRecommendation::resolve($need->load('item'), collect());
        $stagePlan = \App\Models\Stage::planFor($need, MaterialRecommendation::specification($need));

        $this->post(route('production.store', $need), [
            'operation_token' => (string) Str::uuid(),
            'quantity' => 150,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today()->toDateString(),
            'due_date' => today()->addDays(2)->toDateString(),
            'priority' => 'normal',
            'bom_item_id' => $resolved['bom']?->id,
            'bom_revision' => $resolved['bom'] ? MaterialRecommendation::fingerprint($resolved['bom']) : null,
            'materials' => $resolved['applicable_lines']->map(fn ($l) => [
                'item_id' => $l->material_id,
                'quantity' => $l->quantityFor(150),
                'cadangan_persen' => (float) $l->cadangan_persen,
            ])->all(),
            'stages' => $stagePlan['stages'],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('work_orders', ['production_request_id' => $need->id, 'quantity' => 150]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\MaterialTransfer;
use App\Models\Order;
use App\Models\ProductionSchedule;
use App\Models\Shipment;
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
use App\Support\Settings;
use App\Support\XlsxExporter;
use Database\Seeders\TaskainMurahSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DodyWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private array $users = [];

    private Customer $customer;

    private Supplier $supplier;

    private Item $product;

    private Item $material;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        foreach (Access::ROLES as $role => $label) {
            $this->users[$role] = User::create([
                'name' => $label,
                'email' => $role.'@dody.test',
                'role' => $role,
                'password' => 'test-password',
            ]);
        }
        $this->customer = Customer::create(['name' => 'Pelanggan Dody', 'address' => 'Jl. Ring Road Utara Sleman']);
        $this->supplier = Supplier::create(['name' => 'PT Kertas Nusantara']);
        $this->product = Item::create([
            'code' => 'DODY-PB-01',
            'name' => 'Paperbag Kraft Dody',
            'kind' => 'product',
            'category' => 'Tas Kertas',
            'weight_kg' => 0.045,
            'price' => 3000,
            'minimum' => 50,
            'target' => 200,
        ]);
        $this->material = Item::create([
            'code' => 'DODY-MAT-01',
            'name' => 'Kertas Kraft 150 gsm',
            'kind' => 'material',
            'category' => 'Bahan Baku',
            'unit' => 'lembar',
            'cost_price' => 1100,
        ]);
        $this->product->bom()->create([
            'material_id' => $this->material->id,
            'per_unit' => 0.5,
            'cadangan_persen' => 10,
        ]);
        $this->product->load('bom.material');
        $this->product->update(['cost_price' => $this->product->estimated_hpp]);

        DB::transaction(function () {
            Ledger::move($this->users['warehouse'], $this->product, 200, 'Saldo awal', 'OPEN-DODY', 'open-dody-p');
            Ledger::move($this->users['warehouse'], $this->material, 500, 'Saldo awal', 'OPEN-DODY', 'open-dody-m');
        });
        foreach (['custom_price' => 4000, 'discount_percent' => 5, 'deposit_percent' => 50, 'purchase_limit' => 0] as $k => $v) {
            Settings::put($k, $v);
        }
    }

    private function token(): string
    {
        return (string) Str::uuid();
    }

    public function test_pickup_authorization_and_handover_proof_hold_completion_until_confirmed(): void
    {
        $sales = new Sales($this->users['sales']);
        $order = Order::findOrFail($sales->create([
            'type' => 'ready',
            'customer_id' => $this->customer->id,
            'address' => $this->customer->address,
            'delivery_method' => 'pickup',
            'title' => 'Ambil sendiri uji',
            'due_date' => today()->addDays(2)->toDateString(),
            'lines' => [['item_id' => $this->product->id, 'quantity' => 50]],
        ], $this->token()));

        $sales->payment($order, ['amount' => 150000, 'method' => 'transfer', 'kind' => 'receipt', 'reference' => 'TF-PKP-1', 'notes' => 'Lunas uji'], $this->token(), true);
        $sales->confirm($order, $this->token());

        $this->actingAs($this->users['sales'])->post(route('orders.pickup-authorize', $order), [
            'operation_token' => $this->token(),
            'pickup_delegate_name' => 'Bapak Andi',
            'pickup_delegate_contact' => '0812-9999-1111',
            'pickup_notes' => 'Ambil di pintu gudang barat.',
        ])->assertRedirect();

        $order = $order->fresh();
        $this->assertNotNull($order->pickup_code);
        $this->actingAs($this->users['sales'])->get(route('documents.show', ['pickup', $order->id]))
            ->assertOk()->assertSee($order->pickup_code)->assertSee('Bapak Andi');

        $this->actingAs($this->users['clerk'])->post(route('warehouse.ship', $order), [
            'operation_token' => $this->token(),
            'recipient' => 'Bapak Andi',
            'await_pickup_proof' => 1,
            'lines' => [['line_id' => $order->lines()->sole()->id, 'quantity' => 50]],
        ])->assertRedirect();

        $order = $order->fresh();
        $shipment = $order->shipments()->sole();
        $this->assertSame('confirmed', $order->status);
        $this->assertSame('Menunggu bukti pengambilan', $order->label);
        $this->assertEquals(150, $this->product->fresh()->stock);

        $proof = UploadedFile::fake()->createWithContent('serah.pdf', "%PDF-1.4\n%%EOF");
        $handoverUrl = route('warehouse.pickup-handover', $shipment);
        $payload = [
            'operation_token' => $this->token(),
            'pickup_collector_name' => 'Bapak Andi',
            'pickup_collector_contact' => 'SIM-123456',
            'pickup_handover_at' => now()->format('Y-m-d\TH:i'),
            'pickup_handover_notes' => 'Dicek lengkap 50 pcs',
            'pickup_proof' => $proof,
        ];
        $this->actingAs($this->users['sales'])->post($handoverUrl, $payload)->assertForbidden();
        $this->actingAs($this->users['clerk'])->post($handoverUrl, $payload)->assertRedirect();

        $this->assertSame('completed', $order->fresh()->status);
        $this->actingAs($this->users['sales'])->get(route('warehouse.pickup-proof', $shipment))->assertDownload();
        $this->actingAs($this->users['qc'])->get(route('warehouse.pickup-proof', $shipment))->assertForbidden();
    }

    public function test_agreement_approval_document_and_version_isolation(): void
    {
        $sales = new Sales($this->users['sales']);
        $order = Order::findOrFail($sales->create([
            'type' => 'custom',
            'customer_id' => $this->customer->id,
            'address' => $this->customer->address,
            'delivery_method' => 'delivery',
            'ongkos_kirim' => 25000,
            'title' => 'Box Batik Custom',
            'category' => 'Box & Kemasan',
            'due_date' => today()->addDays(10)->toDateString(),
            'quantity' => 200,
            'unit_price' => 4000,
            'specification' => [
                'material' => 'E-Flute',
                'grammage' => 250,
                'dimensions' => '22 × 22 × 7 cm',
                'print' => 'Full print 2 warna',
                'handle' => 'Tanpa tali',
                'finishing' => 'Die-cut',
            ],
        ], $this->token()));

        $this->actingAs($this->users['sales'])->get(route('documents.show', ['agreement', $order->id]))
            ->assertOk()->assertSee('Versi aktif 1')->assertSee('Full print 2 warna');
        $this->actingAs($this->users['clerk'])->get(route('documents.show', ['agreement', $order->id]))->assertForbidden();

        Storage::put('agreements/v1.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aF3kAAAAASUVORK5CYII='));
        $sales->agreement($order, [
            'channel' => 'WhatsApp',
            'contact' => 'Ibu Ratna',
            'agreed_at' => now(),
            'proof_path' => 'agreements/v1.png',
            'design_path' => 'agreements/v1.png',
        ], $this->token());

        $newSpec = $order->specification;
        $newSpec['print'] = 'Full print 4 warna emas';
        $sales->revise($order, ['specification' => $newSpec, 'reason' => 'Upgrade ke tinta emas'], $this->token());

        $this->expectException(ValidationException::class);
        $sales->agreement($order->fresh(), [
            'channel' => 'WhatsApp',
            'contact' => 'Ibu Ratna',
            'agreed_at' => now(),
            'proof_path' => 'agreements/v1.png',
        ], $this->token());
    }

    public function test_failed_shipment_return_restores_stock_and_reservation_atomically(): void
    {
        $sales = new Sales($this->users['sales']);
        $warehouse = new Warehouse($this->users['clerk']);
        $order = Order::findOrFail($sales->create([
            'type' => 'ready',
            'customer_id' => $this->customer->id,
            'address' => 'Jl. Kaliurang Km 8',
            'delivery_method' => 'expedition',
            'ongkos_kirim' => 30000,
            'title' => 'Kiriman Gagal Test',
            'due_date' => today()->addDays(3)->toDateString(),
            'lines' => [['item_id' => $this->product->id, 'quantity' => 40]],
        ], $this->token()));

        $sales->payment($order, ['amount' => 150000, 'method' => 'transfer', 'kind' => 'receipt', 'reference' => 'TF-EXP-1', 'notes' => 'Lunas'], $this->token(), true);
        $sales->confirm($order, $this->token());
        $warehouse->ship($order, [
            'recipient' => 'Toko Malioboro',
            'nama_ekspedisi' => 'JNE Cargo',
            'reference' => 'RESI-GAGAL-01',
            'lines' => [['line_id' => $order->lines()->sole()->id, 'quantity' => 40]],
        ], $this->token());

        $shipment = $order->fresh()->shipments()->sole();
        $this->assertEquals(160, $this->product->fresh()->stock);
        $this->assertEquals(0, $this->product->fresh()->reserved);

        $this->actingAs($this->users['clerk'])->post(route('warehouse.shipment-fail', $shipment), [
            'operation_token' => $this->token(),
            'reason' => 'Alamat toko tutup permanen, ekspedisi mengembalikan paket.',
        ])->assertRedirect();

        $shipment = $shipment->fresh();
        $order = $order->fresh();
        $this->assertNotNull($shipment->failed_at);
        $this->assertSame('Kiriman gagal / kembali ke Gudang', $shipment->label);
        $this->assertFalse($shipment->awaiting_receipt);
        $this->assertEquals(200, $this->product->fresh()->stock);
        $this->assertEquals(40, $this->product->fresh()->reserved);
        $this->assertSame(0, (int) $order->lines()->sole()->delivered);
        $this->assertSame('Siap diserahkan', $order->label);
    }

    public function test_two_party_material_transfer_and_operator_daily_logs_and_schedule(): void
    {
        $sales = new Sales($this->users['sales']);
        $production = new Production($this->users['production']);
        $warehouse = new Warehouse($this->users['clerk']);

        $order = Order::findOrFail($sales->create([
            'type' => 'custom',
            'customer_id' => $this->customer->id,
            'address' => $this->customer->address,
            'delivery_method' => 'pickup',
            'title' => 'Tas Kraft Transfer Test',
            'due_date' => today()->addDays(7)->toDateString(),
            'quantity' => 100,
            'unit_price' => 4000,
            'specification' => [
                'material' => 'Kraft Paper',
                'grammage' => 150,
                'dimensions' => '25 × 12 × 32 cm',
                'print' => '1 warna',
                'handle' => 'Tali pilin',
                'finishing' => 'Tanpa laminasi',
            ],
        ], $this->token()));

        Storage::put('agreements/d2.png', 'img');
        $sales->agreement($order, ['channel' => 'WhatsApp', 'contact' => 'Pelanggan', 'agreed_at' => now(), 'proof_path' => 'agreements/d2.png'], $this->token());
        $sales->payment($order, ['amount' => 200000, 'method' => 'transfer', 'kind' => 'receipt', 'reference' => 'TF-CUST-2', 'notes' => 'DP 50%'], $this->token(), true);
        $sales->confirm($order, $this->token());

        $need = $order->lines()->sole()->productionRequest;
        $work = WorkOrder::findOrFail($production->issue($need, [
            'quantity' => 100,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today()->addDay()->toDateString(),
            'due_date' => today()->addDays(6)->toDateString(),
            'material_due_date' => today()->toDateString(),
            'require_material_handover' => true,
            'priority' => 'high',
            'quality_standard' => 'Sesuai ukuran dan lem kuat tidak lepas.',
            'materials' => [['item_id' => $this->material->id, 'quantity' => 55]],
            'stages' => ['Potong', 'QC final'],
        ], $this->token()));

        $schedule = ProductionSchedule::where('work_order_id', $work->id)->firstOrFail();
        $this->actingAs($this->users['sales'])->get(route('production.schedule'))->assertOk()->assertSee($work->number);
        $this->actingAs($this->users['sales'])->post(route('production.schedule.reschedule', $schedule), [
            'operation_token' => $this->token(),
            'planned_start' => today()->addDays(2)->toDateString(),
            'planned_end' => today()->addDays(8)->toDateString(),
            'material_due_date' => today()->toDateString(),
            'reason' => 'Tidak berhak ubah jadwal',
        ])->assertForbidden();

        $this->actingAs($this->users['production'])->post(route('production.schedule.reschedule', $schedule), [
            'operation_token' => $this->token(),
            'planned_start' => today()->addDays(2)->toDateString(),
            'planned_end' => today()->addDays(8)->toDateString(),
            'material_due_date' => today()->addDay()->toDateString(),
            'reason' => 'Penyesuaian antrean mesin cetak.',
        ])->assertRedirect();
        $this->assertSame(today()->addDays(8)->toDateString(), $work->fresh()->due_date->toDateString());

        $warehouse->issueMaterial($work->materials()->sole(), 55, $this->token());
        $transfer = MaterialTransfer::where('work_order_id', $work->id)->firstOrFail();
        $this->assertSame('pending', $transfer->status);
        $this->assertSame('materials', $work->fresh()->status);

        $firstStage = $work->stages()->first();
        $this->actingAs($this->users['operator'])->post(route('stages.action', [$firstStage, 'start']), [
            'operation_token' => $this->token(),
        ])->assertSessionHasErrors('operation');

        $this->actingAs($this->users['qc'])->post(route('production.transfer.confirm', $transfer), [
            'operation_token' => $this->token(),
            'received_quantity' => 55,
        ])->assertForbidden();

        $this->actingAs($this->users['operator'])->post(route('production.transfer.confirm', $transfer), [
            'operation_token' => $this->token(),
            'received_quantity' => 55,
            'notes' => '55 lembar kraft utuh diterima di meja potong.',
        ])->assertRedirect();

        $this->assertSame('received', $transfer->fresh()->status);
        $this->assertSame('ready', $work->fresh()->status);

        $this->actingAs($this->users['operator'])->post(route('stages.daily-log', $firstStage), [
            'operation_token' => $this->token(),
            'log_date' => today()->toDateString(),
            'start_time' => '08:00',
            'end_time' => '15:30',
            'output_quantity' => 60,
            'obstacle' => 'Pemotongan lancar.',
        ])->assertRedirect();

        $this->actingAs($this->users['operator'])->post(route('stages.daily-log', $firstStage), [
            'operation_token' => $this->token(),
            'log_date' => today()->toDateString(),
            'start_time' => '15:30',
            'end_time' => '17:00',
            'output_quantity' => 41,
        ])->assertSessionHasErrors('operation');
    }

    public function test_xlsx_export_bom_hpp_margin_and_cost_hiding(): void
    {
        $sales = new Sales($this->users['sales']);
        $order = Order::findOrFail($sales->create([
            'type' => 'ready',
            'customer_id' => $this->customer->id,
            'address' => $this->customer->address,
            'delivery_method' => 'pickup',
            'title' => 'Laporan Margin & XLSX',
            'due_date' => today()->addDays(2)->toDateString(),
            'lines' => [['item_id' => $this->product->id, 'quantity' => 10]],
        ], $this->token()));
        $sales->payment($order, ['amount' => 30000, 'method' => 'cash', 'kind' => 'receipt', 'reference' => 'CASH-RPT-1', 'notes' => 'Lunas'], $this->token(), true);
        $sales->confirm($order, $this->token());

        $this->actingAs($this->users['leader']);
        $leaderSalesReport = Reports::data('sales', today()->startOfMonth()->toDateString(), today()->toDateString());
        $this->assertContains('Estimasi HPP (Rp)', $leaderSalesReport['columns']);
        $this->assertContains('Proyeksi margin (Rp)', $leaderSalesReport['columns']);

        $xlsxResponse = $this->get(route('reports', ['module' => 'sales', 'export' => 'xlsx']));
        $xlsxResponse->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $bytes = XlsxExporter::generate('Uji', $leaderSalesReport['columns'], $leaderSalesReport['rows']->all(), $leaderSalesReport['summary']);
        $this->assertStringStartsWith('PK', $bytes);
        $this->assertStringContainsString('xl/worksheets/sheet1.xml', $bytes);

        $this->actingAs($this->users['sales']);
        $salesReport = Reports::data('sales', today()->startOfMonth()->toDateString(), today()->toDateString());
        $this->assertNotContains('Estimasi HPP (Rp)', $salesReport['columns']);

        $this->actingAs($this->users['production'])->get(route('bom.edit', $this->product))
            ->assertOk()->assertSee('Estimasi HPP bahan / pcs');
        $this->actingAs($this->users['clerk'])->get(route('inventory.show', $this->material))
            ->assertOk()->assertDontSee('Biaya standar / HPP');
    }

    public function test_taskainmurah_seeder_is_idempotent_and_catalog_filters_work(): void
    {
        TaskainMurahSeeder::$replaceDemoProducts = true;
        $this->seed(TaskainMurahSeeder::class);
        $countAfterFirst = Item::where('kind', 'product')->where('code', 'like', 'TKM-%')->count();
        $ledgerAfterFirst = StockMovement::count();

        $this->seed(TaskainMurahSeeder::class);
        $countAfterSecond = Item::where('kind', 'product')->where('code', 'like', 'TKM-%')->count();
        $ledgerAfterSecond = StockMovement::count();

        $this->assertSame(107, $countAfterFirst);
        $this->assertSame(107, $countAfterSecond);
        $this->assertSame($ledgerAfterFirst, $ledgerAfterSecond);
        $this->assertFalse(Item::where('code', 'TKM-001-TAS-KERTAS-A1')->value('active'));
        $this->assertStringContainsString('TasKainMurah.com', (string) Settings::get('company_name'));

        $this->actingAs($this->users['sales'])
            ->get(route('catalog', ['category' => 'Box & Kemasan', 'sort' => 'price_asc']))
            ->assertOk()->assertSee('Box Parfum')->assertSee('16 produk')->assertDontSee('<h3>FURING 5 POLOS</h3>', false);

        $this->actingAs($this->users['admin'])
            ->get(route('master.index', ['kind' => 'products', 'q' => 'TKM-003']))
            ->assertOk()->assertSee('Tb 1 G1');

        $this->actingAs($this->users['leader'])
            ->get('/')
            ->assertOk()->assertSee('Status operasional')->assertSee('Omzet bulan ini')->assertSee('Tren penjualan 7 hari');
    }
}

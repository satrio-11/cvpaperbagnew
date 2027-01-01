<?php

namespace Tests\Feature;

use App\Models\Agreement;
use App\Models\Customer;
use App\Models\Item;
use App\Models\PriceProposal;
use App\Models\MaterialTransfer;
use App\Models\MaterialTransferLine;
use App\Models\Order;
use App\Models\OutputHandover;
use App\Models\ProductionDailyLog;
use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\CatalogImport;
use App\Services\Ledger;
use App\Services\MaterialHandover;
use App\Services\Pricing;
use App\Services\Production;
use App\Services\Sales;
use App\Services\Scheduling;
use App\Services\Warehouse;
use App\Support\Access;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AffaWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private array $actors;

    private Customer $customer;

    private Item $material;

    private Item $product;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        foreach (Access::ROLES as $role => $name) {
            $this->actors[$role] = User::create(['name' => $name, 'email' => $role.'@affa.test', 'role' => $role, 'password' => 'test-password']);
        }
        $this->customer = Customer::create(['name' => 'Pelanggan simulasi', 'address' => 'Alamat uji']);
        $this->material = Item::create(['code' => 'BAHAN', 'name' => 'Bahan simulasi', 'kind' => 'material', 'unit' => 'lembar']);
        $this->product = Item::create(['code' => 'PRODUK', 'name' => 'Produk uji', 'kind' => 'product', 'price' => 1000]);
        DB::transaction(function () {
            Ledger::move($this->actors['warehouse'], $this->material, 100, 'Awal uji', 'TEST', 'mat-open');
            Ledger::move($this->actors['warehouse'], $this->product, 100, 'Awal uji', 'TEST', 'prod-open');
        });
        Settings::put('custom_price', 4000);
        Settings::put('discount_percent', 5);
        Settings::put('deposit_percent', 50);
    }

    private function token(): string
    {
        return (string) Str::uuid();
    }

    private function sales(): Sales
    {
        return new Sales($this->actors['sales']);
    }

    private function production(): Production
    {
        return new Production($this->actors['production']);
    }

    private function operator(): Production
    {
        return new Production($this->actors['operator']);
    }

    private function warehouse(): Warehouse
    {
        return new Warehouse($this->actors['clerk']);
    }

    private function rejected(callable $action): void
    {
        try {
            $action();
            $this->fail('Tindakan tidak sah harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
    }

    private function order(bool $custom = false, ?Item $product = null): Order
    {
        $data = ['type' => $custom ? 'custom' : 'ready', 'customer_id' => $this->customer->id, 'title' => 'Pesanan simulasi affa',
            'delivery_method' => 'pickup', 'address' => 'Alamat uji', 'due_date' => today()->addDays(14)->toDateString()];
        $data += $custom ? ['quantity' => 50, 'unit_price' => 4000, 'specification' => ['material' => 'Kraft', 'grammage' => 150,
            'dimensions' => '20 x 8 x 25 cm', 'print' => 'Logo 1 warna', 'handle' => 'Tali', 'finishing' => 'Tanpa laminasi']]
            : ['lines' => [['item_id' => ($product ?? $this->product)->id, 'quantity' => 40]]];

        return Order::findOrFail($this->sales()->create($data, $this->token()));
    }

    private function schedule(Order $order, ?int $resource = null, int $start = 0, int $end = 2): ScheduleSlot
    {
        $service = new Scheduling($this->actors['production']);

        return ScheduleSlot::findOrFail($service->propose(['order_id' => $order->id, 'schedule_resource_id' => $resource ?? ScheduleResource::first()->id,
            'start_date' => today()->addDays($start), 'end_date' => today()->addDays($end), 'material_due_date' => today()->addDays($start),
            'reason' => 'Penetapan jadwal berdasarkan antrean uji.'], $this->token()));
    }

    private function agree(Order $order): void
    {
        Storage::put('agreement.png', 'Bukti persetujuan simulasi');
        $this->sales()->agreement($order, ['channel' => 'Tatap muka', 'contact' => $this->customer->name, 'agreed_at' => now(),
            'proof_path' => 'agreement.png'], $this->token());
    }

    private function pay(Order $order): void
    {
        $this->sales()->payment($order, ['amount' => $order->total, 'kind' => 'receipt', 'method' => 'cash',
            'reference' => 'NOTA-'.$order->id, 'notes' => 'Dana simulasi diterima petugas.'], $this->token(), true);
    }

    private function work(int $quantity = 50, bool $checkpoints = false): WorkOrder
    {
        $order = $this->order(true);
        $this->schedule($order);
        $this->agree($order);
        $this->pay($order);
        $this->sales()->confirm($order, $this->token());

        return WorkOrder::findOrFail($this->production()->issue($order->lines()->sole()->productionRequest, [
            'quantity' => $quantity, 'operator_id' => $this->actors['operator']->id, 'start_date' => today(), 'due_date' => today()->addDays(2),
            'priority' => 'normal', 'quality_standard' => 'Ukuran, cetak dan kekuatan diperiksa.', 'materials' => [['item_id' => $this->material->id, 'quantity' => 50]],
            ...($checkpoints ? [] : ['stages' => ['QC final']])], $this->token()));
    }

    private function acceptedWork(bool $checkpoints = false): WorkOrder
    {
        $work = $this->work(checkpoints: $checkpoints);
        $this->warehouse()->issueMaterial($work->materials()->sole(), 50, $this->token());
        $line = MaterialTransferLine::sole();
        (new MaterialHandover($this->actors['operator']))->receive($line, 50, 'Fisik telah diterima lengkap.', $this->token());

        return $work->fresh();
    }

    public function test_public_spk_requires_three_checkpoints_and_normalizes_their_order(): void
    {
        $need = \App\Models\ProductionRequest::create(['number' => 'QC-PLAN', 'type' => 'restock',
            'item_id' => $this->product->id, 'quantity' => 50, 'due_date' => today()->addDays(2)]);
        $payload = ['operation_token' => $this->token(), 'quantity' => 50, 'operator_id' => $this->actors['operator']->id,
            'start_date' => today()->toDateString(), 'due_date' => today()->addDays(2)->toDateString(), 'priority' => 'normal',
            'quality_standard' => 'Lipatan rapi, tali kuat, siap packing.',
            'materials' => [['item_id' => $this->material->id, 'quantity' => 50]],
            'qc_workflow' => 'legacy', 'stages' => ['Potong & persiapan', 'Cetak', 'Finishing pelipat', 'Finishing penali']];
        $this->actingAs($this->actors['production'])->post(route('production.store', $need), $payload)
            ->assertSessionHasErrors('operation');
        $this->assertDatabaseCount('spk_produksi', 0);
        $payload['stages'] = array_reverse(\App\Models\Stage::PRODUCTION_STAGES);
        $this->post(route('production.store', $need), $payload)->assertSessionHasNoErrors()->assertRedirect();
        $stages = WorkOrder::sole()->stages;
        $this->assertSame(\App\Models\Stage::PRODUCTION_STAGES, $stages->pluck('name')->all());
        $this->assertSame([false, false, true, true, true], $stages->pluck('requires_qc')->all());
        $this->assertSame(['Sebelum packing'], $stages->where('is_final', true)->pluck('name')->all());
        $this->assertSame(\App\Models\Stage::QC_CHECKPOINTS, $stages->where('requires_qc', true)->pluck('name')->all());
    }

    public function test_only_three_finishing_checkpoints_need_qc_and_final_approval_does_not_add_stock(): void
    {
        $work = $this->acceptedWork(checkpoints: true);
        [$cut, $print, $fold, $handle, $packing] = $work->stages->all();
        $qc = new Production($this->actors['qc']);
        $this->operator()->start($cut, $this->token());
        $this->operator()->submit($cut, 20, null, 'Dua puluh selesai dipotong.', $this->token());
        $this->assertSame(20, $work->fresh()->stageCapacity($print));
        $this->operator()->start($print, $this->token());
        $this->rejected(fn () => $this->operator()->submit($print, 21, null, 'Melebihi hasil potong.', $this->token()));
        $this->operator()->submit($cut, 30, null, 'Sisa potong selesai.', $this->token());
        $this->operator()->submit($print, 50, null, 'Cetak selesai tanpa pemeriksaan QC.', $this->token());
        $this->assertDatabaseCount('pemeriksaan_qc', 0);
        $this->assertSame(0, $cut->fresh()->pending);
        $this->rejected(fn () => $qc->inspect($cut->submissions()->first(), ['passed' => 1, 'failed' => 0], $this->token()));
        $this->actingAs($this->actors['qc'])->get(route('quality.index'))->assertOk()
            ->assertSee('Antrean QC kosong')->assertDontSee('Finishing pelipat');

        foreach ([$fold, $handle, $packing] as $stage) {
            $this->operator()->start($stage, $this->token());
            $this->operator()->submit($stage, 50, null, 'Setoran untuk pemeriksaan '.$stage->name, $this->token());
            $submission = $stage->submissions()->sole();
            $this->assertSame(50, $stage->fresh()->pending);
            $this->rejected(fn () => $this->operator()->handoverOutput($work, 1, 'Belum lolos QC sebelum packing.', $this->token()));
            $next = $work->stages->firstWhere('position', $stage->position + 1);
            if ($next) {
                $this->rejected(fn () => $this->operator()->start($next, $this->token()));
            }
            $qc->inspect($submission, ['passed' => 45, 'failed' => 5, 'defect' => 'Lem atau tali kurang kuat', 'cause' => 'proses'], $this->token());
            $this->assertSame(5, $stage->fresh()->rework);
            if ($next) {
                $this->assertSame(45, $work->fresh()->stageCapacity($next));
            } else {
                $this->assertSame(45, $work->fresh()->final_passed);
                $this->rejected(fn () => $this->operator()->handoverOutput($work, 46, 'Melebihi lolos QC final.', $this->token()));
            }
            $this->operator()->submit($stage, 5, $submission->id, 'Perbaikan pada sumber gagal yang sama.', $this->token());
            $qc->inspect($stage->submissions()->latest('id')->first(), ['passed' => 5, 'failed' => 0], $this->token());
            $this->assertSame(50, $stage->fresh()->passed);
            $this->assertSame(0, $stage->fresh()->rework);
        }
        $this->assertDatabaseCount('pemeriksaan_qc', 6);
        $this->assertSame(50, $work->fresh()->final_passed);
        $this->assertEquals(0, $work->productionRequest->item->fresh()->stock);
        $this->operator()->handoverOutput($work, 50, 'Hasil lolos ketiga pemeriksaan diserahkan.', $this->token());
        $this->assertEquals(0, $work->productionRequest->item->fresh()->stock);
        $this->warehouse()->receiveOutput($work, 50, 'Fisik hasil diterima Gudang.', $this->token());
        $this->assertEquals(50, $work->productionRequest->item->fresh()->stock);
    }

    public function test_new_spk_can_omit_preparation_and_print_but_cannot_omit_a_qc_checkpoint(): void
    {
        $need = \App\Models\ProductionRequest::create(['number' => 'QC-OPTIONAL', 'type' => 'restock',
            'item_id' => $this->product->id, 'quantity' => 50, 'due_date' => today()->addDays(2)]);
        $data = ['quantity' => 50, 'operator_id' => $this->actors['operator']->id, 'start_date' => today(), 'due_date' => today()->addDays(2),
            'priority' => 'normal', 'quality_standard' => 'QC ketiga titik pemeriksaan.', 'qc_workflow' => 'three_checkpoints',
            'materials' => [['item_id' => $this->material->id, 'quantity' => 50]], 'stages' => ['Finishing pelipat', 'Sebelum packing']];
        $this->rejected(fn () => $this->production()->issue($need, $data, $this->token()));
        $data['stages'] = \App\Models\Stage::QC_CHECKPOINTS;
        $work = WorkOrder::findOrFail($this->production()->issue($need, $data, $this->token()));
        $this->assertSame(3, $work->stages->count());
        $this->assertSame(3, $work->stages->where('requires_qc', true)->count());
        $this->assertSame('Sebelum packing', $work->stages->last()->name);
    }

    public function test_snapshot_import_is_dry_run_then_idempotent_and_preserves_overrides_and_ledger(): void
    {
        $this->artisan('catalog:import')->assertExitCode(0);
        $this->assertDatabaseCount('barang', 2);
        $importer = new CatalogImport;
        $data = $importer->read(base_path('docs/data/taskainmurah-catalog.snapshot.json'));
        $counts = $importer->apply($data, $this->actors['admin']);
        $this->assertSame(109, $counts['created']);
        $item = Item::where('catalog_source_id', 'taskainmurah:183')->sole();
        $this->assertSame(950, $item->catalog_price);
        $this->assertNull($item->price_verified_at);
        $this->assertNull($item->stock_verified_at);
        $this->assertFalse($item->sale_verified);
        $item->update(['name' => 'Nama internal ditinjau', 'price' => 1200]);
        $this->assertSame(0, $importer->apply($data, $this->actors['admin'])['created']);
        $this->assertSame('Nama internal ditinjau', $item->fresh()->name);
        $this->assertEquals(1200, $item->fresh()->price);
        $this->assertDatabaseCount('barang', 111);
        $this->assertDatabaseCount('mutasi_persediaan', 2);
        $this->assertNull(Item::where('catalog_source_id', 'taskainmurah:112')->sole()->catalog_price);
        $this->assertSame(2, Item::whereRaw('LOWER(name) = ?', ['tb 1 g1'])->count());
    }

    public function test_import_permission_and_incomplete_product_cannot_bypass_sales_validation(): void
    {
        $this->actingAs($this->actors['sales'])->get(route('catalog.import'))->assertForbidden();
        $this->actingAs($this->actors['admin'])->get(route('catalog.import'))->assertOk()->assertSee('109');
        $importer = new CatalogImport;
        $importer->apply($importer->read(base_path('docs/data/taskainmurah-catalog.snapshot.json')), $this->actors['admin']);
        $item = Item::where('catalog_source_id', 'taskainmurah:183')->sole();
        $item->update(['price' => 950]);
        $this->rejected(fn () => $this->order(false, $item));
        $proposalId = (new Pricing($this->actors['assistant']))->propose($item->id, 1000, 'Harga diajukan perusahaan untuk uji.', $this->token());
        (new Pricing($this->actors['leader']))->decide(PriceProposal::findOrFail($proposalId), true, null, $this->token());
        (new Warehouse($this->actors['warehouse']))->adjust($item, 0, 60, 'Opname fisik simulasi enam puluh pcs.', $this->token());
        $this->assertTrue($item->fresh()->sale_verified);
        $this->assertNotNull($this->order(false, $item)->id);
        $this->actingAs($this->actors['sales'])->get(route('catalog'))->assertOk()->assertSee('Perlu verifikasi');
    }

    public function test_pickup_is_confirmed_by_warehouse_with_optional_proof_and_idempotent_stock(): void
    {
        $order = $this->order();
        $this->pay($order);
        $this->sales()->confirm($order, $this->token());
        $this->actingAs($this->actors['sales'])->post(route('orders.action', [$order, 'issue-pickup']), [
            'operation_token' => $this->token(),
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->actors['clerk'])->get(route('documents.show', ['pickup', $order->id]))
            ->assertOk()->assertSee('bukan bukti barang sudah diterima')->assertSee('Admin Penjualan penerbit: '.$this->actors['sales']->name);
        $this->assertEquals(100, $this->product->fresh()->stock);
        $data = ['operation_token' => $this->token(), 'recipient' => 'Penerima uji',
            'lines' => [['line_id' => $order->lines()->sole()->id, 'quantity' => 40]],
            'bukti_keluar' => UploadedFile::fake()->image('surat-jalan.png')];
        $this->post(route('warehouse.ship', $order), $data)->assertSessionHasNoErrors();
        $this->post(route('warehouse.ship', $order), $data)->assertSessionHasNoErrors();
        $shipment = $order->shipments()->sole();
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertNotNull($shipment->waktu_diterima);
        $this->assertEquals($this->actors['clerk']->id, $shipment->dikonfirmasi_oleh);
        $this->assertEquals(60, $this->product->fresh()->stock);
        $this->assertCount(1, Storage::disk('local')->files('warehouse-dispatch'));
        $this->get(route('warehouse.ship.proof', $shipment))->assertDownload();
        $this->get(route('documents.show', ['delivery', $shipment->id]))->assertOk()
            ->assertSee('Pelanggan atau perwakilan')->assertDontSee('Kurir perusahaan')->assertDontSee('Nomor resi');
        foreach ([['pickup', $order->id], ['delivery', $shipment->id]] as [$kind, $id]) {
            $this->get(route('documents.show', [$kind, $id, 'pdf' => 1]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
        $this->actingAs($this->actors['sales'])->post(route('shipments.received', $shipment))->assertForbidden();
    }

    public function test_pickup_authorization_preserves_issuer_and_issue_time_across_reprints(): void
    {
        $order = $this->order();
        $issueUrl = route('orders.action', [$order, 'issue-pickup']);
        $printUrl = route('documents.show', ['pickup', $order->id]);
        $issuer = User::create(['name' => 'Petugas Penerbit', 'email' => 'penerbit@affa.test', 'role' => 'sales', 'password' => 'test-password']);
        $this->actingAs($issuer)->post($issueUrl, ['operation_token' => $this->token()])->assertSessionHasErrors('operation');
        $this->pay($order);
        $this->sales()->confirm($order, $this->token());
        $this->actingAs($this->actors['clerk'])->post($issueUrl, ['operation_token' => $this->token()])->assertForbidden();
        $this->get($printUrl)->assertNotFound();

        $this->actingAs($issuer)->post($issueUrl, ['operation_token' => $this->token()])->assertSessionHasNoErrors();
        $authorization = $order->pickupAuthorization();
        $this->assertSame($issuer->id, $authorization->user_id);
        $this->assertEquals(100, $this->product->fresh()->stock);

        $this->travel(1)->day();
        $issuer->update(['name' => 'Nama petugas diperbarui']);
        $this->actingAs($this->actors['sales'])->post($issueUrl, ['operation_token' => $this->token()])->assertSessionHasNoErrors();
        $this->assertSame($authorization->id, $order->pickupAuthorization()->id);
        $this->actingAs($this->actors['clerk'])->get($printUrl)->assertOk()
            ->assertSee($authorization->data['number'])->assertSee('Admin Penjualan penerbit: Petugas Penerbit')
            ->assertSee('Tanggal terbit: '.$authorization->created_at->format('d/m/Y H:i'));

        $this->sales()->cancel($order, 'Pelanggan membatalkan pengambilan.', $this->token());
        $this->get($printUrl)->assertForbidden();
    }

    public function test_shared_schedule_rejects_collisions_and_sales_is_read_only(): void
    {
        $a = $this->order(true);
        $b = $this->order(true);

        // Sales cannot access /jadwal-produksi page or slot creation.
        $this->actingAs($this->actors['sales'])->get(route('schedule.index'))->assertForbidden();
        $this->actingAs($this->actors['sales'])->post(route('schedule.store'), [
            'operation_token' => $this->token(),
            'schedule_resource_id' => ScheduleResource::first()->id,
            'order_id' => $a->id,
            'start_date' => today()->addDay()->toDateString(),
            'end_date' => today()->addDays(3)->toDateString(),
            'material_due_date' => today()->addDay()->toDateString(),
            'reason' => 'Sales tidak boleh membuat jadwal',
        ])->assertForbidden();

        // Under capacity-based scheduling, overlapping orders are rejected when daily capacity is exceeded.
        $res = ScheduleResource::first();
        $res->update(['daily_capacity' => 50, 'overtime_limit' => 0, 'work_days' => [1, 2, 3, 4, 5, 6, 7], 'category_capacities' => ['paperbag' => 50, 'box' => 30, 'spunbond' => 40]]);
        $slot = $this->schedule($a, start: 1, end: 1);
        $this->assertSame('confirmed', $slot->status);
        $this->assertNull($slot->expires_at);
        $this->rejected(fn () => $this->schedule($b, start: 1, end: 1));
        $this->assertDatabaseCount('jadwal_produksi', 1);
        $res->update(['daily_capacity' => 1000, 'overtime_limit' => 200]);

        // Legacy tentative slot expired > 48h still cannot be confirmed.
        $legacy = ScheduleSlot::create([
            'schedule_resource_id' => ScheduleResource::first()->id,
            'order_id' => $b->id,
            'order_version' => $b->version,
            'start_date' => today()->addDays(6),
            'end_date' => today()->addDays(8),
            'material_due_date' => today()->addDays(6),
            'status' => 'tentative',
            'expires_at' => now()->addHour(),
            'reason' => 'Slot tentatif lama',
            'created_by' => $this->actors['production']->id,
        ]);
        $this->travel(49)->hours();
        $this->rejected(fn () => (new Scheduling($this->actors['production']))->decide($legacy, true, 'Slot diperiksa setelah kedaluwarsa.', $this->token()));
    }

    public function test_custom_agreement_and_confirmation_work_without_pre_spk_schedule(): void
    {
        $order = $this->order(true);
        $this->agree($order);
        $this->pay($order);
        $this->sales()->confirm($order, $this->token());
        $this->assertSame('confirmed', $order->fresh()->status);

        // Issuing SPK directly creates a confirmed ScheduleSlot linked to work_order_id.
        $need = $order->lines()->sole()->productionRequest;
        $work = WorkOrder::findOrFail($this->production()->issue($need, [
            'quantity' => 50,
            'operator_id' => $this->actors['operator']->id,
            'schedule_resource_id' => ScheduleResource::first()->id,
            'start_date' => today(),
            'due_date' => today()->addDays(2),
            'material_due_date' => today(),
            'priority' => 'normal',
            'quality_standard' => 'Ukuran, cetak dan kekuatan diperiksa.',
            'materials' => [['item_id' => $this->material->id, 'quantity' => 50]],
            'stages' => ['QC final'],
        ], $this->token()));

        $slot = ScheduleSlot::where('work_order_id', $work->id)->sole();
        $this->assertSame('confirmed', $slot->status);
        $this->assertSame($order->id, $slot->order_id);
        $this->rejected(fn () => (new Scheduling($this->actors['production']))->decide($slot, false, 'Dibatalkan tanpa tinjauan SPK.', $this->token()));
        // Warehouse no longer has access to /jadwal-produksi page; schedule deadlines are shown inside material handovers/SPK.
        $this->actingAs($this->actors['warehouse'])->get(route('schedule.index'))->assertForbidden();
    }

    public function test_material_prepare_dispatch_partial_receipt_is_two_party_and_idempotent(): void
    {
        $work = $this->work();
        $service = new MaterialHandover($this->actors['clerk']);
        $id = $service->prepare($work->materials()->sole(), 20, 'Siapkan fisik untuk pekerjaan besok.', $this->token());
        $transfer = MaterialTransfer::findOrFail($id);
        $this->assertEquals(100, $this->material->fresh()->stock);
        $this->actingAs($this->actors['operator'])->get(route('transfers.show', $transfer))->assertOk()->assertSee('Belum keluar');
        $token = $this->token();
        $service->dispatch($transfer, $token);
        $service->dispatch($transfer, $token);
        $this->assertEquals(80, $this->material->fresh()->stock);
        $this->rejected(fn () => $this->operator()->start($work->stages()->sole(), $this->token()));
        $line = $transfer->lines()->sole();
        $receive = new MaterialHandover($this->actors['operator']);
        $token = $this->token();
        $receive->receive($line, 18, 'Delapan belas diterima, dua masih dicari.', $token);
        $receive->receive($line, 18, 'Ulang karena jaringan.', $token);
        $this->assertEquals(2, $line->fresh()->remaining);
        $this->assertEquals(80, $this->material->fresh()->stock);
        $this->rejected(fn () => $receive->receive($line, 3, 'Melebihi sisa dua.', $this->token()));
        $receive->receive($line, 2, 'Dua susulan fisik diterima.', $this->token());
        $this->warehouse()->issueMaterial($work->materials()->sole(), 30, $this->token());
        $second = MaterialTransferLine::whereKeyNot($line->id)->sole();
        $receive->receive($second, 30, 'Sisa tiga puluh diterima.', $this->token());
        $this->assertSame('ready', $work->fresh()->status);
        $this->assertEquals(50, $this->material->fresh()->stock);
        $this->assertEquals(50, $work->materials()->sole()->accepted_initial);
        $this->rejected(fn () => $this->warehouse()->returnMaterial($work->materials()->sole(), 50, 'Mengembalikan sebelum mulai tanpa revisi.', $this->token()));
    }

    public function test_transfer_is_hidden_from_other_operator_and_warehouse_cannot_receive_for_production(): void
    {
        $work = $this->work();
        $this->warehouse()->issueMaterial($work->materials()->sole(), 50, $this->token());
        $line = MaterialTransferLine::sole();
        $other = User::create(['name' => 'Operator lain', 'email' => 'other@affa.test', 'role' => 'operator', 'password' => 'test-password']);
        $this->actingAs($other)->get(route('transfers.show', $line->transfer))->assertForbidden();
        $this->post(route('transfers.receive', $line), ['use_sample_proof' => '1', 'operation_token' => $this->token(), 'quantity' => 50, 'notes' => 'Menerima SPK orang lain.'])->assertForbidden();
        $this->actingAs($this->actors['clerk'])->post(route('transfers.receive', $line), ['use_sample_proof' => '1', 'operation_token' => $this->token(), 'quantity' => 50, 'notes' => 'Mengatasnamakan Produksi.'])->assertForbidden();
        $this->assertDatabaseCount('penerimaan_serah_bahan', 0);
    }

    public function test_daily_logs_and_qc_share_output_without_double_counting(): void
    {
        $work = $this->acceptedWork();
        $stage = $work->stages()->sole();
        $this->operator()->start($stage, $this->token());
        $start = now();
        $this->travel(2)->minutes();
        $this->operator()->logDaily($stage, ['target' => 50, 'quantity' => 20, 'started_at' => $start, 'finished_at' => now(), 'notes' => 'Dua puluh selesai, bahan diperiksa.'], $this->token());
        $this->operator()->logDaily($stage, ['target' => 30, 'quantity' => 30, 'started_at' => $start, 'finished_at' => now(), 'notes' => 'Tiga puluh berikutnya selesai.'], $this->token());
        $this->assertEquals(50, ProductionDailyLog::sum('quantity'));
        $this->rejected(fn () => $this->operator()->logDaily($stage, ['target' => 1, 'quantity' => 1, 'started_at' => $start, 'finished_at' => now(), 'notes' => 'Melebihi target.'], $this->token()));
        $this->operator()->submit($stage, 50, null, 'Lima puluh hasil unik diajukan.', $this->token());
        $this->assertEquals(50, DB::table('alokasi_log_produksi')->sum('quantity'));
        $this->assertEquals(0, ProductionDailyLog::with('allocations')->get()->sum('unsubmitted'));
        (new Production($this->actors['qc']))->inspect($stage->submissions()->sole(), ['passed' => 45, 'failed' => 5, 'defect' => 'Sobek', 'cause' => 'proses'], $this->token());
        $this->assertSame(45, $work->fresh()->final_passed);
    }

    public function test_output_requires_producer_document_and_actual_warehouse_receipt(): void
    {
        $work = $this->acceptedWork();
        $stage = $work->stages()->sole();
        $this->operator()->start($stage, $this->token());
        $this->operator()->submit($stage, 50, null, 'Hasil uji siap QC.', $this->token());
        (new Production($this->actors['qc']))->inspect($stage->submissions()->sole(), ['passed' => 50, 'failed' => 0], $this->token());
        $this->rejected(fn () => $this->warehouse()->receiveOutput($work, 50, 'Tanpa pengajuan Produksi.', $this->token()));
        $this->assertEquals(0, $work->productionRequest->item->fresh()->stock);
        $id = $this->operator()->handoverOutput($work, 50, 'Lima puluh fisik dikemas untuk Gudang.', $this->token());
        $this->assertEquals(0, $work->productionRequest->item->fresh()->stock);
        $this->warehouse()->receiveOutput($work, 20, 'Dua puluh diterima.', $this->token());
        $this->assertSame(30, OutputHandover::findOrFail($id)->remaining);
        $token = $this->token();
        $this->warehouse()->receiveOutput($work, 30, 'Sisa tiga puluh diterima.', $token);
        $this->warehouse()->receiveOutput($work, 30, 'Ulang jaringan.', $token);
        $this->assertEquals(50, $work->productionRequest->item->fresh()->stock);
        $this->assertEquals(50, $work->productionRequest->item->fresh()->reserved);
        $this->assertDatabaseCount('penerimaan_hasil_produksi', 2);
    }

    public function test_operational_documents_are_real_pdfs_and_access_is_checked(): void
    {
        $work = $this->acceptedWork();
        $order = $work->productionRequest->orderLine->order;
        foreach (['agreement' => $order->id, 'invoice' => $order->id] as $kind => $id) {
            $this->actingAs($this->actors['sales'])->get(route('documents.show', [$kind, $id, 'pdf' => 1]))
                ->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertSee('%PDF-', false);
            $this->actingAs($this->actors['operator'])->get(route('documents.show', [$kind, $id, 'pdf' => 1]))->assertForbidden();
        }
        $this->actingAs($this->actors['operator'])->get(route('documents.show', ['transfer', MaterialTransfer::sole()->id, 'pdf' => 1]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertSee('%PDF-', false);
    }

    public function test_partial_spks_share_the_source_slot_without_exceeding_order_quantity(): void
    {
        $first = $this->work(25);
        $data = ['quantity' => 25, 'operator_id' => $this->actors['operator']->id, 'start_date' => today(), 'due_date' => today()->addDays(2),
            'priority' => 'normal', 'quality_standard' => 'Standar mutu batch kedua.', 'materials' => [['item_id' => $this->material->id, 'quantity' => 25]], 'stages' => ['QC final']];
        $need = $first->productionRequest;
        $id = $this->production()->issue($need, $data, $this->token());
        $this->assertNotSame($first->id, $id);
        $this->assertEquals(50, $need->workOrders()->sum('quantity'));
        $this->assertDatabaseCount('jadwal_produksi', 1);
        $this->rejected(fn () => $this->production()->issue($need, array_replace($data, ['quantity' => 1]), $this->token()));
    }

    public function test_catalog_photos_are_local_and_untrusted_image_hosts_are_rejected(): void
    {
        $importer = new CatalogImport;
        $importer->apply($importer->read(base_path('docs/data/taskainmurah-catalog.snapshot.json')), $this->actors['admin']);
        $image = UploadedFile::fake()->image('source.jpg');
        Http::fake(['taskainmurah.com/*' => Http::response(file_get_contents($image->getRealPath()), 200)]);
        $this->artisan('catalog:photos', ['--limit' => 1])->assertExitCode(0);
        Http::assertNothingSent();
        $this->artisan('catalog:photos', ['--apply' => true, '--actor' => $this->actors['admin']->id, '--limit' => 1])->assertExitCode(0);
        $item = Item::where('catalog_source_id', 'taskainmurah:112')->sole();
        Storage::assertExists($item->photo_path);
        $this->actingAs($this->actors['sales'])->get(route('catalog.photo', $item))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($this->actors['operator'])->get(route('catalog.photo', $item))->assertForbidden();
        $metadata = $item->catalog_metadata;
        $metadata['image_url'] = 'https://127.0.0.1/private.jpg';
        $item->update(['photo_path' => null, 'catalog_metadata' => $metadata]);
        $this->artisan('catalog:photos', ['--apply' => true, '--actor' => $this->actors['admin']->id, '--limit' => 1])->assertExitCode(1);
        Http::assertSentCount(1);
    }

    public function test_only_production_can_register_a_separate_work_resource(): void
    {
        $data = ['operation_token' => $this->token(), 'name' => 'Lini potong uji', 'notes' => 'Resource yang dapat bekerja terpisah untuk simulasi.'];
        $this->actingAs($this->actors['sales'])->post(route('schedule.resource'), $data)->assertForbidden();
        $this->actingAs($this->actors['production'])->post(route('schedule.resource'), $data)->assertSessionHasNoErrors();
        $this->post(route('schedule.resource'), $data)->assertSessionHasErrors('name');
        $this->assertDatabaseCount('lini_produksi', 2);
    }

    public function test_new_operational_pages_respect_all_nine_role_permissions(): void
    {
        foreach ($this->actors as $actor) {
            $this->actingAs($actor)->get(route('schedule.index'))->assertStatus($actor->can('schedule.view') ? 200 : 403);
            $this->get(route('transfers.index'))->assertStatus($actor->can('transfers.view') ? 200 : 403);
            $this->get(route('catalog.import'))->assertStatus($actor->can('products.manage') ? 200 : 403);
            $this->get(route('master.index', 'products'))->assertStatus($actor->can('products.write') ? 200 : 403);
        }

        $catalog = $this->actingAs($this->actors['sales'])->get(route('catalog'))->assertOk();
        $catalog->assertSee('Tambah produk')
            ->assertDontSee('taskainmurah.com', false)
            ->assertDontSee('Tas Kain Murah');

        $this->post(route('master.save', 'products'), [
            'return' => 'catalog',
            'name' => 'Paperbag Baru Penjualan',
            'unit' => 'pcs',
            'color' => 'kraft',
            'active' => 1,
        ])->assertRedirect(route('catalog'));
        $created = Item::where('name', 'Paperbag Baru Penjualan')->sole();
        $this->assertMatchesRegularExpression('/^PRD-\d{6}$/', $created->code);
        $this->actingAs($this->actors['sales'])->post(route('master.save', ['products', $created->id]), [
            'return' => 'catalog',
            'name' => 'Paperbag Baru Penjualan Edit',
            'color' => 'cream',
            'active' => 1,
        ])->assertRedirect(route('catalog'));
        $this->assertSame('Paperbag Baru Penjualan Edit', $created->fresh()->name);
        $this->assertSame($created->code, $created->fresh()->code);
    }

    public function test_draft_design_is_versioned_and_not_silently_reused_after_revision(): void
    {
        $order = $this->order(true);
        $slot = $this->schedule($order);
        $this->actingAs($this->actors['sales'])->post(route('orders.design', $order), ['version' => 1, 'design' => UploadedFile::fake()->image('design.png')])->assertSessionHasNoErrors();
        $path = $order->fresh()->draft_design_path;
        Storage::assertExists($path);
        $this->get(route('documents.show', ['agreement', $order->id]))->assertOk()->assertSee('data:image/png;base64,', false)->assertSee('DRAF UNTUK PERSETUJUAN');
        $this->agree($order->fresh());
        $this->assertSame($path, Agreement::sole()->design_path);
        $this->sales()->revise($order, ['specification' => $order->specification, 'reason' => 'Perubahan logo sebelum produksi.'], $this->token());
        $this->assertNull($order->fresh()->draft_design_path);
        $this->assertDatabaseHas('kesepakatan_custom', ['order_id' => $order->id, 'version' => 1]);
        $this->assertDatabaseHas('jadwal_produksi', ['id' => $slot->id, 'status' => 'cancelled']);
        $this->get(route('documents.show', ['agreement', $order->id]))->assertOk()->assertSee('Belum diunggah');
    }

    public function test_failed_agreement_keeps_the_draft_design_and_cleans_only_new_uploads(): void
    {
        $order = $this->order(true);
        $this->actingAs($this->actors['sales'])->post(route('orders.design', $order), ['version' => 1, 'design' => UploadedFile::fake()->image('draft.png')])->assertSessionHasNoErrors();
        $path = $order->fresh()->draft_design_path;
        $this->sales()->cancel($order, 'Dibatalkan sebelum kesepakatan dicatat.', $this->token());
        $this->post(route('orders.action', [$order, 'agreement']), ['operation_token' => $this->token(),
            'channel' => 'Tatap muka', 'contact' => 'Pelanggan uji', 'agreed_at' => now()->toDateTimeString(),
            'proof' => UploadedFile::fake()->image('proof.png')])->assertSessionHasErrors('operation');
        Storage::assertExists($path);
        $this->assertSame($path, $order->fresh()->draft_design_path);
        $this->assertCount(0, Storage::files('agreements'));
        $this->assertDatabaseCount('kesepakatan_custom', 0);
    }

    public function test_prepared_material_can_be_voided_without_losing_history_or_changing_stock(): void
    {
        $work = $this->work();
        $service = new MaterialHandover($this->actors['clerk']);
        $transfer = MaterialTransfer::findOrFail($service->prepare($work->materials()->sole(), 20, 'Disiapkan untuk pemeriksaan.', $this->token()));
        $token = $this->token();
        $service->cancel($transfer, 'Jumlah persiapan akan disesuaikan.', $token);
        $service->cancel($transfer, 'Ulang permintaan karena jaringan.', $token);
        $this->assertSame('Dibatalkan', $transfer->fresh()->label);
        $this->assertEquals(100, $this->material->fresh()->stock);
        $this->rejected(fn () => $service->dispatch($transfer, $this->token()));
        $service->prepare($work->materials()->sole(), 50, 'Persiapan baru telah ditinjau.', $this->token());
        $this->assertDatabaseCount('serah_bahan', 2);
        $this->assertDatabaseCount('mutasi_persediaan', 2);
    }

    public function test_issuing_multiple_initial_materials_groups_them_into_one_stb_and_pdf(): void
    {
        $extraA = Item::create(['code' => 'LEM-GRP', 'name' => 'Lem box uji', 'kind' => 'material', 'unit' => 'kg', 'minimum' => 1, 'target' => 10]);
        $extraB = Item::create(['code' => 'TNT-GRP', 'name' => 'Tinta cetak uji', 'kind' => 'material', 'unit' => 'liter', 'minimum' => 1, 'target' => 10]);
        Ledger::move($this->actors['warehouse'], $extraA, 10, 'Saldo awal', 'INIT-LEM', $this->token());
        Ledger::move($this->actors['warehouse'], $extraB, 10, 'Saldo awal', 'INIT-TNT', $this->token());

        $order = $this->order(true);
        $this->schedule($order);
        $this->agree($order);
        $this->pay($order);
        $this->sales()->confirm($order, $this->token());

        $work = WorkOrder::findOrFail($this->production()->issue($order->lines()->sole()->productionRequest, [
            'quantity' => 50,
            'operator_id' => $this->actors['operator']->id,
            'start_date' => today(),
            'due_date' => today()->addDays(2),
            'priority' => 'normal',
            'quality_standard' => 'Ukuran, cetak dan kekuatan diperiksa.',
            'materials' => [
                ['item_id' => $this->material->id, 'quantity' => 50],
                ['item_id' => $extraA->id, 'quantity' => 1.25],
                ['item_id' => $extraB->id, 'quantity' => 0.5],
            ],
            'stages' => ['QC final'],
        ], $this->token()));

        foreach ($work->materials as $req) {
            $this->warehouse()->issueMaterial($req, (float) $req->quantity, $this->token());
        }

        $transfer = MaterialTransfer::where('work_order_id', $work->id)->sole();
        $this->assertCount(3, $transfer->lines);

        $this->actingAs($this->actors['production'])->get(route('transfers.show', $transfer))
            ->assertOk()
            ->assertSee($this->material->name)
            ->assertSee('Lem box uji')
            ->assertSee('Tinta cetak uji');

        $this->actingAs($this->actors['production'])->get(route('documents.show', ['transfer', $transfer->id]))
            ->assertOk()
            ->assertSee($this->material->name)
            ->assertSee('Lem box uji')
            ->assertSee('Tinta cetak uji');

        $pdf = $this->actingAs($this->actors['production'])->get(route('documents.show', ['transfer', $transfer->id, 'pdf' => 1]))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));

        // Kepala Produksi CANNOT confirm receipt on STB (only monitors); assigned Operator confirms
        $payload = [
            'use_sample_proof' => '1', 'operation_token' => $this->token(),
            'notes' => 'Ketiga bahan diterima sekaligus dalam kondisi baik.',
            'lines' => $transfer->fresh('lines')->lines->map(fn ($l) => [
                'line_id' => $l->id,
                'quantity' => (float) $l->remaining,
            ])->values()->all(),
        ];
        $this->actingAs($this->actors['production'])->post(route('transfers.receive-all', $transfer), $payload)
            ->assertForbidden();
        $this->actingAs($this->actors['operator'])->post(route('transfers.receive-all', $transfer), $payload)
            ->assertRedirect(route('transfers.show', $transfer));
        $this->actingAs($this->actors['operator'])->post(route('transfers.receive-all', $transfer), $payload)
            ->assertRedirect(route('transfers.show', $transfer));

        $this->assertSame('ready', $work->fresh()->status);
        $this->assertDatabaseCount('penerimaan_serah_bahan', 3);
    }
}

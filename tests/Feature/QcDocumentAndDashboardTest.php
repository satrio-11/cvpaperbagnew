<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\MaterialDelivery;
use App\Models\Order;
use App\Models\OutputHandover;
use App\Models\ProductionRequest;
use App\Models\QcInspection;
use App\Models\ScheduleResource;
use App\Models\Stage;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Ledger;
use App\Services\MaterialDeliveryService;
use App\Services\MaterialHandover;
use App\Services\Production;
use App\Services\Sales;
use App\Services\Warehouse;
use App\Support\Access;
use App\Support\OrderTimeline;
use App\Support\SampleQcProof;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class QcDocumentAndDashboardTest extends TestCase
{
    use RefreshDatabase;

    private array $users = [];
    private ScheduleResource $line;
    private Item $material;
    private Item $paperbag;
    private Item $box;
    private Customer $customer;
    private Supplier $supplier;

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

        $this->line = ScheduleResource::where('active', true)->orderBy('id')->first()
            ?? ScheduleResource::create(['name' => 'Lini Utama']);
        $this->line->update([
            'daily_capacity' => 1000,
            'overtime_limit' => 200,
            'work_days' => [1, 2, 3, 4, 5, 6],
            'category_capacities' => ['paperbag' => 1000, 'box' => 600, 'spunbond' => 800],
        ]);

        $this->customer = Customer::create(['name' => 'Toko Uji QC', 'address' => 'Jl. Pengujian No. 1']);
        $this->supplier = Supplier::create(['name' => 'PT Bahan Baku Uji', 'address' => 'Jl. Kertas No. 2']);
        $this->material = Item::create([
            'code' => 'BB-QC-01',
            'name' => 'Kertas Kraft 150 gsm',
            'kind' => 'material',
            'unit' => 'lembar',
            'minimum' => 200,
            'target' => 500,
            'supplier_id' => $this->supplier->id,
        ]);
        $this->paperbag = Item::create([
            'code' => 'PRD-QC-PB',
            'name' => 'Paperbag Tali Kur Uji',
            'kind' => 'product',
            'unit' => 'pcs',
            'price' => 4000,
            'stock' => 20,
            'minimum' => 50,
            'target' => 200,
            'active' => true,
        ]);
        $this->box = Item::create([
            'code' => 'PRD-QC-BX',
            'name' => 'Box Kue Tanpa Tali',
            'kind' => 'product',
            'unit' => 'pcs',
            'price' => 5000,
            'active' => true,
        ]);

        DB::transaction(function () {
            Ledger::move($this->users['warehouse'], $this->material, 5000, 'Saldo awal uji', 'OPEN', 'open-qc-doc');
        });

        Settings::put('company_name', 'CV Paperbag Abadi');
        Settings::put('company_address', 'Jl. Industri Kemasan No. 18, Jakarta');
        Settings::put('custom_price', 4000);
        Settings::put('discount_percent', 0);
        Settings::put('deposit_percent', 50);
    }

    private function tok(): string
    {
        return (string) Str::uuid();
    }

    private function createWorkOrder(Item $product, int $qty, array $spec = []): WorkOrder
    {
        $sales = new Sales($this->users['sales']);
        $due = today()->addDays(10);
        $orderId = $sales->create([
            'customer_id' => $this->customer->id,
            'type' => 'custom',
            'title' => $product->name.' Custom',
            'address' => 'Jl. Pengujian No. 1',
            'due_date' => $due->toDateString(),
            'delivery_method' => 'pickup',
            'shipping_fee' => 0,
            'produk_acuan_id' => $product->id,
            'quantity' => $qty,
            'unit_price' => (int) $product->price,
            'specification' => array_merge([
                'material' => 'Kraft cokelat',
                'grammage' => '150',
                'dimensions' => '25 x 10 x 30 cm',
                'print' => 'Sablon 1 warna',
                'handle' => 'Tali kur',
                'finishing' => 'Tanpa laminasi',
            ], $spec),
        ], $this->tok());
        $order = Order::findOrFail($orderId);
        $sales->agreement($order, [
            'channel' => 'WhatsApp',
            'contact' => 'PIC',
            'agreed_at' => now()->format('Y-m-d H:i:s'),
            'notes' => 'Disepakati.',
            'proof_path' => 'proofs/ag.png',
        ], $this->tok());
        $sales->payment($order->fresh(), [
            'amount' => $order->fresh()->confirmation_amount,
            'method' => 'transfer',
            'reference' => 'TRF-'.Str::upper(Str::random(5)),
            'paid_at' => now()->format('Y-m-d H:i:s'),
            'proof_path' => 'proofs/dp.png',
        ], $this->tok(), true);
        if ($order->fresh()->status !== 'confirmed') {
            $sales->confirm($order->fresh(), $this->tok());
        }
        $need = $order->fresh('lines.productionRequest')->lines->first()->productionRequest;

        $start = today()->addDay();
        $workId = (new Production($this->users['production']))->issue($need, [
            'quantity' => $qty,
            'operator_id' => $this->users['operator']->id,
            'schedule_resource_id' => $this->line->id,
            'priority' => 'normal',
            'quality_standard' => 'Standar uji QC lengkap',
            'start_date' => $start->toDateString(),
            'due_date' => $start->copy()->addDays(2)->toDateString(),
            'materials' => [['item_id' => $this->material->id, 'quantity' => $qty]],
        ], $this->tok());

        $work = WorkOrder::with('materials', 'stages')->findOrFail($workId);
        (new Warehouse($this->users['clerk']))->issueMaterial($work->materials->first(), $qty, $this->tok());
        $transfer = $work->fresh('materialTransfers.lines')->materialTransfers->first();
        (new MaterialHandover($this->users['operator']))->receive($transfer->lines->first(), $qty, 'Diterima', $this->tok());

        return $work->fresh('stages');
    }

    public function test_qc_preview_pdf_signed_proof_enforcement_and_official_document_lifecycle(): void
    {
        $work = $this->createWorkOrder($this->paperbag, 150);
        $stages = $work->stages->sortBy('position')->values();

        // Checkpoints: Potong & Cetak (non-QC), Finishing pelipat (QC), Finishing penali (QC), Sebelum packing (QC final)
        $this->assertSame(
            ['Potong & persiapan', 'Cetak', 'Finishing pelipat', 'Finishing penali', 'Sebelum packing'],
            $stages->pluck('name')->all()
        );
        $this->assertFalse($stages[0]->requires_qc);
        $this->assertFalse($stages[1]->requires_qc);
        $this->assertTrue($stages[2]->requires_qc);
        $this->assertTrue($stages[3]->requires_qc);
        $this->assertTrue($stages[4]->requires_qc && $stages[4]->is_final);

        $op = new Production($this->users['operator']);
        $op->start($stages[0], $this->tok());
        $op->submit($stages[0]->fresh(), 150, null, 'Potong', $this->tok());
        $op->start($stages[1], $this->tok());
        $op->submit($stages[1]->fresh(), 150, null, 'Cetak', $this->tok());
        $op->start($stages[2], $this->tok());
        $op->submit($stages[2]->fresh(), 150, null, 'Pelipat siap QC', $this->tok());

        $subPelipat = $stages[2]->fresh('submissions')->submissions->firstOrFail();

        // 1. Print preview BEFORE saving: zero DB inspection rows created, zero stock mutations
        $this->actingAs($this->users['qc'])
            ->get(route('quality.preview', $subPelipat).'?checked_qty=150&failed=5&defect=Lem+lepas&cause=proses&propose_scrap_qty=1')
            ->assertOk()
            ->assertSee('Lembar Hasil Pemeriksaan QC')
            ->assertSee('PRATINJAU DRAF (BELUM DISIMPAN)')
            ->assertSee('DRAF-QC (Pratinjau)')
            ->assertSee('145 pcs')
            ->assertSee('5 pcs')
            ->assertSee('96,7%');
        $this->assertDatabaseCount('pemeriksaan_qc', 0);

        // Preview PDF works directly without saving
        $previewPdf = $this->actingAs($this->users['qc'])
            ->get(route('quality.preview', $subPelipat).'?checked_qty=150&failed=5&defect=Lem+lepas&cause=proses&pdf=1')
            ->assertOk();
        $this->assertSame('application/pdf', $previewPdf->headers->get('Content-Type'));
        $this->assertDatabaseCount('pemeriksaan_qc', 0);

        // 2. Saving QC result WITHOUT signed proof is rejected
        $this->actingAs($this->users['qc'])
            ->post(route('quality.action', [$subPelipat, 'inspect']), [
                'operation_token' => $this->tok(),
                'checked_qty' => 100,
                'failed' => 5,
                'defect' => 'Lipatan miring',
                'cause' => 'proses',
            ])
            ->assertSessionHasErrors('bukti_qc');

        // 3. Operational mode rejects sample proof at both preview and submit
        config(['app.demo_mode' => false, 'app.expo_quick_login' => false]);
        $this->assertFalse(SampleQcProof::enabled());
        $this->actingAs($this->users['qc'])
            ->get(route('quality.sample-proof', $subPelipat))
            ->assertForbidden();
        $this->actingAs($this->users['qc'])
            ->post(route('quality.action', [$subPelipat, 'inspect']), [
                'operation_token' => $this->tok(),
                'checked_qty' => 100,
                'failed' => 0,
                'use_sample_proof' => 1,
            ])
            ->assertSessionHasErrors('bukti_qc');

        config(['app.demo_mode' => true, 'app.expo_quick_login' => true]);

        // 4. Stale sample snapshot (inputs changed after sample generation) is rejected on backend
        $staleSnap = json_encode([
            'checked_qty' => 100,
            'failed' => 0,
            'defect' => '',
            'cause' => '',
            'propose_scrap_qty' => 0,
        ]);
        $this->actingAs($this->users['qc'])
            ->post(route('quality.action', [$subPelipat, 'inspect']), [
                'operation_token' => $this->tok(),
                'checked_qty' => 100,
                'failed' => 5,
                'defect' => 'Lipatan miring',
                'cause' => 'proses',
                'use_sample_proof' => 1,
                'sample_snapshot' => $staleSnap,
            ])
            ->assertSessionHasErrors('bukti_qc');

        // 5. Partial inspection #1 (100 of 150 checked: 95 passed, 5 failed -> 3 rework, 2 scrap proposed) with dynamic sample proof
        $validSnap = json_encode([
            'checked_qty' => 100,
            'failed' => 5,
            'defect' => 'Lipatan miring',
            'cause' => 'proses',
            'propose_scrap_qty' => 2,
        ]);
        $token1 = $this->tok();
        $this->actingAs($this->users['qc'])
            ->post(route('quality.action', [$subPelipat, 'inspect']), [
                'operation_token' => $token1,
                'checked_qty' => 100,
                'failed' => 5,
                'defect' => 'Lipatan miring',
                'cause' => 'proses',
                'notes' => 'Perbaiki 3 pcs lipatan miring',
                'propose_scrap_qty' => 2,
                'scrap_reason' => 'Sudut robek permanen',
                'use_sample_proof' => 1,
                'sample_snapshot' => $validSnap,
                'from_queue' => 1,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('quality.index'));

        // Idempotent duplicate token does NOT create second inspection
        $this->actingAs($this->users['qc'])
            ->post(route('quality.action', [$subPelipat, 'inspect']), [
                'operation_token' => $token1,
                'checked_qty' => 100,
                'failed' => 5,
                'defect' => 'Lipatan miring',
                'cause' => 'proses',
                'propose_scrap_qty' => 2,
                'use_sample_proof' => 1,
                'sample_snapshot' => $validSnap,
            ]);
        $this->assertDatabaseCount('pemeriksaan_qc', 1);

        $insp1 = QcInspection::firstOrFail();
        $this->assertMatchesRegularExpression('/^QC-\d{4}-\d{4}$/', $insp1->number);
        $this->assertSame(50, (int) $insp1->remaining_after);
        $this->assertSame(3, (int) $insp1->rework_qty);
        $this->assertSame(2, (int) $insp1->scrap_proposed_qty);
        $this->assertNotNull($insp1->bukti_qc_path);
        Storage::disk('local')->assertExists($insp1->bukti_qc_path);

        // Partial queue remains 50 pcs
        $this->actingAs($this->users['qc'])
            ->get(route('quality.index'))
            ->assertOk()
            ->assertSee('50 pcs belum diperiksa');

        // Official saved document & PDF + role isolation
        $this->actingAs($this->users['qc'])
            ->get(route('documents.show', ['qc', $insp1->id]))
            ->assertOk()
            ->assertSee($insp1->number)
            ->assertSee('95 pcs')
            ->assertSee('95,0%')
            ->assertSee('50 pcs');
        $pdf1 = $this->actingAs($this->users['production'])
            ->get(route('documents.show', ['qc', $insp1->id, 'pdf' => 1]))
            ->assertOk();
        $this->assertSame('application/pdf', $pdf1->headers->get('Content-Type'));
        $this->actingAs($this->users['operator'])
            ->get(route('documents.show', ['qc', $insp1->id]))
            ->assertOk();

        $otherOperator = User::create([
            'name' => 'Operator Lain',
            'email' => 'other-op@paperbag.test',
            'role' => 'operator',
            'password' => 'PaperbagDemo!2026',
            'active' => true,
        ]);
        $this->actingAs($otherOperator)->get(route('documents.show', ['qc', $insp1->id]))->assertForbidden();
        $this->actingAs($this->users['sales'])->get(route('documents.show', ['qc', $insp1->id]))->assertForbidden();
        $this->actingAs($this->users['warehouse'])->get(route('documents.show', ['qc', $insp1->id]))->assertForbidden();
        $this->actingAs($this->users['sales'])->get(route('attachments.show', ['qc-proof', $insp1->id]))->assertForbidden();

        // History page shows 7 columns & Detail QC + Lihat bukti
        $this->actingAs($this->users['qc'])
            ->get(route('quality.index', ['history' => 1]))
            ->assertOk()
            ->assertSee($insp1->number)
            ->assertSee('Detail QC')
            ->assertSee('Lihat bukti');

        // Partial inspection #2 with uploaded PDF proof (remaining 50 all pass)
        $this->actingAs($this->users['qc'])
            ->post(route('quality.action', [$subPelipat, 'inspect']), [
                'operation_token' => $this->tok(),
                'checked_qty' => 50,
                'failed' => 0,
                'bukti_qc' => UploadedFile::fake()->create('hasil-qc-50.pdf', 64, 'application/pdf'),
                'from_queue' => 1,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('quality.index'));

        // Legacy inspection without proof remains readable without forcing re-inspection
        $legacy = QcInspection::create([
            'qc_submission_id' => $subPelipat->id,
            'number' => null,
            'passed' => 10,
            'failed' => 0,
            'bukti_qc_path' => null,
            'inspected_by' => $this->users['qc']->id,
        ]);
        $this->actingAs($this->users['qc'])
            ->get(route('quality.index', ['history' => 1]))
            ->assertOk()
            ->assertSee('Arsip lama');
        $this->actingAs($this->users['qc'])
            ->get(route('documents.show', ['qc', $legacy->id]))
            ->assertOk()
            ->assertSee('Arsip pemeriksaan QC historis');
    }

    public function test_box_without_handle_omits_penali_and_keeps_qc_final(): void
    {
        $work = $this->createWorkOrder($this->box, 60, [
            'material' => 'Duplex 350 gsm',
            'grammage' => '350',
            'handle' => 'Tanpa tali',
        ]);
        $names = $work->stages->pluck('name')->all();
        $this->assertNotContains('Finishing penali', $names);
        $final = $work->stages->sortBy('position')->last();
        $this->assertTrue($final->is_final);
        $this->assertTrue($final->requires_qc);
    }

    public function test_all_nine_role_dashboards_render_accurately_and_match_filtered_lists(): void
    {
        // Setup: 1 active work order with 1 QC submission (40 pcs), 1 collective material delivery, and 1 draft material PO
        $work = $this->createWorkOrder($this->paperbag, 40);
        $stages = $work->stages->sortBy('position')->values();
        $op = new Production($this->users['operator']);
        $op->start($stages[0], $this->tok());
        $op->submit($stages[0]->fresh(), 40, null, 'Potong', $this->tok());
        $op->start($stages[1], $this->tok());
        $op->submit($stages[1]->fresh(), 40, null, 'Cetak', $this->tok());
        $op->start($stages[2], $this->tok());
        $op->submit($stages[2]->fresh(), 40, null, 'Pelipat', $this->tok());

        // Add another SPK waiting collective delivery to test Warehouse/Clerk collective delivery differentiation
        $need2 = ProductionRequest::create([
            'number' => 'RST-DASH-02',
            'type' => 'restock',
            'item_id' => $this->paperbag->id,
            'quantity' => 50,
            'due_date' => today()->addDays(6),
        ]);
        $w2Id = (new Production($this->users['production']))->issue($need2, [
            'quantity' => 50,
            'operator_id' => $this->users['operator']->id,
            'schedule_resource_id' => $this->line->id,
            'priority' => 'normal',
            'quality_standard' => 'Standar uji',
            'start_date' => today()->addDay()->toDateString(),
            'due_date' => today()->addDays(3)->toDateString(),
            'materials' => [['item_id' => $this->material->id, 'quantity' => 50]],
        ], $this->tok());
        $w2 = WorkOrder::findOrFail($w2Id);

        (new MaterialDeliveryService($this->users['warehouse']))->schedule([
            'scheduled_date' => today()->addDay()->toDateString(),
            'scheduled_time' => '09:00',
            'assigned_to' => $this->users['clerk']->id,
            'work_order_ids' => [$w2->id],
        ], $this->tok());

        // QC dashboard: 1 pengajuan · 40 pcs belum diperiksa (not mixing 40 as submission count!)
        $this->actingAs($this->users['qc'])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeTextInOrder(['Menunggu pemeriksaan', '1', '40 pcs belum diperiksa'])
            ->assertSee('Antrean pemeriksaan aktif')
            ->assertDontSee('Stok di bawah minimum');

        // Sales dashboard: Custom dalam produksi
        $this->actingAs($this->users['sales'])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Custom dalam produksi')
            ->assertDontSee(route('schedule.index'));

        // Production dashboard: capacity & filtered link consistency
        $this->actingAs($this->users['production'])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Beban lini hari ini:')
            ->assertSee('status=active');
        $this->actingAs($this->users['production'])
            ->get(route('production.index', ['status' => 'active']))
            ->assertOk()
            ->assertSee($work->number);

        // Operator dashboard: scoped to own SPKs
        $this->actingAs($this->users['operator'])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Bahan menunggu diterima')
            ->assertSee('Pekerjaan siap dimulai')
            ->assertSee('Pekerjaan sedang berjalan');

        // Warehouse dashboard: collective delivery distinct from SPK count
        $this->actingAs($this->users['warehouse'])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Bahan belum dijadwalkan')
            ->assertSeeTextInOrder(['Pengiriman terjadwal', '1', '1 SPK', 'Hasil siap diterima']);

        // Clerk dashboard: assigned collective delivery
        $this->actingAs($this->users['clerk'])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeTextInOrder(['Pengiriman ditugaskan', '1', '1 SPK', 'Hasil siap diterima']);

        // Assistant & Leader dashboards
        $this->actingAs($this->users['assistant'])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Pekerjaan Asisten Pimpinan')
            ->assertSee('Pengadaan tunggu keputusan');

        $this->actingAs($this->users['leader'])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Ringkasan Pimpinan')
            ->assertSee('Status operasional')
            ->assertSee('First-Pass Yield QC');

        // Admin dashboard
        $this->actingAs($this->users['admin'])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Ringkasan Admin Sistem')
            ->assertSee('Distribusi pengguna per peran');
    }

    public function test_production_completion_pickup_request_proof_and_warehouse_receipt_flow(): void
    {
        $work = $this->createWorkOrder($this->box, 50, [
            'material' => 'Duplex 350 gsm',
            'grammage' => '350',
            'handle' => 'Tanpa tali',
        ]);
        $stages = $work->stages->sortBy('position')->values();
        $op = new Production($this->users['operator']);
        foreach ($stages as $st) {
            $op->start($st->fresh(), $this->tok());
            $op->submit($st->fresh(), 50, null, 'Selesai tahap '.$st->name, $this->tok());
            if ($st->requires_qc) {
                $sub = \App\Models\QcSubmission::where('stage_id', $st->id)->latest('id')->firstOrFail();
                $this->actingAs($this->users['qc'])
                    ->post(route('quality.action', [$sub, 'inspect']), [
                        'operation_token' => $this->tok(),
                        'checked_qty' => 50,
                        'failed' => 0,
                        'bukti_qc' => UploadedFile::fake()->image('qc-pass.png', 200, 120),
                        'from_queue' => 1,
                    ])
                    ->assertSessionHasNoErrors();
            }
        }

        // Right after final QC passes: goods stay in Production waiting STH pickup request
        $work->refresh();
        $timelineBefore = OrderTimeline::forProduction($work->productionRequest->loadMissing(['workOrders.stages.submissions', 'workOrders.materials.transferLines.receipts', 'workOrders.outputHandovers.receipts', 'orderLine.order']));
        $this->assertSame('Di area Produksi · Ajukan jemput', $timelineBefore[4]['detail']);

        $this->actingAs($this->users['operator'])
            ->get(route('production.show', $work))
            ->assertOk()
            ->assertSee('Ajukan jemput Gudang')
            ->assertSee('Bukti serah hasil')->assertSee('Catatan (opsional)')
            ->assertDontSee('Tanda tangan penyerah Produksi')
            ->assertDontSee('Pratinjau &amp; contoh bukti STH', false)
            ->assertDontSee('Alur penjemputan hasil (STH)')
            ->assertDontSee('Pratinjau langsung input Anda')
            ->assertDontSee('Terbitkan STH');

        $this->actingAs($this->users['clerk'])
            ->get(route('warehouse.tasks', ['group' => 'in', 'tab' => 'produksi']))
            ->assertOk()
            ->assertSee('Menunggu pengajuan')
            ->assertDontSee('dialog-wh-sth-'.$work->id, false);

        // Demo sample handover proofs enabled vs rejected in non-demo env
        config(['app.demo_mode' => true]);
        $pickupSamplePng = $this->actingAs($this->users['operator'])
            ->get(route('production.output.sample-proof', $work).'?quantity=50')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->getContent();
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($pickupSamplePng, 0, 8));
        $receiptSamplePng = $this->actingAs($this->users['clerk'])
            ->get(route('warehouse.output.sample-proof', $work).'?quantity=50')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->getContent();
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($receiptSamplePng, 0, 8));

        config(['app.demo_mode' => false, 'app.expo_quick_login' => false]);
        $this->actingAs($this->users['operator'])
            ->get(route('production.output.sample-proof', $work))
            ->assertForbidden();
        $this->actingAs($this->users['operator'])
            ->post(route('production.output', $work), [
                'operation_token' => $this->tok(),
                'quantity' => 50,
                'notes' => 'Rak Produksi Zona B · 50 pcs dikemas rapi siap jemput.',
                'use_sample_proof' => 1,
            ])
            ->assertSessionHasErrors('bukti_serah');
        $this->actingAs($this->users['clerk'])
            ->get(route('warehouse.output.sample-proof', $work))
            ->assertForbidden();

        config(['app.demo_mode' => true]);
        // Tanpa bukti ditolak; catatan boleh kosong.
        $this->actingAs($this->users['operator'])
            ->post(route('production.output', $work), ['operation_token' => $this->tok(), 'quantity' => 50])
            ->assertSessionHasErrors('bukti_serah')->assertSessionDoesntHaveErrors('notes');
        $this->assertDatabaseCount('serah_hasil_produksi', 0);

        // Operator / Production submits completion & pickup proof (STH) using demo sample proof (two-party agreement)
        $this->actingAs($this->users['operator'])
            ->post(route('production.output', $work), [
                'operation_token' => $this->tok(),
                'quantity' => 50,
                'notes' => 'Rak Produksi Zona B · 50 pcs dikemas rapi siap jemput.',
                'use_sample_proof' => 1,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $handover = OutputHandover::where('work_order_id', $work->id)->firstOrFail();
        $this->assertNotNull($handover->bukti_serah_path);

        $this->actingAs($this->users['clerk'])
            ->get(route('attachments.show', ['handover-proof', $handover->id, 'preview' => 1]))
            ->assertOk();
        $this->actingAs($this->users['clerk'])
            ->get(route('warehouse.tasks', ['group' => 'in', 'tab' => 'produksi']))
            ->assertOk()
            ->assertSee($handover->number)
            ->assertSee('Bukti jemput Produksi')
            ->assertSee('Konfirmasi penerimaan');

        $timelinePendingPickup = OrderTimeline::forProduction($work->fresh()->productionRequest->loadMissing(['workOrders.stages.submissions', 'workOrders.materials.transferLines.receipts', 'workOrders.outputHandovers.receipts', 'orderLine.order']));
        $this->assertStringContainsString('Menunggu Gudang jemput', $timelinePendingPickup[4]['detail']);

        // Clerk picks up and confirms physical receipt with receipt proof
        $this->actingAs($this->users['clerk'])
            ->post(route('warehouse.output', $work), [
                'operation_token' => $this->tok(),
                'quantity' => 50,
                'notes' => 'Dijemput dari area Produksi dan diterima baik di rak Gudang.',
                'bukti_terima' => UploadedFile::fake()->image('bukti-terima-gudang.png', 240, 160),
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(50, $work->fresh()->received);
        $customItem = $work->productionRequest->item->fresh();
        $this->assertSame(50.0, (float) $customItem->stock);
        $this->assertSame(50.0, (float) $customItem->reserved);
        $timelineDone = OrderTimeline::forProduction($work->fresh()->productionRequest->loadMissing(['workOrders.stages.submissions', 'workOrders.materials.transferLines.receipts', 'workOrders.outputHandovers.receipts', 'orderLine.order']));
        $this->assertSame('50/50 pcs diterima Gudang', $timelineDone[4]['detail']);
    }

    public function test_qc_templates_multi_defect_rework_loop_and_scrap_replacement_with_and_without_extra_material(): void
    {
        // 1. Spunbond custom SPK only exposes spunbond defects (no penali or paper-specific folding defects)
        $spunWork = $this->createWorkOrder($this->paperbag, 30, [
            'material' => 'Spunbond',
            'grammage' => '75',
            'handle' => 'Pegangan spunbond',
            'finishing' => 'Jahit rapi',
        ]);
        $spunStage = $spunWork->stages->where('requires_qc', true)->first();
        $this->assertContains('Jahitan tidak rapi.', \App\Support\QcTemplates::defectsFor($spunStage, $spunWork));
        $this->assertNotContains('Tali longgar.', \App\Support\QcTemplates::defectsFor($spunStage, $spunWork));

        // 2. Standard Paperbag SPK: verify template filtering & full combination flow
        $work = $this->createWorkOrder($this->paperbag, 60);
        $stages = $work->stages->sortBy('position')->values();
        $op = new Production($this->users['operator']);
        $op->start($stages[0], $this->tok());
        $op->submit($stages[0]->fresh(), 60, null, 'Potong', $this->tok());
        $op->start($stages[1], $this->tok());
        $op->submit($stages[1]->fresh(), 60, null, 'Cetak', $this->tok());
        $op->start($stages[2], $this->tok());
        $op->submit($stages[2]->fresh(), 60, null, 'Lipat 60 pcs', $this->tok());

        $pelipatSub = \App\Models\QcSubmission::where('stage_id', $stages[2]->id)->sole();

        // Queue renders dynamic defect templates & cause options cleanly without duplicate repair/scrap reason dropdowns
        $this->actingAs($this->users['qc'])
            ->get(route('quality.index'))
            ->assertOk()
            ->assertSee('Lipatan tidak rapi.')
            ->assertSee('Kesalahan proses pengerjaan')
            ->assertDontSee('Instruksi perbaikan')
            ->assertDontSee('Pilih alasan usulan rusak permanen');

        // Validation: scrap > failed rejected; scrap > 0 derives scrap_reason from unified Jenis cacat (including Lainnya)
        $this->actingAs($this->users['qc'])
            ->post(route('quality.action', [$pelipatSub, 'inspect']), [
                'operation_token' => $this->tok(),
                'checked_qty' => 60,
                'failed' => 6,
                'defect_choices' => ['Lipatan tidak rapi.', 'Kertas sobek.'],
                'cause' => 'proses',
                'propose_scrap_qty' => 8,
                'use_sample_proof' => 1,
            ])
            ->assertSessionHasErrors('propose_scrap_qty');

        // Combined inspection: 60 checked -> 50 passed, 10 failed (7 rework, 3 scrap proposed), multi-defect (using Lainnya)
        $this->actingAs($this->users['qc'])
            ->post(route('quality.action', [$pelipatSub, 'inspect']), [
                'operation_token' => $this->tok(),
                'checked_qty' => 60,
                'failed' => 10,
                'defect_choices' => ['Lipatan tidak rapi.', 'Lainnya.'],
                'defect_other' => 'Material sobek tidak dapat dipulihkan.',
                'cause' => 'proses',
                'propose_scrap_qty' => 3,
                'use_sample_proof' => 1,
            ])
            ->assertSessionHasNoErrors();

        $inspCombined = \App\Models\QcInspection::latest('id')->firstOrFail();
        $this->assertStringContainsString('Material sobek tidak dapat dipulihkan.', (string) $inspCombined->scrap_reason);

        // Operator rework list displays exact SPK, stage, qty (7) & defect
        $this->actingAs($this->users['operator'])
            ->get(route('production.index'))
            ->assertOk()
            ->assertSee('Perlu perbaikan (rework QC)')
            ->assertSee($work->number)
            ->assertSee('7 pcs')
            ->assertSee('Lipatan tidak rapi.');

        // Next stage only unlocks 50 passed units (not the 10 failed!)
        $this->assertSame(50, $work->fresh()->stageCapacity($stages[3]));

        // Operator submits rework 7 pcs -> QC ulang fails 2 pcs again (5 passed, 2 rework) -> second rework succeeds
        $op->submit($stages[2]->fresh(), 7, $pelipatSub->id, 'Rework batch 1', $this->tok());
        $rework1 = \App\Models\QcSubmission::where('parent_id', $pelipatSub->id)->sole();
        $this->actingAs($this->users['qc'])
            ->post(route('quality.action', [$rework1, 'inspect']), [
                'operation_token' => $this->tok(),
                'checked_qty' => 7,
                'failed' => 2,
                'defect_choices' => ['Lem kurang kuat atau terlepas.'],
                'cause' => 'perakitan',
                'notes' => 'Lakukan pengeleman ulang dan pastikan sambungan melekat kuat.',
                'propose_scrap_qty' => 0,
                'use_sample_proof' => 1,
            ])
            ->assertSessionHasNoErrors();
        $this->assertSame(55, $stages[2]->fresh()->passed);

        $op->submit($stages[2]->fresh(), 2, $rework1->id, 'Rework batch 2', $this->tok());
        $rework2 = \App\Models\QcSubmission::where('parent_id', $rework1->id)->sole();
        $this->actingAs($this->users['qc'])
            ->post(route('quality.action', [$rework2, 'inspect']), [
                'operation_token' => $this->tok(),
                'checked_qty' => 2,
                'failed' => 0,
                'use_sample_proof' => 1,
            ])
            ->assertSessionHasNoErrors();
        $this->assertSame(57, $stages[2]->fresh()->passed);

        // Kepala Produksi accepts 3 pcs permanent scrap -> Dashboard shows target shortage & SPK replacement banner
        $this->actingAs($this->users['production'])
            ->post(route('quality.action', [$pelipatSub->fresh(), 'decide']), [
                'operation_token' => $this->tok(),
                'decision' => 'accept',
                'reason' => 'Tiga unit robek tidak layak diperbaiki',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(3, $work->fresh()->unplanned_replacement);
        $this->actingAs($this->users['production'])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('3 pcs kekurangan target pengganti');

        // Scenario A: Replacement using leftover production area materials (no extra material requested)
        $this->actingAs($this->users['production'])
            ->post(route('production.replacement', $work), [
                'operation_token' => $this->tok(),
                'quantity' => 1,
                'reason' => 'Pakai sisa kertas di area produksi untuk 1 pcs pengganti.',
            ])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $work->fresh()->replacement_quantity);
        $this->assertSame(2, $work->fresh()->unplanned_replacement);

        // Scenario B: Request additional material from Warehouse for the remaining 2 pcs, Warehouse issues, then authorize replacement
        $this->actingAs($this->users['production'])
            ->post(route('production.material.request', $work), [
                'operation_token' => $this->tok(),
                'item_id' => $this->material->id,
                'quantity' => 2,
                'stage_id' => $stages[2]->id,
                'reason' => 'scrap',
                'qc_submission_id' => $pelipatSub->id,
                'notes' => 'Tambahan 2 lembar untuk 2 pcs pengganti.',
            ])
            ->assertSessionHasNoErrors();

        // While material addition not yet issued, authorizing replacement fails cleanly
        $this->actingAs($this->users['production'])
            ->post(route('production.replacement', $work), [
                'operation_token' => $this->tok(),
                'quantity' => 2,
                'reason' => 'Belum ada bahan tambahan',
            ]);
        $this->assertSame(1, $work->fresh()->replacement_quantity);

        $addition = $work->fresh()->materialAdditions()->where('reason', 'scrap')->latest('id')->firstOrFail();
        (new Warehouse($this->users['clerk']))->issueAddition($addition, 2, $this->tok(), ['notes' => 'Serah tambahan 2 lembar']);
        $line = \App\Models\MaterialTransferLine::where('material_addition_id', $addition->id)->sole();
        (new \App\Services\MaterialHandover($this->users['operator']))->receive($line, 2, 'Diterima operator', $this->tok());

        $this->actingAs($this->users['production'])
            ->post(route('production.replacement', $work), [
                'operation_token' => $this->tok(),
                'quantity' => 2,
                'reason' => 'Bahan tambahan diterima, lanjut 2 pcs pengganti.',
            ])
            ->assertSessionHasNoErrors();
        $this->assertSame(3, $work->fresh()->replacement_quantity);
        $this->assertSame(0, $work->fresh()->unplanned_replacement);
    }

    public function test_sth_pickup_is_blocked_while_units_are_held_or_below_target_until_exact_target_passes(): void
    {
        $work = $this->createWorkOrder($this->paperbag, 150);
        $stages = $work->stages->sortBy('position')->values();
        $op = new Production($this->users['operator']);

        // Potong & Cetak: 150 pcs
        foreach ([$stages[0], $stages[1]] as $nonQc) {
            $op->start($nonQc->fresh(), $this->tok());
            $op->submit($nonQc->fresh(), 150, null, 'Selesai '.$nonQc->name, $this->tok());
        }

        // Finishing pelipat: 150 submitted -> 148 passed, 2 failed & proposed scrap (held!)
        $pelipat = $stages[2]->fresh();
        $op->start($pelipat, $this->tok());
        $op->submit($pelipat, 150, null, 'Setor 150 pcs pelipat', $this->tok());
        $pelipatSub = \App\Models\QcSubmission::where('stage_id', $pelipat->id)->sole();
        $this->actingAs($this->users['qc'])
            ->post(route('quality.action', [$pelipatSub, 'inspect']), [
                'operation_token' => $this->tok(),
                'checked_qty' => 150,
                'failed' => 2,
                'defect_choices' => ['Kertas sobek.'],
                'cause' => 'mesin',
                'propose_scrap_qty' => 2,
                'use_sample_proof' => 1,
            ])
            ->assertSessionHasNoErrors();

        // Finishing penali & Sebelum packing: 148 pcs pass final QC (while 2 are still held in stage 3!)
        foreach ([$stages[3], $stages[4]] as $nextQc) {
            $op->start($nextQc->fresh(), $this->tok());
            $op->submit($nextQc->fresh(), 148, null, 'Setor 148 pcs', $this->tok());
            $sub = \App\Models\QcSubmission::where('stage_id', $nextQc->id)->latest('id')->firstOrFail();
            $this->actingAs($this->users['qc'])
                ->post(route('quality.action', [$sub, 'inspect']), [
                    'operation_token' => $this->tok(),
                    'checked_qty' => 148,
                    'failed' => 0,
                    'use_sample_proof' => 1,
                ])
                ->assertSessionHasNoErrors();
        }

        $work->refresh();
        $this->assertSame(148, $work->final_passed);
        $this->assertFalse($work->isReadyForOutputHandover());
        $this->assertSame(0, $work->handover_available);

        // Kepala Produksi sees Minta bahan tambahan in top banner and multi-material table without warehouse stock or clutter texts
        $this->actingAs($this->users['production'])
            ->get(route('production.show', $work))
            ->assertOk()
            ->assertSee('Tinjau hasil QC')
            ->assertSee('Minta bahan tambahan')
            ->assertSee('items[0][quantity]', false)
            ->assertDontSee('Rencana SPK')
            ->assertDontSee('Kebutuhan pengganti')
            ->assertDontSee('Hasil QC (opsional)')
            ->assertDontSee('Acuan untuk pengganti yang belum direncanakan')
            ->assertDontSee('Cari bahan tambahan')
            ->assertDontSee('· tersedia ');

        // Multi-material batch submission works in one POST (skips 0 qty)
        $extraMat = Item::create(['code' => 'BB-QC-02', 'name' => 'Lem Uji', 'kind' => 'material', 'unit' => 'kg']);
        $this->actingAs($this->users['production'])
            ->post(route('production.material.request', $work), [
                'operation_token' => $this->tok(),
                'stage_id' => $pelipat->id,
                'reason' => 'scrap',
                'notes' => 'Tambahan dua bahan sekaligus',
                'items' => [
                    ['item_id' => $this->material->id, 'quantity' => 2],
                    ['item_id' => $extraMat->id, 'quantity' => 0],
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->assertDatabaseHas('tambahan_bahan_spk', ['stage_id' => $pelipat->id, 'quantity' => 2, 'reason' => 'scrap']);
        $this->assertDatabaseCount('tambahan_bahan_spk', 1);
        $addCreated = \App\Models\MaterialAddition::firstOrFail();
        (new Production($this->users['production']))->cancelMaterial($addCreated, 'Batal agar lanjut skenario utama', $this->tok());

        // Operator CANNOT request STH pickup at 148/150 while 2 pcs are held
        $this->actingAs($this->users['operator'])
            ->get(route('production.show', $work))
            ->assertOk()
            ->assertDontSee('dialog-create-sth')
            ->assertDontSee('Ajukan jemput Gudang');

        $timelineHeld = OrderTimeline::forProduction($work->productionRequest->loadMissing(['workOrders.stages.submissions', 'workOrders.materials.transferLines.receipts', 'workOrders.outputHandovers.receipts', 'orderLine.order']));
        $this->assertSame('blocked', $timelineHeld[3]['state']);
        $this->assertSame('2 pcs usulan rusak permanen', $timelineHeld[3]['detail']);
        $this->assertSame('waiting', $timelineHeld[4]['state']);
        $this->assertSame('Menunggu target lengkap (148/150 pcs)', $timelineHeld[4]['detail']);

        $this->actingAs($this->users['operator'])
            ->post(route('production.output', $work), [
                'operation_token' => $this->tok(),
                'quantity' => 148,
                'notes' => 'Mencoba kirim 148 pcs sebelum lengkap.',
                'use_sample_proof' => 1,
            ])
            ->assertSessionHasErrors('operation');

        // Resolve held 2 pcs: Kepala Produksi accepts scrap -> authorizes 2 replacements -> completes all 5 stages -> 150/150
        $this->actingAs($this->users['production'])
            ->post(route('quality.action', [$pelipatSub->fresh(), 'decide']), [
                'operation_token' => $this->tok(),
                'decision' => 'accept',
                'reason' => 'Dua unit robek mesin, diganti.',
            ])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->users['production'])
            ->post(route('production.replacement', $work->fresh()), [
                'operation_token' => $this->tok(),
                'quantity' => 2,
                'reason' => 'Gunakan sisa lembar cadangan di produksi.',
            ])
            ->assertSessionHasNoErrors();

        foreach ($stages as $st) {
            $op->submit($st->fresh(), 2, null, 'Pengganti 2 pcs', $this->tok());
            if ($st->requires_qc) {
                $sub = \App\Models\QcSubmission::where('stage_id', $st->id)->whereNull('parent_id')->latest('id')->firstOrFail();
                $this->actingAs($this->users['qc'])
                    ->post(route('quality.action', [$sub, 'inspect']), [
                        'operation_token' => $this->tok(),
                        'checked_qty' => 2,
                        'failed' => 0,
                        'use_sample_proof' => 1,
                    ])
                    ->assertSessionHasNoErrors();
            }
        }

        $work->refresh();
        $this->assertSame(150, $work->final_passed);
        $this->assertTrue($work->isReadyForOutputHandover());
        $this->assertSame(150, $work->handover_available);

        // Now STH pickup unlocks for exact 150 pcs
        $this->actingAs($this->users['operator'])
            ->get(route('production.show', $work))
            ->assertOk()
            ->assertSee('Ajukan jemput Gudang')
            ->assertSee('dialog-create-sth');
    }
}

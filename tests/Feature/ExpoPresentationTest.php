<?php

namespace Tests\Feature;

use App\Models\Agreement;
use App\Models\Bom;
use App\Models\Customer;
use App\Models\Item;
use App\Models\MaterialReturn;
use App\Models\MaterialReturnReceipt;
use App\Models\MaterialTransfer;
use App\Models\MaterialTransferReceipt;
use App\Models\Order;
use App\Models\OutputHandover;
use App\Models\OutputReceipt;
use App\Models\ProductionRequest;
use App\Models\QcSubmission;
use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use App\Models\Shipment;
use App\Models\Stage;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Ledger;
use App\Services\Production;
use App\Services\Sales;
use App\Services\Scheduling;
use App\Support\Access;
use App\Support\Settings;
use App\Support\SignatureStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ExpoPresentationTest extends TestCase
{
    use RefreshDatabase;

    private array $users = [];

    private User $operatorOther;

    private Customer $customer;

    private Item $sheet;

    private Item $product;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        foreach (Access::ROLES as $role => $label) {
            $this->users[$role] = User::create([
                'name' => $label,
                'email' => $role.'@paperbag.test',
                'role' => $role,
                'password' => 'PaperbagDemo!2026',
            ]);
        }
        $this->operatorOther = User::create([
            'name' => 'Operator Kedua',
            'email' => 'operator2@paperbag.test',
            'role' => 'operator',
            'password' => 'PaperbagDemo!2026',
        ]);

        ScheduleResource::create(['name' => 'Lini Utama Expo', 'notes' => 'Kapasitas harian standar CV Paperbag Abadi.']);

        $this->customer = Customer::create([
            'name' => 'Kedai Nusantara',
            'phone' => '081234567890',
            'address' => 'Jl. Merdeka Selatan No. 10, Jakarta',
        ]);

        $this->sheet = Item::create([
            'code' => 'BHN-KRF-150',
            'name' => 'Kertas Kraft 150 gsm',
            'kind' => 'material',
            'unit' => 'lembar',
        ]);

        $this->product = Item::create([
            'code' => 'PRD-EXPO-01',
            'name' => 'Paperbag Kraft Medium',
            'kind' => 'product',
            'dimensions' => '25 x 12 x 32 cm',
            'material' => 'Kraft',
            'price' => 3500,
            'minimum' => 10,
            'target' => 100,
            'active' => true,
            'stock_verified_at' => now(),
            'price_verified_at' => now(),
            'spesifikasi_bom' => [
                'material' => 'Kraft',
                'grammage' => '150',
                'dimensions' => '25 x 12 x 32 cm',
                'print' => 'Logo 1 warna',
                'handle' => 'Tali ulir',
                'finishing' => 'Lipat rapi',
            ],
        ]);

        Bom::create(['item_id' => $this->product->id, 'material_id' => $this->sheet->id, 'per_unit' => 1.0, 'cadangan_persen' => 0]);

        DB::transaction(function () {
            Ledger::move($this->users['warehouse'], $this->sheet, 500, 'Saldo awal bahan', 'AWAL-01', 'open-sheet');
            Ledger::move($this->users['warehouse'], $this->product, 50, 'Saldo awal produk', 'AWAL-01', 'open-prod');
        });

        Settings::put('company_name', 'CV Paperbag Abadi');
        Settings::put('company_address', 'Jl. Industri Kemasan No. 18, Jakarta');
        Settings::put('custom_price', 4000);
        Settings::put('discount_percent', 5);
        Settings::put('deposit_percent', 50);
    }

    private function token(): string
    {
        return (string) Str::uuid();
    }

    private function fakeSignatureDataUrl(string $label = 'Paraf Expo'): string
    {
        return 'data:image/png;base64,'.base64_encode(SignatureStorage::generateHandwrittenPng($label));
    }

    public function test_shipment_signatures_and_sales_receipt_preview_and_pdf(): void
    {
        $salesService = new Sales($this->users['sales']);
        $orderId = $salesService->create([
            'type' => 'ready',
            'customer_id' => $this->customer->id,
            'title' => 'Pengiriman Paperbag Kraft',
            'delivery_method' => 'delivery',
            'address' => $this->customer->address,
            'due_date' => today()->addDays(2)->toDateString(),
            'lines' => [['item_id' => $this->product->id, 'quantity' => 10]],
        ], $this->token());
        $order = Order::with('lines')->findOrFail($orderId);

        $salesService->payment($order, [
            'amount' => $order->total,
            'kind' => 'receipt',
            'method' => 'transfer',
            'reference' => 'TRX-SHIP-1',
            'notes' => 'Pelunasan pesanan.',
        ], $this->token(), true);
        $salesService->confirm($order, $this->token());
        $line = $order->lines->first();

        // Reject malformed signature input cleanly
        $this->actingAs($this->users['clerk'])->post(route('warehouse.ship', $order), [
            'operation_token' => $this->token(),
            'recipient' => 'Budi Santoso',
            'nama_kurir' => 'Andi Kurir',
            'signature_data' => 'data:image/svg+xml;base64,PHN2Zz48L3N2Zz4=',
            'lines' => [['line_id' => $line->id, 'quantity' => 10]],
        ])->assertSessionHasErrors('signature_data');

        // Gudang ships with digital signature + dispatch proof
        $this->actingAs($this->users['clerk'])->post(route('warehouse.ship', $order), [
            'operation_token' => $this->token(),
            'recipient' => 'Budi Santoso',
            'nama_kurir' => 'Andi Kurir',
            'reference' => 'SJ-EXP-01',
            'notes' => 'Barang dikemas 1 ikat.',
            'bukti_keluar' => UploadedFile::fake()->image('keluar.png', 200, 120),
            'signature_data' => $this->fakeSignatureDataUrl('Petugas Gudang'),
            'lines' => [['line_id' => $line->id, 'quantity' => 10]],
        ])->assertSessionHasNoErrors();

        $shipment = Shipment::where('order_id', $order->id)->firstOrFail();
        $this->assertNotNull($shipment->ttd_gudang_path);
        $this->assertNotNull($shipment->bukti_keluar_path);
        Storage::disk('local')->assertExists($shipment->ttd_gudang_path);

        // Sales opens order & sees Gudang signature preview panel right beside receipt dialog
        $this->actingAs($this->users['sales'])->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Konfirmasi penerimaan pelanggan')
            ->assertSee('Surat jalan bertanda tangan')
            ->assertSee(route('attachments.show', ['shipment-dispatch-sig', $shipment->id, 'preview' => 1], false));

        // Authorized roles can load dispatch sig, unauthorized roles (Production/QC/Operator) get 403
        $this->actingAs($this->users['sales'])->get(route('attachments.show', ['shipment-dispatch-sig', $shipment->id, 'preview' => 1]))->assertOk();
        $this->actingAs($this->users['clerk'])->get(route('attachments.show', ['shipment-dispatch-sig', $shipment->id, 'preview' => 1]))->assertOk();
        $this->actingAs($this->users['production'])->get(route('attachments.show', ['shipment-dispatch-sig', $shipment->id, 'preview' => 1]))->assertForbidden();
        $this->actingAs($this->users['operator'])->get(route('attachments.show', ['shipment-dispatch-sig', $shipment->id, 'preview' => 1]))->assertForbidden();
        $this->actingAs($this->users['qc'])->get(route('attachments.show', ['shipment-dispatch-sig', $shipment->id, 'preview' => 1]))->assertForbidden();

        // Sales confirms receipt with receiver digital signature & proof
        $this->actingAs($this->users['sales'])->post(route('shipments.received', $shipment), [
            'operation_token' => $this->token(),
            'diterima_oleh' => 'Budi Santoso',
            'tanggal_diterima' => today()->toDateString(),
            'sumber_konfirmasi' => 'tanda_tangan',
            'bukti_penerimaan' => UploadedFile::fake()->image('terima.png', 200, 120),
            'signature_data' => $this->fakeSignatureDataUrl('Budi Santoso'),
            'catatan_penerimaan' => 'Diterima utuh.',
        ])->assertSessionHasNoErrors();

        $shipment->refresh();
        $this->assertNotNull($shipment->ttd_penerima_path);
        Storage::disk('local')->assertExists($shipment->ttd_penerima_path);

        $this->actingAs($this->users['sales'])->get(route('attachments.show', ['shipment-receipt-sig', $shipment->id, 'preview' => 1]))->assertOk();
        $this->actingAs($this->users['production'])->get(route('attachments.show', ['shipment-receipt-sig', $shipment->id, 'preview' => 1]))->assertForbidden();

        // Print A4 HTML & ?pdf=1 embed base64 signature PNGs
        $this->actingAs($this->users['sales'])->get(route('documents.show', ['delivery', $shipment->id]))
            ->assertOk()
            ->assertSee('data:image/png;base64,', false)
            ->assertSee('Petugas Gudang');
        $pdfRes = $this->actingAs($this->users['clerk'])->get(route('documents.show', ['delivery', $shipment->id, 'pdf' => 1]))->assertOk();
        $this->assertSame('application/pdf', $pdfRes->headers->get('Content-Type'));
    }

    public function test_two_party_signatures_and_isolation_across_stb_sth_and_srb(): void
    {
        $sales = new Sales($this->users['sales']);
        $orderId = $sales->create([
            'type' => 'custom',
            'customer_id' => $this->customer->id,
            'title' => 'Custom Batch STB STH SRB',
            'delivery_method' => 'pickup',
            'address' => $this->customer->address,
            'due_date' => today()->addDays(10)->toDateString(),
            'quantity' => 50,
            'unit_price' => 4000,
            'produk_acuan_id' => $this->product->id,
            'specification' => [
                'material' => 'Kraft',
                'grammage' => 150,
                'dimensions' => '25 x 12 x 32 cm',
                'print' => 'Logo 1 warna',
                'handle' => 'Tali ulir',
                'finishing' => 'Lipat rapi',
            ],
        ], $this->token());
        $order = Order::findOrFail($orderId);

        $slotId = (new Scheduling($this->users['production']))->propose([
            'order_id' => $order->id,
            'schedule_resource_id' => ScheduleResource::first()->id,
            'start_date' => today()->toDateString(),
            'end_date' => today()->addDays(3)->toDateString(),
            'material_due_date' => today()->toDateString(),
            'reason' => 'Jadwal produksi Custom.',
        ], $this->token());
        $this->assertSame('confirmed', ScheduleSlot::findOrFail($slotId)->status);

        Storage::put('proofs/agree-expo.png', 'agreement-proof');
        Storage::put('designs/design-expo.png', 'design-file');
        $sales->agreement($order, [
            'channel' => 'WhatsApp',
            'contact' => $this->customer->name,
            'agreed_at' => now(),
            'proof_path' => 'proofs/agree-expo.png',
            'design_path' => 'designs/design-expo.png',
        ], $this->token());
        $sales->payment($order, [
            'amount' => $order->total,
            'kind' => 'receipt',
            'method' => 'transfer',
            'reference' => 'TRX-EXPO-CUST',
            'notes' => 'Pembayaran diterima.',
        ], $this->token(), true);
        $sales->confirm($order, $this->token());

        $need = ProductionRequest::whereHas('orderLine', fn ($q) => $q->where('order_id', $order->id))->firstOrFail();
        $workId = (new Production($this->users['production']))->issue($need, [
            'quantity' => 50,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today()->toDateString(),
            'due_date' => today()->addDays(3)->toDateString(),
            'priority' => 'normal',
            'quality_standard' => 'Kraft rapi sesuai desain.',
            'produk_acuan_id' => $this->product->id,
            'materials' => [['item_id' => $this->sheet->id, 'quantity' => 60]],
            'stages' => Stage::QC_CHECKPOINTS,
        ], $this->token());
        $work = WorkOrder::with(['materials', 'stages'])->findOrFail($workId);
        $material = $work->materials->first();

        // 1. STB Prepare + Dispatch (Gudang signature) + Receive (Operator signature & PDF proof)
        $this->actingAs($this->users['clerk'])->post(route('transfers.prepare', $material), [
            'operation_token' => $this->token(),
            'quantity' => 60,
            'notes' => 'Persiapan STB kertas Kraft.',
        ])->assertSessionHasNoErrors();
        $transfer = MaterialTransfer::where('work_order_id', $work->id)->firstOrFail();
        $line = $transfer->lines()->firstOrFail();

        $this->actingAs($this->users['clerk'])->post(route('transfers.dispatch', $transfer), [
            'use_sample_proof' => '1', 'operation_token' => $this->token(),
            'signature_data' => $this->fakeSignatureDataUrl('Petugas Gudang STB'),
        ])->assertSessionHasNoErrors();
        $transfer->refresh();
        $this->assertNotNull($transfer->ttd_pengirim_path);
        Storage::disk('local')->assertExists($transfer->ttd_pengirim_path);

        // Role isolation on STB signature
        $this->actingAs($this->users['operator'])->get(route('transfers.show', $transfer))
            ->assertOk()
            ->assertSee(route('attachments.show', ['transfer-sender-sig', $transfer->id, 'preview' => 1], false));
        $this->actingAs($this->users['operator'])->get(route('attachments.show', ['transfer-sender-sig', $transfer->id, 'preview' => 1]))->assertOk();
        $this->actingAs($this->users['qc'])->get(route('attachments.show', ['transfer-sender-sig', $transfer->id, 'preview' => 1]))->assertForbidden();
        $this->actingAs($this->users['sales'])->get(route('attachments.show', ['transfer-sender-sig', $transfer->id, 'preview' => 1]))->assertForbidden();
        $this->actingAs($this->operatorOther)->get(route('attachments.show', ['transfer-sender-sig', $transfer->id, 'preview' => 1]))->assertForbidden();

        $this->actingAs($this->users['operator'])->post(route('transfers.receive', $line), [
            'operation_token' => $this->token(),
            'quantity' => 60,
            'notes' => 'Diterima utuh di meja potong.',
            'bukti_terima' => UploadedFile::fake()->create('stb-terima.pdf', 10, 'application/pdf'),
            'signature_data' => $this->fakeSignatureDataUrl('Operator Produksi STB'),
        ])->assertSessionHasNoErrors();
        $stbReceipt = MaterialTransferReceipt::where('material_transfer_line_id', $line->id)->firstOrFail();
        $this->assertNotNull($stbReceipt->ttd_penerima_path);
        $this->assertNotNull($stbReceipt->bukti_terima_path);

        $this->actingAs($this->users['clerk'])->get(route('attachments.show', ['transfer-receipt-sig', $stbReceipt->id, 'preview' => 1]))->assertOk();
        $this->actingAs($this->users['clerk'])->get(route('attachments.show', ['transfer-receipt-proof', $stbReceipt->id, 'preview' => 1]))->assertOk();
        $this->actingAs($this->users['qc'])->get(route('attachments.show', ['transfer-receipt-proof', $stbReceipt->id, 'preview' => 1]))->assertForbidden();

        $this->actingAs($this->users['production'])->get(route('documents.show', ['transfer', $transfer->id]))
            ->assertOk()->assertSee('data:image/png;base64,', false);
        $stbPdf = $this->actingAs($this->users['clerk'])->get(route('documents.show', ['transfer', $transfer->id, 'pdf' => 1]))->assertOk();
        $this->assertSame('application/pdf', $stbPdf->headers->get('Content-Type'));

        // Pass all 3 QC stages to unlock STH
        $opSvc = new Production($this->users['operator']);
        $qcSvc = new Production($this->users['qc']);
        foreach ($work->stages()->orderBy('position')->get() as $stage) {
            $opSvc->start($stage, $this->token());
            $opSvc->submit($stage, 50, null, 'Selesai '.$stage->name, $this->token());
            if ($stage->requires_qc) {
                $submission = $stage->submissions()->latest('id')->firstOrFail();
                $qcSvc->inspect($submission, ['passed' => 50, 'failed' => 0], $this->token());
            }
        }

        // 2. STH Handover (Operator signature) + Gudang receipt (Clerk signature & proof)
        $this->actingAs($this->users['operator'])->post(route('production.output', $work), [
            'use_sample_proof' => '1', 'operation_token' => $this->token(),
            'quantity' => 50,
            'notes' => '50 pcs siap serah ke Gudang.',
            'signature_data' => $this->fakeSignatureDataUrl('Operator STH'),
        ])->assertSessionHasNoErrors();
        $handover = OutputHandover::where('work_order_id', $work->id)->firstOrFail();
        $this->assertNotNull($handover->ttd_pengirim_path);

        $this->actingAs($this->users['clerk'])->get(route('attachments.show', ['handover-sender-sig', $handover->id, 'preview' => 1]))->assertOk();
        $this->actingAs($this->users['sales'])->get(route('attachments.show', ['handover-sender-sig', $handover->id, 'preview' => 1]))->assertForbidden();
        $this->actingAs($this->operatorOther)->get(route('attachments.show', ['handover-sender-sig', $handover->id, 'preview' => 1]))->assertForbidden();

        $this->actingAs($this->users['clerk'])->post(route('warehouse.output', $work), [
            'operation_token' => $this->token(),
            'quantity' => 50,
            'notes' => '50 pcs diterima fisik oleh Gudang.',
            'bukti_terima' => UploadedFile::fake()->image('sth-terima.png', 180, 120),
            'signature_data' => $this->fakeSignatureDataUrl('Gudang STH'),
        ])->assertSessionHasNoErrors();
        $outReceipt = OutputReceipt::where('output_handover_id', $handover->id)->firstOrFail();
        $this->assertNotNull($outReceipt->ttd_penerima_path);
        $this->assertNotNull($outReceipt->bukti_terima_path);

        $this->actingAs($this->users['operator'])->get(route('attachments.show', ['handover-receipt-sig', $outReceipt->id, 'preview' => 1]))->assertOk();
        $this->actingAs($this->users['sales'])->get(route('attachments.show', ['handover-receipt-sig', $outReceipt->id, 'preview' => 1]))->assertForbidden();

        $this->actingAs($this->users['production'])->get(route('documents.show', ['output', $handover->id]))
            ->assertOk()->assertSee('data:image/png;base64,', false);
        $sthPdf = $this->actingAs($this->users['clerk'])->get(route('documents.show', ['output', $handover->id, 'pdf' => 1]))->assertOk();
        $this->assertSame('application/pdf', $sthPdf->headers->get('Content-Type'));

        // 3. SRB Material Return (Operator signature) + Gudang physical confirmation (signature + proof)
        $opSvc->reconcile($material, 50, 0, $this->token());
        $this->actingAs($this->users['operator'])->post(route('returns.request', $work), [
            'operation_token' => $this->token(),
            'notes' => 'Sisa 10 lembar Kraft layak pakai.',
            'bukti_kirim' => UploadedFile::fake()->image('srb-kirim.png', 180, 120),
            'signature_data' => $this->fakeSignatureDataUrl('Operator SRB'),
            'lines' => [['material_requirement_id' => $material->id, 'quantity' => 10]],
        ])->assertSessionHasNoErrors();
        $return = MaterialReturn::where('work_order_id', $work->id)->firstOrFail();
        $retLine = $return->lines()->firstOrFail();
        $this->assertNotNull($return->ttd_pengirim_path);

        $this->actingAs($this->users['clerk'])->get(route('returns.show', $return))
            ->assertOk()
            ->assertSee(route('attachments.show', ['return-sender-sig', $return->id, 'preview' => 1], false));
        $this->actingAs($this->users['qc'])->get(route('attachments.show', ['return-sender-sig', $return->id, 'preview' => 1]))->assertForbidden();
        $this->actingAs($this->operatorOther)->get(route('attachments.show', ['return-sender-sig', $return->id, 'preview' => 1]))->assertForbidden();

        $stockBefore = (float) $this->sheet->fresh()->stock;
        $this->actingAs($this->users['clerk'])->post(route('returns.receive', $return), [
            'operation_token' => $this->token(),
            'lines' => [['line_id' => $retLine->id, 'quantity' => 10]],
            'notes' => 'Disimpan kembali ke rak Kraft.',
            'bukti_terima' => UploadedFile::fake()->image('srb-foto.png', 180, 120),
            'signature_data' => $this->fakeSignatureDataUrl('Gudang SRB'),
        ])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta($stockBefore + 10.0, (float) $this->sheet->fresh()->stock, 0.001);

        $retReceipt = MaterialReturnReceipt::where('material_return_line_id', $retLine->id)->firstOrFail();
        $this->assertNotNull($retReceipt->ttd_penerima_path);
        $this->assertNotNull($retReceipt->bukti_terima_path);

        $this->actingAs($this->users['operator'])->get(route('attachments.show', ['return-receipt-sig', $retReceipt->id, 'preview' => 1]))->assertOk();
        $this->actingAs($this->users['qc'])->get(route('attachments.show', ['return-receipt-sig', $retReceipt->id, 'preview' => 1]))->assertForbidden();

        $this->actingAs($this->users['clerk'])->get(route('documents.show', ['return', $return->id]))
            ->assertOk()->assertSee('data:image/png;base64,', false);
        $srbPdf = $this->actingAs($this->users['production'])->get(route('documents.show', ['return', $return->id, 'pdf' => 1]))->assertOk();
        $this->assertSame('application/pdf', $srbPdf->headers->get('Content-Type'));
    }

    public function test_expo_ui_has_no_demo_simulasi_or_latihan_labels_across_roles(): void
    {
        config(['app.demo_mode' => true, 'app.expo_quick_login' => true]);

        $loginHtml = $this->get('/login')->assertOk()
            ->assertSee('Akses cepat peran')
            ->getContent();
        foreach (['Mode Demo', 'Data Latihan', 'DOKUMEN DEMO', 'Akun demo', 'SIMULASI'] as $forbidden) {
            $this->assertStringNotContainsStringIgnoringCase($forbidden, $loginHtml);
        }

        $rolePages = [
            'leader' => ['/'],
            'assistant' => ['/', '/penjualan/pembayaran', '/pengaturan-harga'],
            'sales' => ['/', '/penjualan/pesanan', '/penjualan/katalog', '/penjualan/pesanan/buat'],
            'production' => ['/', '/produksi', '/jadwal-produksi'],
            'operator' => ['/', '/produksi', '/serah-terima-bahan'],
            'qc' => ['/', '/produksi/qc'],
            'warehouse' => ['/', '/gudang/persediaan', '/gudang/pekerjaan'],
            'clerk' => ['/', '/gudang/pekerjaan', '/serah-terima-bahan'],
            'admin' => ['/master/products', '/pengaturan', '/master/users'],
        ];

        foreach ($rolePages as $role => $urls) {
            $user = $this->users[$role];
            foreach ($urls as $url) {
                $html = $this->actingAs($user)->get($url)->assertOk()->getContent();
                foreach (['Mode Demo', 'Data Latihan', 'DOKUMEN DEMO', 'SIMULASI', 'harga latihan', 'saldo latihan'] as $forbidden) {
                    $this->assertStringNotContainsStringIgnoringCase(
                        $forbidden,
                        $html,
                        "Terdeteksi kata '{$forbidden}' pada {$url} untuk peran {$role}."
                    );
                }
            }
        }
    }
}

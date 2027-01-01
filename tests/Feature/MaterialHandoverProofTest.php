<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\MaterialAddition;
use App\Models\MaterialTransfer;
use App\Models\MaterialTransferReceipt;
use App\Models\ProductionRequest;
use App\Models\Stage;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Ledger;
use App\Services\Production;
use App\Support\Access;
use App\Support\SampleMaterialProof;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class MaterialHandoverProofTest extends TestCase
{
    use RefreshDatabase;

    private array $users = [];

    private User $otherOperator;

    private Item $product;

    private Item $material;

    private WorkOrder $work;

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
        $this->otherOperator = User::create([
            'name' => 'Operator Lain',
            'email' => 'operator2@paperbag.test',
            'role' => 'operator',
            'password' => 'PaperbagDemo!2026',
            'active' => true,
        ]);

        $this->product = Item::create([
            'code' => 'PRD-STB-01',
            'name' => 'Paperbag Kraft STB Uji',
            'kind' => 'product',
            'unit' => 'pcs',
            'price' => 2500,
        ]);
        $this->material = Item::create([
            'code' => 'BHN-STB-01',
            'name' => 'Lem box uji',
            'kind' => 'material',
            'unit' => 'kg',
            'minimum' => 1,
            'target' => 20,
        ]);

        DB::transaction(function () {
            Ledger::move($this->users['clerk'], $this->material, 16.74, 'Saldo awal', 'INIT', (string) Str::uuid());
        });

        $request = ProductionRequest::create([
            'number' => 'RST-STB-01',
            'type' => 'restock',
            'item_id' => $this->product->id,
            'quantity' => 100,
            'due_date' => today()->addDays(4),
            'reason' => 'Restock uji bukti serah bahan',
        ]);

        $workId = (new Production($this->users['production']))->issue($request, [
            'quantity' => 100,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today(),
            'due_date' => today()->addDays(3),
            'priority' => 'normal',
            'quality_standard' => 'Sesuai standar mutu.',
            'materials' => [['item_id' => $this->material->id, 'quantity' => 0.84]],
            'stages' => Stage::QC_CHECKPOINTS,
        ], (string) Str::uuid());

        $this->work = WorkOrder::with(['materials.item', 'stages'])->findOrFail($workId);
    }

    public function test_warehouse_tasks_page_and_direct_issue_with_sample_proof_and_unsigned_preview(): void
    {
        $material = $this->work->materials->firstOrFail();

        $this->actingAs($this->users['warehouse'])
            ->get(route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan']))
            ->assertOk()
            ->assertSee('Jadwalkan pengiriman')
            ->assertSee('dialog-spk-detail-'.$this->work->id, false)
            ->assertSee('Siap dijadwalkan');

        // Unsigned STB print preview has blank signature slots ("berkas belum di-ttd")
        $previewResponse = $this->actingAs($this->users['clerk'])
            ->post(route('warehouse.material.preview', $material), [
                'quantity' => 0.84,
                'notes' => 'Pratinjau STB cetak sebelum tanda tangan',
            ])
            ->assertOk()
            ->assertSee('Serah terima bahan')
            ->assertSee('Penyerah Gudang')
            ->assertSee('Penerima Produksi');
        $this->assertStringNotContainsString('Tanda tangan Penyerah Gudang', $previewResponse->getContent());
        $this->assertStringNotContainsString('Tanda tangan Penerima Produksi', $previewResponse->getContent());

        // Sample proof PNG endpoint generates valid PNG
        $samplePng = $this->actingAs($this->users['clerk'])
            ->get(route('warehouse.material.sample-proof', ['material' => $material, 'quantity' => 0.84]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->getContent();
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($samplePng, 0, 8));

        // Issue material with sample proof
        $this->actingAs($this->users['clerk'])
            ->post(route('warehouse.material', [$material, 'issue']), [
                'operation_token' => (string) Str::uuid(),
                'quantity' => 0.84,
                'notes' => 'Diserahkan lengkap dengan bukti STB.',
                'use_sample_proof' => '1',
            ])
            ->assertRedirect();

        $transfer = MaterialTransfer::where('work_order_id', $this->work->id)->sole();
        $this->assertNotNull($transfer->bukti_keluar_path);
        Storage::disk('local')->assertExists($transfer->bukti_keluar_path);

        // Role isolation for transfer-dispatch-proof
        $this->actingAs($this->users['clerk'])->get(route('attachments.show', ['transfer-dispatch-proof', $transfer->id, 'preview' => 1]))->assertOk();
        $this->actingAs($this->users['production'])->get(route('attachments.show', ['transfer-dispatch-proof', $transfer->id, 'preview' => 1]))->assertOk();
        $this->actingAs($this->users['operator'])->get(route('attachments.show', ['transfer-dispatch-proof', $transfer->id, 'preview' => 1]))->assertOk();
        $this->actingAs($this->otherOperator)->get(route('attachments.show', ['transfer-dispatch-proof', $transfer->id, 'preview' => 1]))->assertForbidden();
        $this->actingAs($this->users['sales'])->get(route('attachments.show', ['transfer-dispatch-proof', $transfer->id, 'preview' => 1]))->assertForbidden();
        $this->actingAs($this->users['qc'])->get(route('attachments.show', ['transfer-dispatch-proof', $transfer->id, 'preview' => 1]))->assertForbidden();

        // Warehouse Riwayat sub-tab displays legacy STB history & proof link cleanly separated from active needs
        $this->actingAs($this->users['clerk'])
            ->get(route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan', 'sub' => 'riwayat']))
            ->assertOk()
            ->assertSee($transfer->number)
            ->assertSee('Lihat bukti kirim')
            ->assertSee('Cetak STB');

        // Production detail page shows clean "Acuan STB & contoh bukti" (no double &amp;) and proof actions
        $prodShow = $this->actingAs($this->users['operator'])
            ->get(route('production.show', $this->work))
            ->assertOk()
            ->assertSee('data-proof-form="stb-receipt"', false)
            ->assertSee('Bukti serah bahan Gudang')
            ->assertSee('Acuan STB &amp; contoh bukti', false)
            ->assertDontSee('Pratinjau langsung input Anda');
        $this->assertStringNotContainsString('&amp;amp;', $prodShow->getContent());

        $this->actingAs($this->users['operator'])
            ->get(route('transfers.show', $transfer))
            ->assertOk()
            ->assertSee('data-proof-form="stb-receipt"', false)
            ->assertDontSee('Pratinjau langsung input Anda');

        // Production sample receipt PNG works and receive-all with sample proof saves receipt proof
        $receiptPng = $this->actingAs($this->users['operator'])
            ->get(route('transfers.sample-receipt-proof', $transfer))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->getContent();
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($receiptPng, 0, 8));

        $line = $transfer->lines()->sole();
        $this->actingAs($this->users['operator'])
            ->post(route('transfers.receive-all', $transfer), [
                'operation_token' => (string) Str::uuid(),
                'lines' => [['line_id' => $line->id, 'quantity' => 0.84]],
                'notes' => 'Diterima utuh di meja produksi.',
                'use_sample_proof' => '1',
            ])
            ->assertRedirect(route('transfers.show', $transfer));

        $receipt = MaterialTransferReceipt::where('material_transfer_line_id', $line->id)->sole();
        $this->assertNotNull($receipt->bukti_terima_path);
        Storage::disk('local')->assertExists($receipt->bukti_terima_path);
        $this->actingAs($this->users['clerk'])
            ->get(route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan', 'sub' => 'riwayat']))
            ->assertOk()
            ->assertSee('Lihat bukti kirim');
    }

    public function test_two_step_stb_dispatch_accepts_uploaded_proof_and_addition_supports_proof(): void
    {
        $material = $this->work->materials->firstOrFail();

        $this->actingAs($this->users['clerk'])
            ->post(route('transfers.prepare', $material), [
                'operation_token' => (string) Str::uuid(),
                'quantity' => 0.84,
                'notes' => 'Disiapkan untuk pengiriman STB.',
            ])
            ->assertSessionHasNoErrors();

        $transfer = MaterialTransfer::where('work_order_id', $this->work->id)->sole();

        $this->actingAs($this->users['clerk'])
            ->get(route('transfers.sample-dispatch-proof', $transfer))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $this->actingAs($this->users['clerk'])
            ->post(route('transfers.dispatch', $transfer), [
                'operation_token' => (string) Str::uuid(),
                'bukti_keluar' => UploadedFile::fake()->image('serah-gudang.png', 200, 200),
            ])
            ->assertSessionHasNoErrors();

        $transfer->refresh();
        $this->assertNotNull($transfer->bukti_keluar_path);
        Storage::disk('local')->assertExists($transfer->bukti_keluar_path);

        // Receive first, then test material addition proof & preview
        $line = $transfer->lines()->sole();
        $this->actingAs($this->users['operator'])
            ->post(route('transfers.receive-all', $transfer), [
                'operation_token' => (string) Str::uuid(),
                'lines' => [['line_id' => $line->id, 'quantity' => 0.84]],
                'notes' => 'Diterima lengkap.',
            ])
            ->assertRedirect(route('transfers.show', $transfer));

        $firstStage = $this->work->stages->sortBy('position')->first();
        $this->actingAs($this->users['production'])
            ->post(route('production.material.request', $this->work), [
                'operation_token' => (string) Str::uuid(),
                'item_id' => $this->material->id,
                'quantity' => 0.25,
                'stage_id' => $firstStage->id,
                'reason' => 'damage',
                'notes' => 'Tambahan lem produksi.',
            ])
            ->assertRedirect();

        $addition = MaterialAddition::firstOrFail();
        $this->actingAs($this->users['clerk'])
            ->get(route('warehouse.material.addition.sample-proof', $addition))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        $this->actingAs($this->users['clerk'])
            ->post(route('warehouse.material.addition.preview', $addition), ['quantity' => 0.25])
            ->assertOk()
            ->assertSee('Serah terima bahan');

        $this->actingAs($this->users['clerk'])
            ->post(route('warehouse.material.addition', $addition), [
                'operation_token' => (string) Str::uuid(),
                'quantity' => 0.25,
                'notes' => 'Tambahan diserahkan dengan bukti.',
                'use_sample_proof' => '1',
            ])
            ->assertRedirect();

        $additionTransfer = MaterialTransfer::where('id', '!=', $transfer->id)->sole();
        $this->assertNotNull($additionTransfer->bukti_keluar_path);
        Storage::disk('local')->assertExists($additionTransfer->bukti_keluar_path);
    }

    public function test_multi_material_spk_is_grouped_and_issued_in_one_click_and_received_in_one_click(): void
    {
        $paper = Item::create(['code' => 'BHN-KFT-02', 'name' => 'Kertas Kraft Uji', 'kind' => 'material', 'unit' => 'lembar', 'minimum' => 10, 'target' => 2000]);
        $rope = Item::create(['code' => 'BHN-TAL-02', 'name' => 'Tali Pilin Uji', 'kind' => 'material', 'unit' => 'meter', 'minimum' => 10, 'target' => 2000]);
        DB::transaction(function () use ($paper, $rope) {
            Ledger::move($this->users['clerk'], $paper, 1000, 'Saldo awal', 'INIT-KFT', (string) Str::uuid());
            Ledger::move($this->users['clerk'], $rope, 3000, 'Saldo awal', 'INIT-TAL', (string) Str::uuid());
        });

        $req = ProductionRequest::create([
            'number' => 'RST-BATCH-01',
            'type' => 'restock',
            'item_id' => $this->product->id,
            'quantity' => 500,
            'due_date' => today()->addDays(5),
            'reason' => 'Restock multi bahan sekali klik',
        ]);
        $multiWorkId = (new Production($this->users['production']))->issue($req, [
            'quantity' => 500,
            'operator_id' => $this->users['operator']->id,
            'start_date' => today(),
            'due_date' => today()->addDays(3),
            'priority' => 'normal',
            'quality_standard' => 'Sesuai standar mutu.',
            'materials' => [
                ['item_id' => $this->material->id, 'quantity' => 2.625],
                ['item_id' => $paper->id, 'quantity' => 525],
                ['item_id' => $rope->id, 'quantity' => 446.25],
            ],
            'stages' => Stage::QC_CHECKPOINTS,
        ], (string) Str::uuid());
        $multiWork = WorkOrder::with('materials.item')->findOrFail($multiWorkId);

        // Tasks page shows 1 compact SPK row in Kebutuhan and full materials in its Detail modal
        $tasks = $this->actingAs($this->users['warehouse'])
            ->get(route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan']))
            ->assertOk()
            ->assertSee('dialog-spk-detail-'.$multiWork->id, false)
            ->assertSee('3 jenis bahan')
            ->assertSee($paper->name)
            ->assertSee($rope->name);
        $this->assertSame(2, substr_count($tasks->getContent(), 'data-dialog-open="dialog-spk-detail-'.$multiWork->id.'"'));
        $tasks->assertDontSee(route('production.show', $multiWork), false);

        // Batch sample PNG & batch unsigned STB preview both work for all 3 lines
        $linesPayload = $multiWork->materials->map(fn ($m) => [
            'requirement_id' => $m->id,
            'quantity' => (float) $m->initial_remaining,
        ])->values()->all();

        $png = $this->actingAs($this->users['clerk'])
            ->get(route('warehouse.work.sample-proof', ['work' => $multiWork, 'lines' => $linesPayload]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->getContent();
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($png, 0, 8));

        $this->actingAs($this->users['clerk'])
            ->post(route('warehouse.work.preview', $multiWork), ['lines' => $linesPayload])
            ->assertOk()
            ->assertSee($this->material->name)
            ->assertSee($paper->name)
            ->assertSee($rope->name);

        // Issue ALL 3 materials in 1 click -> creates 1 STB with 3 lines and 1 proof
        $this->actingAs($this->users['clerk'])
            ->post(route('warehouse.work.issue', $multiWork), [
                'operation_token' => (string) Str::uuid(),
                'lines' => $linesPayload,
                'notes' => 'Semua bahan SPK diserahkan sekaligus.',
                'use_sample_proof' => '1',
            ])
            ->assertRedirect();

        $transfer = MaterialTransfer::where('work_order_id', $multiWork->id)->sole();
        $this->assertCount(3, $transfer->lines);
        $this->assertNotNull($transfer->bukti_keluar_path);
        Storage::disk('local')->assertExists($transfer->bukti_keluar_path);

        // Production receives ALL 3 materials in 1 click with sample proof
        $receiveLines = $transfer->lines->map(fn ($l) => [
            'line_id' => $l->id,
            'quantity' => (float) $l->remaining,
        ])->values()->all();
        $this->actingAs($this->users['operator'])
            ->post(route('transfers.receive-all', $transfer), [
                'operation_token' => (string) Str::uuid(),
                'lines' => $receiveLines,
                'notes' => 'Semua 3 bahan diterima utuh sekali klik.',
                'use_sample_proof' => '1',
            ])
            ->assertRedirect(route('transfers.show', $transfer));

        $this->assertSame('ready', $multiWork->fresh()->status);
        $this->assertDatabaseCount('material_transfer_receipts', 3);
    }

    public function test_sample_material_proof_is_disabled_outside_demo_mode(): void
    {
        config(['app.demo_mode' => false, 'app.expo_quick_login' => false]);
        $this->assertFalse(SampleMaterialProof::enabled());

        $material = $this->work->materials->firstOrFail();
        $this->actingAs($this->users['clerk'])
            ->get(route('warehouse.material.sample-proof', $material))
            ->assertForbidden();
    }
}

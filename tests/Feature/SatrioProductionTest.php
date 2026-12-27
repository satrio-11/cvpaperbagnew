<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\ProductionRequest;
use App\Models\Stage;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\MaterialTransfer;
use App\Services\Ledger;
use App\Services\Production;
use App\Services\MaterialHandover;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SatrioProductionTest extends TestCase
{
    use RefreshDatabase;

    public function test_spk_availability_reuses_stock_card_and_counts_an_existing_commitment_once(): void
    {
        [$head, $warehouse, , $paper] = $this->work(50, 250);
        $api = route('production.material-stock');
        $this->actingAs($head)->getJson($api)->assertOk()
            ->assertJsonPath($paper->id.'.available', 200)->assertJsonPath($paper->id.'.held', 50);
        $paper->update(['reserved' => 50]);
        $this->getJson($api)->assertJsonPath($paper->id.'.available', 200);
        $this->actingAs($warehouse)->get(route('inventory.show', $paper))->assertOk()->assertSee('Terikat')->assertSee('200');
        DB::transaction(fn () => Ledger::move($warehouse, $paper, 30, 'Penerimaan supplier', 'PO-SIMULASI', $this->token()));
        $this->actingAs($head)->getJson($api)->assertJsonPath($paper->id.'.available', 230);
        $this->actingAs(User::factory()->create(['role' => 'sales']))->getJson($api)->assertForbidden();
    }

    public function test_bom_keeps_gross_requirement_and_incomplete_material_plan_can_be_saved(): void
    {
        $head = User::factory()->create(['role' => 'production']);
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        $paper = Item::create(['code' => 'KRT-20', 'name' => 'Kertas stok uji 20', 'kind' => 'material', 'unit' => 'lembar']);
        $product = Item::create(['code' => 'PRD-KRT-20', 'name' => 'Produk BOM 1 lembar', 'kind' => 'product']);
        $product->bom()->create(['material_id' => $paper->id, 'per_unit' => 1]);
        DB::transaction(fn () => Ledger::move($warehouse, $paper, 20, 'Saldo awal', 'UJI', $this->token()));
        foreach ([200 => 180, 5000 => 4980] as $quantity => $short) {
            $need = ProductionRequest::create(['number' => 'RST-KRT-'.$quantity, 'type' => 'restock', 'item_id' => $product->id,
                'quantity' => $quantity, 'due_date' => today()->addDays(7)]);
            $this->actingAs($head)->get(route('production.create', $need))->assertOk()
                ->assertSee('value="'.$quantity.'"', false)->assertSee(\App\Support\Format::qty($short).' lembar');
        }
        $this->post(route('production.store', $need), ['operation_token' => $this->token(), 'intent' => 'save-draft',
            'quantity' => 5000, 'adjustment_reason' => 'Konfirmasi standar ukuran sedang berlangsung.'])
            ->assertSessionHasNoErrors()->assertRedirect(route('production.create', $need));
        $this->assertDatabaseCount('work_orders', 0);
        $this->assertSame(5000, $need->fresh()->material_plan_draft['quantity']);
        $this->assertEquals(20, $paper->fresh()->stock);
        $this->get(route('production.create', $need))->assertOk()->assertSee('Konfirmasi standar ukuran sedang berlangsung.');
    }

    public function test_material_transfer_is_shared_and_partial_receipts_keep_warehouse_stock_unchanged(): void
    {
        [, $warehouse, $operator, $paper, $work] = $this->work(200, 250);
        $warehouseService = new MaterialHandover($warehouse);
        $operatorService = new MaterialHandover($operator);
        $line = $work->materials()->sole();
        $transfer = MaterialTransfer::findOrFail($warehouseService->prepare($line, 200, 'Bahan dihitung sebelum keluar.', $this->token()));
        $url = route('documents.show', ['transfer', $transfer->id]);
        $pdf = route('documents.show', ['transfer', $transfer->id, 'pdf' => 1]);
        $this->actingAs($warehouse)->get($pdf)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertEquals(250, $paper->fresh()->stock);
        $dispatch = $this->token();
        $warehouseService->dispatch($transfer, $dispatch);
        $warehouseService->dispatch($transfer, $dispatch);
        $this->assertEquals(50, $paper->fresh()->stock);

        $operatorService->receive($transfer->lines()->sole(), 180, 'Tersisa dua puluh lembar.', $this->token());
        $this->assertFalse($work->fresh()->hasInitialMaterials());
        $this->assertSame(20.0, $transfer->lines()->sole()->remaining);
        $this->actingAs($operator)->get($url)->assertOk()->assertSee($transfer->number)->assertSee('Diterima sebagian');
        try {
            $operatorService->receive($transfer->lines()->sole(), 21, 'Melebihi sisa.', $this->token());
            $this->fail('Penerimaan yang melebihi sisa harus ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('operation', $exception->errors());
        }
        $operatorService->receive($transfer->lines()->sole(), 20, 'Sisa bahan diterima.', $this->token());
        $this->assertTrue($work->fresh()->hasInitialMaterials());
        $this->assertEquals(50, $paper->fresh()->stock);
        $this->get($pdf)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($warehouse)->get(route('warehouse.tasks', ['group' => 'out']))->assertOk()->assertSee('Riwayat bukti serah terima');
        $this->get(route('transfers.index'))->assertOk()->assertSee($transfer->number);
        $this->actingAs($operator)->get(route('production.show', $work))->assertOk()->assertSee($transfer->number);
        $this->actingAs(User::factory()->create(['role' => 'operator']))->get($pdf)->assertForbidden();
    }

    public function test_optional_stage_records_output_and_three_ordered_qc_points_remain_required(): void
    {
        [, $warehouse, $operator, , $work] = $this->work(20, 40, ['Cetak', ...array_reverse(Stage::QC_CHECKPOINTS)]);
        $line = $work->materials()->sole();
        $transfer = MaterialTransfer::findOrFail((new MaterialHandover($warehouse))->prepare($line, 20, 'Bahan dihitung sebelum keluar.', $this->token()));
        (new MaterialHandover($warehouse))->dispatch($transfer, $this->token());
        (new MaterialHandover($operator))->receive($transfer->lines()->sole(), 20, 'Bahan lengkap.', $this->token());

        $stages = $work->stages;
        $this->assertSame(Stage::QC_CHECKPOINTS, $stages->where('requires_qc', true)->pluck('name')->values()->all());
        $this->assertSame('Cetak', $stages->first()->name);
        $production = new Production($operator);
        $production->start($stages->first(), $this->token());
        $production->submit($stages->first(), 20, null, 'Hasil cetak selesai.', $this->token());
        $this->assertSame(0, (int) $stages->first()->fresh()->pending);
        $this->assertSame(20, $stages->first()->fresh()->passed);
        $this->expectException(ValidationException::class);
        $production->start($stages->last(), $this->token());
    }

    private function work(int $quantity, int $physical, ?array $stages = null): array
    {
        $head = User::factory()->create(['role' => 'production']);
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        $operator = User::factory()->create(['role' => 'operator']);
        $product = Item::create(['code' => 'PRD-UJI', 'name' => 'Tas uji', 'kind' => 'product']);
        $paper = Item::create(['code' => 'KRT-UJI', 'name' => 'Kertas uji', 'kind' => 'material', 'unit' => 'lembar']);
        DB::transaction(fn () => Ledger::move($warehouse, $paper, $physical, 'Saldo awal', 'UJI', $this->token()));
        $need = ProductionRequest::create(['number' => 'RST-UJI', 'type' => 'restock', 'item_id' => $product->id,
            'quantity' => $quantity, 'due_date' => today()->addDays(7)]);
        $work = WorkOrder::findOrFail((new Production($head))->issue($need, [
            'quantity' => $quantity, 'operator_id' => $operator->id, 'start_date' => today(), 'due_date' => $need->due_date,
            'quality_standard' => 'Periksa mutu uji.', 'priority' => 'normal',
            'materials' => [['item_id' => $paper->id, 'quantity' => $quantity]], 'stages' => $stages ?? Stage::QC_CHECKPOINTS,
        ], $this->token()));

        return [$head, $warehouse, $operator, $paper, $work];
    }

    private function token(): string
    {
        return (string) Str::uuid();
    }
}

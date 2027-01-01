<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Item;
use App\Models\Order;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Production;
use App\Services\Sales;
use App\Services\Warehouse;
use App\Support\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ExceptionDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('testing') && basename(config('database.connections.sqlite.database')) !== 'demo.sqlite') {
            throw new \RuntimeException('Hanya database demo.');
        }
        if (Settings::get('exception_demo_seeded')) {
            return;
        }
        DB::transaction(function () {
            $u = User::where('email', 'like', '%@paperbag.test')->get()->keyBy('role');
            $sales = new Sales($u['sales']);
            $production = new Production($u['production']);
            $operator = new Production($u['operator']);
            $qc = new Production($u['qc']);
            $warehouse = new Warehouse($u['clerk']);
            $customer = Customer::where('name', 'Studio Ruang')->firstOrFail();
            $material = Item::where('code', 'BB-DPX-230')->firstOrFail();
            $o = Order::find($sales->create(['type' => 'custom', 'customer_id' => $customer->id, 'address' => $customer->address, 'delivery_method' => 'pickup',
                'title' => 'Sampel QC — rusak permanen', 'due_date' => today()->addDays(7)->toDateString(), 'quantity' => 20, 'unit_price' => 4000,
                'specification' => ['material' => 'Duplex Paper', 'grammage' => 230, 'dimensions' => '25 × 12 × 32 cm', 'print' => 'Logo 1 warna', 'handle' => 'Tali kertas pilin', 'finishing' => 'Tanpa laminasi']], (string) Str::uuid()));
            (new DemoSeeder)->evidence($o);
            (new DemoSeeder)->schedule($o, 5);
            $sales->agreement($o, ['channel' => 'Tatap muka', 'contact' => $customer->name, 'agreed_at' => now(),
                'proof_path' => 'demo/agreement-'.$o->id.'.png', 'design_path' => 'demo/design-'.$o->id.'.png'], (string) Str::uuid());
            $sales->payment($o, ['kind' => 'receipt', 'amount' => 40000, 'method' => 'cash', 'reference' => 'NOTA-DP-RUSAK-1', 'notes' => 'Pembayaran DP Custom diterima Nadia Putri.'], (string) Str::uuid(), true);
            $sales->confirm($o, (string) Str::uuid());
            $slot = \App\Models\ScheduleSlot::where('order_id', $o->id)->where('status', 'confirmed')->first();
            $w = WorkOrder::find($production->issue($o->lines->first()->productionRequest, ['quantity' => 20, 'operator_id' => $u['operator']->id,
                'start_date' => $slot?->start_date->toDateString() ?? today()->toDateString(),
                'due_date' => $slot?->end_date->toDateString() ?? today()->addDays(5)->toDateString(), 'priority' => 'normal', 'quality_standard' => 'Hasil final tidak sobek, ukuran sesuai, lem dan tali kuat.',
                'materials' => [['item_id' => $material->id, 'quantity' => 20.8]],
                'qc_workflow' => 'three_checkpoints', 'stages' => \App\Models\Stage::QC_CHECKPOINTS], (string) Str::uuid()));
            $warehouse->issueMaterial($w->materials->first(), 20.8, (string) Str::uuid());
            (new DemoSeeder)->acceptMaterials($w);
            foreach ($w->stages->where('is_final', false) as $finishing) {
                $operator->start($finishing, (string) Str::uuid());
                $operator->submit($finishing, 20, null, 'Setoran '.$finishing->name.' diserahkan ke QC.', (string) Str::uuid());
                $qc->inspect($finishing->submissions()->first(), ['passed' => 20, 'failed' => 0], (string) Str::uuid());
            }
            $stage = $w->stages->firstWhere('is_final', true);
            $operator->start($stage, (string) Str::uuid());
            $operator->submit($stage, 20, null, 'Setoran tahap sebelum packing diserahkan ke QC.', (string) Str::uuid());
            $sub = $stage->submissions()->first();
            $qc->inspect($sub, ['passed' => 18, 'failed' => 2, 'defect' => 'Sobek besar pada badan paperbag', 'cause' => 'bahan', 'notes' => 'Dua unit tidak dapat diperbaiki.'], (string) Str::uuid());
            $qc->proposeScrap($sub, 2, 'Badan paperbag sobek dan tidak layak digunakan.', (string) Str::uuid());
            $production->decideScrap($sub, true, 'Rusak permanen dikonfirmasi setelah pemeriksaan.', (string) Str::uuid());
            $operator->reconcile($w->materials->first(), 18.8, 2, (string) Str::uuid());
            Settings::put('exception_demo_seeded', now()->toIso8601String());
        });
    }
}

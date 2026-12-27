<?php

namespace Database\Seeders;

use App\Models\Bom;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Order;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Ledger;
use App\Services\Production;
use App\Services\Sales;
use App\Services\Warehouse;
use App\Support\Access;
use App\Support\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('testing') && basename(config('database.connections.sqlite.database')) !== 'demo.sqlite') {
            throw new \RuntimeException('DemoSeeder hanya boleh memakai database demo.sqlite, bukan database operasional.');
        }
        if (Settings::get('demo_seeded')) {
            $this->command?->info('Data demo sudah ada; tidak ada transaksi yang diubah.');

            return;
        }
        DB::transaction(function () {
            $names = ['sales' => 'Nadia Putri', 'leader' => 'Budi Santoso', 'assistant' => 'Maya Lestari', 'production' => 'Arif Pratama', 'operator' => 'Dimas Saputra', 'qc' => 'Rina Wulandari', 'warehouse' => 'Agus Setiawan', 'clerk' => 'Fajar Hidayat', 'admin' => 'Admin Sistem'];
            $users = [];
            foreach (Access::ROLES as $role => $label) {
                $users[$role] = User::firstOrCreate(['email' => $role.'@paperbag.test'], ['name' => $names[$role], 'role' => $role, 'password' => 'PaperbagDemo!2026', 'active' => true]);
            }
            foreach (['company_name' => 'CV Paperbag Abadi', 'company_address' => 'Workshop Paperbag Abadi · Alamat simulasi untuk demonstrasi',
                'deposit_percent' => 50, 'custom_price' => 4000, 'discount_percent' => 5, 'purchase_limit' => 0] as $key => $value) {
                Settings::put($key, $value);
            }
            $supplier = Supplier::create(['name' => 'PT Kertas Nusantara', 'phone' => '0812-0000-1001', 'address' => 'Jl. Industri No. 12 · Alamat simulasi']);
            Supplier::create(['name' => 'CV Sumber Kemasan', 'phone' => '0812-0000-1002', 'address' => 'Jl. Niaga No. 8 · Alamat simulasi']);
            $customers = [];
            foreach (['Kedai Kopi Nusantara', 'Bloom Florist', 'Roti Senja', 'Studio Ruang', 'Toko Oleh-oleh Laras', 'Komunitas Kreatif'] as $i => $name) {
                $customers[] = Customer::create(['name' => $name, 'phone' => '0812-0000-200'.($i + 1), 'address' => 'Jl. Contoh No. '.($i + 1).' · Alamat simulasi', 'notes' => 'Pelanggan simulasi untuk demo.']);
            }
            $materials = [];
            foreach ([['BB-KRF-150', 'Kertas Kraft 150 gsm', 'lembar', 300, 500, 1000], ['BB-DPX-230', 'Kertas Duplex 230 gsm', 'lembar', 450, 300, 700], ['BB-TAL-01', 'Tali kertas pilin', 'meter', 3000, 500, 4000], ['BB-LEM-01', 'Lem paperbag', 'kg', 25, 10, 40]] as $row) {
                [$code,$name,$unit,$stock,$min,$target] = $row;
                $item = Item::create(['code' => $code, 'name' => $name, 'kind' => 'material', 'unit' => $unit, 'minimum' => $min, 'target' => $target, 'supplier_id' => $supplier->id, 'location' => 'Rak bahan A']);
                Ledger::move($users['warehouse'], $item, $stock, 'Saldo awal', 'AWAL-DEMO', 'opening-'.$code, 'Saldo awal simulasi');
                $materials[] = $item;
            }
            $products = [];
            foreach ([['PB-KRF-M', 'Paperbag Kraft Medium', 'kraft', 2500, 200, 120, 200, '25 × 12 × 32 cm', 'Kraft Paper 150 gsm'],
                ['PB-WHT-M', 'Paperbag White Signature', 'white', 3500, 350, 100, 500, '24 × 10 × 30 cm', 'Art Paper 210 gsm'],
                ['PB-KRF-L', 'Paperbag Kraft Large', 'kraft', 4200, 120, 100, 250, '32 × 14 × 40 cm', 'Kraft Paper 180 gsm'],
                ['PB-NVY-P', 'Paperbag Navy Premium', 'navy', 6500, 80, 100, 200, '22 × 10 × 28 cm', 'Art Carton 260 gsm'],
                ['PB-CRM-S', 'Paperbag Cream Petite', 'cream', 2800, 300, 100, 400, '18 × 8 × 24 cm', 'Ivory Paper 210 gsm'],
                ['PB-WHT-S', 'Paperbag White Mini', 'white', 2200, 160, 80, 250, '15 × 7 × 20 cm', 'Art Paper 150 gsm']] as $row) {
                [$code,$name,$color,$price,$stock,$minimum,$target,$dimensions,$material] = $row;
                $item = Item::create(compact('code', 'name', 'color', 'price', 'minimum', 'target', 'dimensions', 'material') + ['kind' => 'product', 'unit' => 'pcs', 'location' => 'Rak produk B']);
                Ledger::move($users['warehouse'], $item, $stock, 'Saldo awal', 'AWAL-DEMO', 'opening-'.$code, 'Saldo awal simulasi');
                Bom::create(['item_id' => $item->id, 'material_id' => $materials[0]->id, 'per_unit' => 1.04]);
                $products[] = $item;
            }
            $sales = new Sales($users['sales']);
            $warehouse = new Warehouse($users['warehouse']);
            $clerk = new Warehouse($users['clerk']);
            $production = new Production($users['production']);
            $operator = new Production($users['operator']);
            $qc = new Production($users['qc']);
            $ready = function ($customer, $product, $qty, $title) use ($sales) {
                return Order::find($sales->create(['type' => 'ready', 'customer_id' => $customer->id, 'address' => $customer->address, 'delivery_method' => 'pickup',
                    'title' => $title, 'due_date' => today()->addDays(3)->toDateString(), 'lines' => [['item_id' => $product->id, 'quantity' => $qty]]], (string) Str::uuid()));
            };
            $pay = function ($order, $amount, $confirmed = true) use ($sales) {
                $sales->payment($order, ['amount' => $amount, 'method' => 'transfer', 'kind' => 'receipt', 'reference' => 'DEMO-'.Str::upper(Str::random(8)),
                    'notes' => 'Simulasi penerimaan bank, dicatat Nadia Putri.'], (string) Str::uuid(), $confirmed);
            };
            $custom = function ($customer, $qty, $title, array $overrides = []) use ($sales) {
                return Order::find($sales->create(['type' => 'custom', 'customer_id' => $customer->id, 'address' => $customer->address, 'delivery_method' => 'delivery',
                    'title' => $title, 'due_date' => today()->addDays(10)->toDateString(), 'quantity' => $qty, 'unit_price' => 4000,
                    'specification' => array_replace(['material' => 'Kraft Paper', 'grammage' => 150, 'dimensions' => '25 × 12 × 32 cm', 'print' => 'Logo 1 warna', 'handle' => 'Tali kertas pilin', 'finishing' => 'Tanpa laminasi'], $overrides)], (string) Str::uuid()));
            };
            $agree = function ($order) use ($sales) {
                $this->schedule($order);
                $this->evidence($order);
                $sales->agreement($order, ['channel' => 'WhatsApp', 'contact' => $order->customer_name, 'agreed_at' => now()->subHour(),
                    'proof_path' => 'demo/agreement-'.$order->id.'.png', 'design_path' => 'demo/design-'.$order->id.'.png'], (string) Str::uuid());
            };
            $issue = function ($order, $material, $qty) use ($production, $users) {
                $need = $order->lines()->first()->productionRequest;

                return WorkOrder::find($production->issue($need, ['quantity' => $order->lines->sum('quantity'), 'operator_id' => $users['operator']->id,
                    'start_date' => today()->toDateString(), 'due_date' => today()->addDays(8)->toDateString(), 'priority' => 'normal',
                    'quality_standard' => 'Cetakan jelas; ukuran sesuai desain; lem kuat; tali tidak lepas; tidak sobek atau bernoda.',
                    'materials' => [['item_id' => $material->id, 'quantity' => $qty]]], (string) Str::uuid()));
            };
            // A: 200 physical, 100 allocated, 100 available; ready for warehouse handover.
            $a = $ready($customers[4], $products[0], 100, 'Kemasan kraft Toko Laras');
            $pay($a, 250000);
            $sales->confirm($a, (string) Str::uuid());
            // B: 500 Custom, agreed v1, verified 50% DP, one SPK; supplier 250 -> 240 good + 10 rejected.
            $b = $custom($customers[0], 500, 'Paperbag logo Kedai Kopi Nusantara');
            $agree($b);
            $pay($b, 1000000);
            $sales->confirm($b, (string) Str::uuid());
            $w = $issue($b, $materials[0], 520);
            $po = PurchaseOrder::find($warehouse->purchase(['supplier_id' => $supplier->id, 'work_order_id' => $w->id,
                'expected_date' => today()->addDays(2)->toDateString(), 'channel' => 'WhatsApp', 'reason' => 'Kekurangan 220 lembar Kraft untuk '.$w->number,
                'lines' => [['item_id' => $materials[0]->id, 'quantity' => 250, 'unit_price' => 1200]]], (string) Str::uuid()));
            $assistant = new Warehouse($users['assistant']);
            $assistant->reviewPurchase($po, true, 'Kebutuhan bahan dan jumlah sudah dicek.', (string) Str::uuid());
            $assistant->contactSupplier($po, ['channel' => 'WhatsApp', 'contact' => $supplier->name, 'notes' => 'Pengiriman PO simulasi telah dikonfirmasi.'], true, (string) Str::uuid());
            $clerk->receivePurchase($po->lines->first(), ['accepted' => 240, 'rejected' => 10, 'reference' => 'SJ-SIMULASI-001', 'notes' => '240 lembar layak; 10 lembar basah, ditahan untuk retur.'], (string) Str::uuid());
            $draft = $ready($customers[1], $products[1], 50, 'Kemasan buket Bloom Florist');
            $pay($draft, 175000, false);
            // A running QC/rework case, using a different material balance.
            $c = $custom($customers[3], 200, 'Goodie bag Studio Ruang', ['material' => 'Duplex Paper', 'grammage' => 230]);
            $agree($c);
            $pay($c, 400000);
            $sales->confirm($c, (string) Str::uuid());
            $wc = $issue($c, $materials[1], 208);
            $clerk->issueMaterial($wc->materials->first(), 208, (string) Str::uuid());
            $this->acceptMaterials($wc);
            foreach ($wc->stages->where('requires_qc', false) as $preparation) {
                $operator->start($preparation, (string) Str::uuid());
                $operator->submit($preparation, 200, null, 'Hasil tahap simulasi selesai dan tercatat.', (string) Str::uuid());
            }
            $stage = $wc->stages->firstWhere('requires_qc', true);
            $operator->start($stage, (string) Str::uuid());
            $operator->submit($stage, 200, null, 'Setoran finishing pelipat siap diperiksa.', (string) Str::uuid());
            $qc->inspect($stage->submissions()->first(), ['passed' => 190, 'failed' => 10, 'defect' => 'Lipatan dan perekatan kurang rapi', 'cause' => 'proses', 'notes' => 'Perbaiki lipatan 10 pcs lalu setorkan ulang.'], (string) Str::uuid());
            // Pickup dispatched; receipt evidence remains to be completed by Sales.
            $done = $ready($customers[2], $products[5], 100, 'Kemasan roti harian');
            $pay($done, 220000);
            $sales->confirm($done, (string) Str::uuid());
            $clerk->ship($done, ['recipient' => 'Sinta - Roti Senja', 'reference' => 'AMBIL-DEMO-001', 'notes' => 'Jumlah dan kondisi diterima baik (simulasi).',
                'lines' => [['line_id' => $done->lines->first()->id, 'quantity' => 100]]], (string) Str::uuid());
            $custom($customers[2], 300, 'Kemasan Roti Senja edisi Natal');
            $short = $ready($customers[5], $products[0], 450, 'Kemasan event - menunggu stok');
            $pay($short, 1125000);
            $sales->waitStock($short, 'Pelanggan simulasi memilih menunggu restock', (string) Str::uuid());
            $revision = $custom($customers[5], 120, 'Goodie bag - revisi logo');
            $agree($revision);
            $spec = $revision->specification;
            $spec['print'] = 'Logo edisi baru 2 warna';
            $sales->revise($revision, ['specification' => $spec, 'reason' => 'Pelanggan meminta revisi logo sebelum SPK; kesepakatan ulang diperlukan.'], (string) Str::uuid());
            // Keep data timestamps real; never fabricate historical verification or approval.
            Settings::put('demo_seeded', now()->toIso8601String());
        });
    }

    public function schedule(Order $order, int $days = 8): void
    {
        $actor = \App\Models\User::where('role', 'production')->firstOrFail();
        $resource = \App\Models\ScheduleResource::firstOrCreate(['name' => 'Antrean SIMULASI '.$order->number], ['notes' => 'Resource demo terpisah, bukan kapasitas perusahaan.']);
        $service = new \App\Services\Scheduling($actor);
        $slot = \App\Models\ScheduleSlot::findOrFail($service->propose(['schedule_resource_id' => $resource->id, 'order_id' => $order->id,
            'start_date' => today(), 'end_date' => today()->addDays($days), 'material_due_date' => today(), 'reason' => 'Jadwal simulasi terpisah untuk demonstrasi.'], (string) Str::uuid()));
        $service->decide($slot, true, 'Jadwal demonstrasi disetujui.', (string) Str::uuid());
    }

    public function acceptMaterials(WorkOrder $work): void
    {
        $service = new \App\Services\MaterialHandover(User::findOrFail($work->operator_id));
        foreach ($work->materialTransfers()->with('lines.receipts')->get() as $transfer) {
            foreach ($transfer->lines as $line) {
                if ($transfer->issued_at && $line->remaining > 0) {
                    $service->receive($line, $line->remaining, 'Fisik simulasi diterima untuk demonstrasi.', (string) Str::uuid());
                }
            }
        }
    }

    public function evidence(Order $order): void
    {
        foreach (['agreement', 'design'] as $type) {
            $img = imagecreatetruecolor(1000, 680);
            $bg = imagecolorallocate($img, 247, 245, 239);
            $ink = imagecolorallocate($img, 31, 53, 74);
            $gold = imagecolorallocate($img, 215, 178, 100);
            imagefill($img, 0, 0, $bg);
            imagefilledrectangle($img, 0, 0, 1000, 95, $ink);
            $white = imagecolorallocate($img, 255, 255, 255);
            imagestring($img, 5, 35, 35, 'PAPERBAG ABADI | SIMULASI DEMO - BUKAN BUKTI PELANGGAN NYATA', $white);
            $spec = $order->specification;
            $summary = ($spec['material'] ?? '').' '.($spec['grammage'] ?? '').' gsm | '.($spec['dimensions'] ?? '');
            $finish = ($spec['print'] ?? '').' | '.($spec['handle'] ?? '').' | '.($spec['finishing'] ?? '');
            $lines = $type === 'agreement' ? ['KESEPAKATAN SIMULASI V'.$order->version, $order->customer_name, $order->title,
                $summary, $finish,
                'Jumlah: '.$order->lines->sum('quantity').' pcs. Harga: Rp'.number_format($order->lines->first()->unit_price, 0, ',', '.').'/pcs. Total: Rp'.number_format($order->total, 0, ',', '.'),
                'DP minimum: '.$order->deposit_percent.'%. Pelunasan sebelum penyerahan.', 'Target: '.$order->due_date->format('d/m/Y'), 'Kanal: WhatsApp (simulasi). Semua rincian disepakati untuk latihan.']
                : ['DESAIN FINAL SIMULASI V'.$order->version, $order->title, $summary, $finish];
            foreach ($lines as $i => $text) {
                imagestring($img, 5, 40, 130 + $i * 42, iconv('UTF-8', 'ASCII//TRANSLIT', $text), $ink);
            }
            if ($type === 'design') {
                imagefilledrectangle($img, 350, 330, 650, 600, $gold);
                imagerectangle($img, 420, 280, 580, 380, $ink);
                imagestring($img, 5, 410, 450, 'NUSANTARA', $ink);
            }
            ob_start();
            imagepng($img);
            $bytes = ob_get_clean();
            imagedestroy($img);
            Storage::put('demo/'.$type.'-'.$order->id.'.png', $bytes);
        }
    }
}

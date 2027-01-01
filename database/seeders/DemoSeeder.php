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
        $database = DB::connection();
        if ($database->getDriverName() !== 'sqlite'
            || (! app()->environment('testing') && (! app()->environment('local') || basename($database->getDatabaseName()) !== 'demo.sqlite'))) {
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
            foreach (['company_name' => 'CV Paperbag Abadi', 'company_address' => 'Jl. Industri Kemasan No. 18, Jakarta Timur',
                'deposit_percent' => 50, 'custom_price' => 4000, 'discount_percent' => 5, 'purchase_limit' => 0] as $key => $value) {
                Settings::put($key, $value);
            }
            $supplier = Supplier::create(['name' => 'PT Kertas Nusantara', 'phone' => '0812-0000-1001', 'address' => 'Jl. Industri No. 12, Jakarta']);
            Supplier::create(['name' => 'CV Sumber Kemasan', 'phone' => '0812-0000-1002', 'address' => 'Jl. Niaga No. 8, Tangerang']);
            $customers = [];
            foreach (['Kedai Kopi Nusantara', 'Bloom Florist', 'Roti Senja', 'Studio Ruang', 'Toko Oleh-oleh Laras', 'Komunitas Kreatif'] as $i => $name) {
                $customers[] = Customer::create(['name' => $name, 'phone' => '0812-0000-200'.($i + 1), 'address' => 'Jl. Merdeka Selatan No. '.($i + 1).', Jakarta', 'notes' => 'Pelanggan aktif korporasi dan ritel.']);
            }
            $materials = [];
            foreach ([['BB-KRF-150', 'Kertas Kraft 150 gsm', 'lembar', 300, 500, 1000], ['BB-DPX-230', 'Kertas Duplex 230 gsm', 'lembar', 450, 300, 700], ['BB-TAL-01', 'Tali kertas pilin', 'meter', 3000, 500, 4000], ['BB-LEM-01', 'Lem paperbag', 'kg', 25, 10, 40]] as $row) {
                [$code,$name,$unit,$stock,$min,$target] = $row;
                $item = Item::create(['code' => $code, 'name' => $name, 'kind' => 'material', 'unit' => $unit, 'minimum' => $min, 'target' => $target, 'supplier_id' => $supplier->id, 'location' => 'Rak bahan A']);
                Ledger::move($users['warehouse'], $item, $stock, 'Saldo awal', 'AWAL-01', 'opening-'.$code, 'Saldo awal persediaan bahan baku.');
                $materials[] = $item;
            }
            $this->call(CatalogDemoSeeder::class);
            $batik = Item::where('catalog_source_id', 'taskainmurah:183')->firstOrFail();
            $flowers = Item::where('catalog_source_id', 'taskainmurah:306')->firstOrFail();
            $plain = Item::where('catalog_source_id', 'taskainmurah:197')->firstOrFail();
            $batik->update(['minimum' => 120, 'target' => 300]);
            Bom::create(['item_id' => $batik->id, 'material_id' => $materials[0]->id, 'per_unit' => 1.04, 'catatan' => 'Standar pemakaian bahan per unit produk.']);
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
                $sales->payment($order, ['amount' => $amount, 'method' => 'transfer', 'kind' => 'receipt', 'reference' => 'TRX-'.Str::upper(Str::random(8)),
                    'notes' => 'Penerimaan transfer bank dikonfirmasi Nadia Putri.'], (string) Str::uuid(), $confirmed);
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
                $slot = \App\Models\ScheduleSlot::where('order_id', $order->id)->where('status', 'confirmed')->first();

                return WorkOrder::find($production->issue($need, ['quantity' => $order->lines->sum('quantity'), 'operator_id' => $users['operator']->id,
                    'start_date' => $slot?->start_date->toDateString() ?? today()->toDateString(),
                    'due_date' => $slot?->end_date->toDateString() ?? today()->addDays(8)->toDateString(),
                    'priority' => 'normal',
                    'quality_standard' => 'Cetakan jelas; ukuran sesuai desain; lem kuat; tali tidak lepas; tidak sobek atau bernoda.',
                    'materials' => [['item_id' => $material->id, 'quantity' => $qty]]], (string) Str::uuid()));
            };
            // Ready for warehouse handover after 100 units are allocated.
            $a = $ready($customers[4], $batik, 100, 'Kemasan kraft Toko Laras');
            $pay($a, $a->total);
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
            $assistant->contactSupplier($po, ['channel' => 'WhatsApp', 'contact' => $supplier->name, 'notes' => 'Pengiriman PO bahan telah dikonfirmasi supplier.'], true, (string) Str::uuid());
            $clerk->receivePurchase($po->lines->first(), ['accepted' => 240, 'rejected' => 10, 'reference' => 'SJ-SUP-001', 'notes' => '240 lembar layak; 10 lembar basah, ditahan untuk retur.'], (string) Str::uuid());
            $draft = $ready($customers[1], $flowers, 50, 'Kemasan buket Bloom Florist');
            $pay($draft, $draft->total, false);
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
                $operator->submit($preparation, 200, null, 'Hasil tahap '.$preparation->name.' selesai dan tercatat.', (string) Str::uuid());
            }
            $stage = $wc->stages->firstWhere('requires_qc', true);
            $operator->start($stage, (string) Str::uuid());
            $operator->submit($stage, 200, null, 'Setoran finishing pelipat siap diperiksa.', (string) Str::uuid());
            $qc->inspect($stage->submissions()->first(), ['passed' => 190, 'failed' => 10, 'defect' => 'Lipatan dan perekatan kurang rapi', 'cause' => 'proses', 'notes' => 'Perbaiki lipatan 10 pcs lalu setorkan ulang.'], (string) Str::uuid());
            // Pickup dispatched with digital signatures attached for audit & presentation.
            $done = $ready($customers[2], $plain, 100, 'Kemasan roti harian');
            $pay($done, $done->total);
            $sales->confirm($done, (string) Str::uuid());
            $gudangSigPath = 'signatures/sj-out/seed-'.$done->id.'.png';
            $pickupRecSigPath = 'signatures/sj-in/seed-'.$done->id.'.png';
            Storage::disk('local')->put($gudangSigPath, \App\Support\SignatureStorage::generateHandwrittenPng($users['clerk']->name));
            Storage::disk('local')->put($pickupRecSigPath, \App\Support\SignatureStorage::generateHandwrittenPng('Sinta - Roti Senja'));
            $clerk->ship($done, ['recipient' => 'Sinta - Roti Senja', 'reference' => 'AMBIL-BPB-001', 'notes' => 'Jumlah dan kondisi barang diterima dalam keadaan baik.',
                'ttd_gudang_path' => $gudangSigPath,
                'lines' => [['line_id' => $done->lines->first()->id, 'quantity' => 100]]], (string) Str::uuid());
            $done->fresh('shipments')->shipments->last()?->update(['ttd_penerima_path' => $pickupRecSigPath]);
            $custom($customers[2], 300, 'Kemasan Roti Senja edisi Natal');
            $short = $ready($customers[5], $batik, 450, 'Kemasan event - menunggu stok');
            $pay($short, $short->total);
            $sales->waitStock($short, 'Pelanggan memilih menunggu ketersediaan stok berikutnya.', (string) Str::uuid());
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
        $resource = \App\Models\ScheduleResource::where('active', true)->orderBy('id')->first()
            ?? \App\Models\ScheduleResource::create(['name' => 'Lini Utama', 'notes' => 'Lini produksi utama.']);
        $lastEnd = \App\Models\ScheduleSlot::active()
            ->where('schedule_resource_id', $resource->id)
            ->whereDoesntHave('workOrder', fn ($w) => $w->where('status', 'closed'))
            ->max('end_date');
        $start = $lastEnd && \Carbon\Carbon::parse($lastEnd)->gte(today())
            ? \Carbon\Carbon::parse($lastEnd)->addDay()->startOfDay()
            : today();
        $end = $start->copy()->addDays($days);
        if ($order->due_date && $end->gt($order->due_date)) {
            $order->update(['due_date' => $end]);
        }
        $service = new \App\Services\Scheduling($actor);
        $service->propose(['schedule_resource_id' => $resource->id, 'order_id' => $order->id,
            'start_date' => $start, 'end_date' => $end, 'material_due_date' => $start, 'reason' => 'Penjadwalan produksi pesanan Custom.'], (string) Str::uuid());
    }

    public function acceptMaterials(WorkOrder $work): void
    {
        $service = new \App\Services\MaterialHandover(User::findOrFail($work->operator_id));
        foreach ($work->materialTransfers()->with('lines.receipts', 'issuer')->get() as $transfer) {
            if ($transfer->issued_at && ! $transfer->ttd_pengirim_path) {
                $sigOut = 'signatures/stb-out/seed-'.$transfer->id.'.png';
                Storage::disk('local')->put($sigOut, \App\Support\SignatureStorage::generateHandwrittenPng($transfer->issuer?->name ?? 'Gudang'));
                $transfer->update(['ttd_pengirim_path' => $sigOut]);
            }
            foreach ($transfer->lines as $line) {
                if ($transfer->issued_at && $line->remaining > 0) {
                    $sigIn = 'signatures/stb-in/seed-'.$line->id.'.png';
                    Storage::disk('local')->put($sigIn, \App\Support\SignatureStorage::generateHandwrittenPng(User::find($work->operator_id)?->name ?? 'Operator'));
                    $service->receive($line, $line->remaining, 'Fisik bahan diterima lengkap dan sesuai surat bahan.', (string) Str::uuid(), ['ttd_penerima_path' => $sigIn]);
                }
            }
        }
    }

    public function evidence(Order $order): void
    {
        foreach (['agreement', 'design'] as $type) {
            $img = imagecreatetruecolor(1000, 680);
            $bg = imagecolorallocate($img, 248, 249, 251);
            $ink = imagecolorallocate($img, 24, 42, 66);
            $green = imagecolorallocate($img, 36, 84, 67);
            $kraft = imagecolorallocate($img, 198, 156, 109);
            $kraftDark = imagecolorallocate($img, 158, 118, 78);
            $cream = imagecolorallocate($img, 255, 255, 255);
            $border = imagecolorallocate($img, 208, 217, 228);

            imagefill($img, 0, 0, $bg);
            imagefilledrectangle($img, 0, 0, 1000, 86, $green);
            imagestring($img, 5, 36, 32, 'CV PAPERBAG ABADI  |  DOKUMEN RESMI OPERASIONAL', $cream);

            $spec = $order->specification;
            $summary = ($spec['material'] ?? '').' '.($spec['grammage'] ?? '').' gsm | '.($spec['dimensions'] ?? '');
            $finish = ($spec['print'] ?? '').' | '.($spec['handle'] ?? '').' | '.($spec['finishing'] ?? '');

            if ($type === 'agreement') {
                imagerectangle($img, 28, 112, 972, 648, $border);
                $lines = [
                    'LEMBAR KESEPAKATAN DESAIN & SPESIFIKASI (V'.$order->version.')',
                    'Pelanggan : '.$order->customer_name,
                    'Pesanan   : '.$order->title,
                    'Material  : '.$summary,
                    'Detail    : '.$finish,
                    'Jumlah    : '.$order->lines->sum('quantity').' pcs  |  Tarif: Rp'.number_format($order->lines->first()->unit_price, 0, ',', '.').'/pcs',
                    'Total     : Rp'.number_format($order->total, 0, ',', '.').'  |  DP Min: '.$order->deposit_percent.'%  |  Target: '.$order->due_date->format('d/m/Y'),
                    'Status    : Spesifikasi dan desain disepakati resmi oleh pelanggan.',
                ];
                foreach ($lines as $i => $text) {
                    imagestring($img, 5, 48, 140 + $i * 44, iconv('UTF-8', 'ASCII//TRANSLIT', $text), $ink);
                }
                imageline($img, 620, 588, 920, 588, $ink);
                imagestring($img, 4, 640, 598, iconv('UTF-8', 'ASCII//TRANSLIT', 'Disetujui: '.$order->customer_name), $ink);
            } else {
                // Clean packaging illustration for custom artwork preview
                imagestring($img, 5, 40, 115, iconv('UTF-8', 'ASCII//TRANSLIT', 'DESAIN KEMASAN CUSTOM V'.$order->version.' - '.$order->title), $ink);
                imagestring($img, 4, 40, 145, iconv('UTF-8', 'ASCII//TRANSLIT', $summary.' | '.$finish), $ink);

                // Bag handle arcs
                imagesetthickness($img, 5);
                imagearc($img, 430, 290, 90, 110, 180, 360, $ink);
                imagearc($img, 570, 290, 90, 110, 180, 360, $ink);
                imagesetthickness($img, 2);

                // Bag main body & gusset
                imagefilledrectangle($img, 330, 290, 670, 610, $kraft);
                imagefilledrectangle($img, 635, 290, 670, 610, $kraftDark);
                imagerectangle($img, 330, 290, 670, 610, $ink);
                imageline($img, 635, 290, 635, 610, $ink);

                // Center brand badge on paperbag
                imagefilledrectangle($img, 385, 385, 585, 485, $cream);
                imagerectangle($img, 385, 385, 585, 485, $green);
                imagestring($img, 5, 405, 412, iconv('UTF-8', 'ASCII//TRANSLIT', mb_strtoupper(mb_substr($order->customer_name, 0, 18))), $green);
                imagestring($img, 3, 415, 444, iconv('UTF-8', 'ASCII//TRANSLIT', $spec['dimensions'] ?? '25 x 12 x 32 cm'), $ink);
            }
            ob_start();
            imagepng($img);
            $bytes = ob_get_clean();
            imagedestroy($img);
            Storage::put('demo/'.$type.'-'.$order->id.'.png', $bytes);
        }
    }
}

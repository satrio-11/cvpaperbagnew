<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Reports;
use App\Services\Sales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class RoleReportsAndSalesDashboardTest extends TestCase
{
    use RefreshDatabase;

    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        foreach (['sales', 'assistant', 'leader', 'production', 'operator', 'qc', 'warehouse', 'clerk'] as $role) {
            $this->users[$role] = User::create([
                'name' => ucfirst($role).' Uji',
                'email' => $role.'@uji.local',
                'role' => $role,
                'password' => 'password',
                'active' => true,
            ]);
        }
    }

    private function token(): string
    {
        return (string) Str::uuid();
    }

    public function test_sales_sidebar_only_has_four_items_and_blocks_reports_url(): void
    {
        $res = $this->actingAs($this->users['sales'])->get(route('dashboard'))->assertOk();
        $res->assertSee('Ringkasan')
            ->assertSee('Pesanan')
            ->assertSee('Katalog produk')
            ->assertSee('Pelanggan')
            ->assertSee('Menunggu kesepakatan')
            ->assertSee('Menunggu pembayaran')
            ->assertSee('Custom dalam produksi')
            ->assertSee('Siap diserahkan')
            ->assertDontSee(route('schedule.index'), false)
            ->assertDontSee(route('reports'), false);

        // Backend strictly forbids reports, print, and CSV export for Sales
        $this->get(route('reports'))->assertForbidden();
        $this->get(route('reports', ['module' => 'sales']))->assertForbidden();
        $this->get(route('reports', ['module' => 'payments', 'export' => 'csv']))->assertForbidden();
        $this->get(route('reports', ['module' => 'sales', 'print' => 1]))->assertForbidden();

        // Operator, QC, and Clerk also stay blocked from managerial reports
        foreach (['operator', 'qc', 'clerk'] as $role) {
            $this->actingAs($this->users[$role])->get(route('reports'))->assertForbidden();
        }
    }

    public function test_sales_order_payment_filter_and_null_due_date_dashboard(): void
    {
        $customer = Customer::create(['name' => 'Kopi Filter', 'phone' => '08111', 'address' => 'Jl. Filter']);
        $item = Item::create(['code' => 'PRD-FLT-01', 'name' => 'Paperbag Ready', 'kind' => 'product', 'unit' => 'pcs', 'stock' => 200, 'reserved' => 0, 'price' => 10000, 'active' => true]);
        $sales = new Sales($this->users['sales']);

        $unpaidId = $sales->create([
            'type' => 'ready',
            'customer_id' => $customer->id,
            'delivery_method' => 'pickup',
            'address' => '',
            'ongkos_kirim' => 0,
            'title' => 'Pesanan Belum Bayar',
            'due_date' => null, // Verifies dashboard handles nullable pickup date safely!
            'lines' => [['item_id' => $item->id, 'quantity' => 5]],
        ], $this->token());

        $paidId = $sales->create([
            'type' => 'ready',
            'customer_id' => $customer->id,
            'delivery_method' => 'pickup',
            'address' => '',
            'ongkos_kirim' => 0,
            'title' => 'Pesanan Lunas',
            'due_date' => null,
            'lines' => [['item_id' => $item->id, 'quantity' => 3]],
        ], $this->token());
        $paidOrder = Order::findOrFail($paidId);
        $proof = UploadedFile::fake()->image('bayar.png')->store('payments', 'local');
        $sales->payment($paidOrder, ['kind' => 'receipt', 'method' => 'transfer', 'amount' => 30000, 'reference' => 'TRF-OK', 'proof_path' => $proof], $this->token(), true);

        // Dashboard renders 200 cleanly even with null due_date
        $this->actingAs($this->users['sales'])->get(route('dashboard'))->assertOk();

        $this->get(route('orders.index', ['pembayaran' => 'belum_lunas']))
            ->assertOk()->assertSee('Pesanan Belum Bayar')->assertDontSee('Pesanan Lunas');
        $this->get(route('orders.index', ['pembayaran' => 'lunas']))
            ->assertOk()->assertSee('Pesanan Lunas')->assertDontSee('Pesanan Belum Bayar');
    }

    public function test_reports_math_distinguishes_receipts_refunds_and_actual_outstanding_for_assistant_and_leader(): void
    {
        $customer = Customer::create(['name' => 'PT Laporan Maju', 'phone' => '08222', 'address' => 'Jl. Laporan']);
        $item = Item::create(['code' => 'PRD-RPT-01', 'name' => 'Box Laporan', 'kind' => 'product', 'unit' => 'pcs', 'stock' => 200, 'reserved' => 0, 'price' => 10000, 'active' => true]);
        $sales = new Sales($this->users['sales']);

        $oId = $sales->create([
            'type' => 'ready',
            'customer_id' => $customer->id,
            'delivery_method' => 'pickup',
            'address' => '',
            'ongkos_kirim' => 0,
            'title' => 'Pesanan Uji Laporan',
            'due_date' => today()->addDays(2)->toDateString(),
            'lines' => [['item_id' => $item->id, 'quantity' => 10]], // Rp100.000
        ], $this->token());
        $order = Order::findOrFail($oId);

        $p1 = UploadedFile::fake()->image('p1.png')->store('payments', 'local');
        $sales->payment($order, ['kind' => 'receipt', 'method' => 'transfer', 'amount' => 100000, 'reference' => 'TRF-100', 'proof_path' => $p1], $this->token(), true);

        // Revise order down to 8 pcs (Rp80.000) before confirm, creating Rp20.000 overpayment, then confirm & refund Rp20.000
        $line = $order->fresh()->lines->first();
        $sales->adjustReady($order->fresh(), [['line_id' => $line->id, 'quantity' => 8]], 'Kurangi jumlah pesanan.', $this->token());
        $sales->confirm($order->fresh(), $this->token());
        $pr = UploadedFile::fake()->image('r1.png')->store('payments', 'local');
        $sales->payment($order->fresh(), ['kind' => 'refund', 'method' => 'transfer', 'amount' => 20000, 'reference' => 'RFD-020', 'proof_path' => $pr, 'notes' => 'Pengembalian kelebihan bayar'], $this->token(), true);

        // Verify exact calculation for Assistant & Leader
        foreach (['assistant', 'leader'] as $role) {
            $this->actingAs($this->users[$role]);
            $payReport = Reports::data('payments', today()->toDateString(), today()->toDateString());
            $this->assertSame('Rp100.000', $payReport['summary']['Pembayaran diterima']);
            $this->assertSame('Rp20.000', $payReport['summary']['Pengembalian dana']);
            $this->assertSame('Rp80.000', $payReport['summary']['Penerimaan bersih']);
            $this->assertSame('Rp0', $payReport['summary']['Sisa pembayaran']);

            $this->get(route('reports', ['module' => 'payments', 'from' => today()->toDateString(), 'to' => today()->toDateString()]))
                ->assertOk()
                ->assertSee('PT Laporan Maju')
                ->assertSee('Rp100.000')
                ->assertSee('Rp20.000')
                ->assertSee('Rp80.000')
                ->assertSee('is-four');

            $this->get(route('reports', ['module' => 'sales', 'from' => today()->toDateString(), 'to' => today()->toDateString()]))
                ->assertOk()
                ->assertSee('PT Laporan Maju')
                ->assertSee('Rp80.000');
        }

        // Warehouse & Production stay scoped strictly to their own reports
        $this->actingAs($this->users['warehouse'])->get(route('reports', ['module' => 'inventory']))->assertOk();
        $this->get(route('reports', ['module' => 'sales']))->assertForbidden();
        $this->actingAs($this->users['production'])->get(route('reports', ['module' => 'production']))->assertOk();
        $this->get(route('reports', ['module' => 'payments']))->assertForbidden();
    }
}

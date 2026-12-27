<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Order;
use App\Models\ScheduleSlot;
use App\Models\Stage;
use App\Models\User;
use App\Services\Production;
use App\Services\Sales;
use App\Services\Scheduling;
use App\Support\ScheduleDates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SatrioScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_early_decision_survives_design_upload_expiry_and_partial_spks(): void
    {
        $this->travelTo(Carbon::parse('2026-12-28 09:00', 'Asia/Jakarta'));
        Storage::fake('local');
        [$sales, $user, $order] = $this->custom();
        $head = User::factory()->create(['role' => 'production']);
        $slot = ScheduleSlot::forSource($order)->active()->sole();
        $this->assertSame('tentative', $slot->status);
        $this->assertSame('2026-12-30', $slot->preparation_date->toDateString());
        $this->assertSame('2026-12-31', $slot->material_due_date->toDateString());
        $this->assertSame('2026-12-31', $slot->start_date->toDateString());
        $this->assertSame('2027-01-02', $slot->end_date->toDateString());

        $decision = route('schedule.decide', $slot);
        $this->actingAs($user)->get(route('orders.show', $order))->assertOk()
            ->assertSee('Menunggu konfirmasi Kepala Produksi')->assertDontSee(route('schedule.index'), false);
        $this->get(route('schedule.index'))->assertForbidden();
        $this->post(route('schedule.store'), [])->assertForbidden();
        $this->post($decision, [])->assertForbidden();

        $this->actingAs($head)->get(route('schedule.index', ['status' => 'tentative']))->assertOk()
            ->assertSee($order->number)->assertSee('Konfirmasi jadwal');
        $this->post($decision, ['operation_token' => $this->token(), 'decision' => 'confirm'])->assertSessionHasNoErrors();
        $this->post($decision, ['operation_token' => $this->token(), 'decision' => 'confirm'])->assertSessionHasNoErrors();
        $this->assertSame(1, AuditEvent::where('subject_type', 'schedule')->where('subject_id', $slot->id)
            ->where('action', 'Jadwal dikonfirmasi Kepala Produksi')->count());

        $this->travel(50)->hours();
        $this->actingAs($user)->get(route('orders.show', $order))->assertOk()->assertDontSee('Menunggu konfirmasi Kepala Produksi');
        $this->post(route('orders.design', $order), ['version' => $order->version,
            'design' => UploadedFile::fake()->image('draf-desain.png', 32, 32)])->assertSessionHasNoErrors();
        $this->post(route('orders.action', [$order, 'agreement']), ['operation_token' => $this->token(), 'contact' => 'Pembeli simulasi',
            'channel' => 'Email', 'agreed_at' => now()->subMinute()->format('Y-m-d H:i'),
            'proof' => UploadedFile::fake()->image('persetujuan.png', 48, 48)])->assertSessionHasNoErrors();
        $sales->payment($order, ['amount' => 400000, 'method' => 'transfer', 'reference' => 'DP-SAT-001'], $this->token(), true);
        $sales->confirm($order, $this->token());
        $paper = Item::create(['code' => 'KRAFT-150', 'name' => 'Kraft 150', 'kind' => 'material', 'unit' => 'lembar']);
        $operator = User::factory()->create(['role' => 'operator']);
        $need = $order->lines()->sole()->productionRequest;
        $production = new Production($head);
        foreach ([80, 120] as $quantity) {
            $production->issue($need, ['quantity' => $quantity, 'operator_id' => $operator->id,
                'priority' => 'normal', 'quality_standard' => 'Periksa mutu produk.',
                'materials' => [['item_id' => $paper->id, 'quantity' => $quantity]], 'stages' => Stage::QC_CHECKPOINTS], $this->token());
        }
        $work = $need->workOrders()->get();
        $this->assertSame([80, 120], $work->pluck('quantity')->all());
        $this->assertSame(0, $need->fresh()->remaining);
        $this->assertTrue($work->every(fn ($entry) => $entry->start_date->isSameDay($slot->start_date)));
        $this->assertSame($slot->id, $order->fresh()->current_agreement->snapshot['schedule']['id']);
        $this->assertSame(1, ScheduleSlot::forSource($order)->active()->count());
    }

    public function test_delayed_material_approval_proposes_new_dates_without_mutating_customer_deadline(): void
    {
        $this->travelTo(Carbon::parse('2026-12-28 09:00', 'Asia/Jakarta'));
        [, , $order] = $this->custom();
        $head = User::factory()->create(['role' => 'production']);
        $slot = ScheduleSlot::forSource($order)->active()->sole();
        (new Scheduling($head))->decide($slot, true, '', $this->token());
        $approved = Carbon::parse('2026-12-31 11:00', 'Asia/Jakarta');

        $dates = ScheduleDates::estimate($slot->fresh()->confirmed_at, $approved);
        $this->assertSame('2027-01-03', $dates['materials']->toDateString());
        $this->assertSame('2027-01-02', $dates['target']->toDateString());
        $proposal = ScheduleDates::materialRisk($slot->fresh(), $approved);
        $this->assertSame('2027-01-03', $proposal['start']->toDateString());
        $this->assertSame('2027-01-05', $proposal['end']->toDateString());
        $this->assertSame('2027-01-07', $order->fresh()->due_date->toDateString());
        $this->assertSame('2027-01-02', $slot->fresh()->end_date->toDateString());
    }

    public function test_only_capacity_changes_replace_decision_and_expired_requests_cannot_be_confirmed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-28 09:00', 'Asia/Jakarta'));
        [$sales, , $order] = $this->custom();
        $role = User::factory()->create(['role' => 'production']);
        $scheduling = new Scheduling($role);
        $slot = ScheduleSlot::forSource($order)->active()->sole();
        $scheduling->decide($slot, true, '', $this->token());
        $sales->revise($order, ['specification' => $order->specification, 'unit_price' => 5500,
            'reason' => 'Harga berubah, kapasitas tetap.'], $this->token());
        $order->refresh();
        $this->assertSame($slot->id, ScheduleSlot::confirmedFor($order)->id);
        $sales->revise($order, ['specification' => $order->specification, 'quantity' => 210,
            'reason' => 'Jumlah pelanggan berubah.'], $this->token());
        $order->refresh();
        $replacement = ScheduleSlot::forSource($order)->active()->sole();
        $this->assertNull(ScheduleSlot::confirmedFor($order));
        $this->assertSame('cancelled', $slot->fresh()->status);
        $this->travel(49)->hours();
        try {
            $scheduling->decide($replacement, true, '', $this->token());
            $this->fail('Permintaan yang kedaluwarsa harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('sudah berakhir', $e->getMessage());
        }
        $this->assertNotSame($replacement->id, $scheduling->renew($replacement, $this->token()));
        $this->assertSame(1, ScheduleSlot::forSource($order)->active()->count());
    }

    private function custom(): array
    {
        $user = User::factory()->create(['role' => 'sales']);
        $sales = new Sales($user);
        $customer = Customer::create(['name' => 'Pembeli simulasi', 'address' => 'Alamat simulasi']);
        $order = Order::findOrFail($sales->create(['type' => 'custom', 'customer_id' => $customer->id,
            'title' => 'Pesanan 200 pcs', 'quantity' => 200, 'unit_price' => 4000, 'delivery_method' => 'pickup',
            'due_date' => '2027-01-07', 'specification' => ['material' => 'Kraft', 'grammage' => 150, 'dimensions' => '25x12x32',
                'print' => 'Logo', 'handle' => 'Pilin', 'finishing' => 'Tanpa laminasi']], $this->token()));

        return [$sales, $user, $order];
    }

    private function token(): string
    {
        return (string) Str::uuid();
    }
}

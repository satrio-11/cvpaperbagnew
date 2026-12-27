<?php

namespace App\Services;

use App\Models\Order;
use App\Models\ProductionRequest;
use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use App\Support\ScheduleDates;
use App\Support\Settings;
use Carbon\Carbon;
use Carbon\CarbonImmutable;

class Scheduling extends Operation
{
    public function queue(?Order $order, ?ProductionRequest $request = null): ?ScheduleSlot
    {
        $existing = ScheduleSlot::forSource($order, $request)->active()->latest('id')->first();
        if ($existing) {
            return $existing;
        }
        $resource = ScheduleResource::where('active', true)->orderBy('id')->first();
        if (! $resource) {
            return null;
        }
        $dates = $this->plan($resource->id);
        $slot = ScheduleSlot::create(['schedule_resource_id' => $resource->id,
            'order_id' => $order?->id, 'order_version' => $order?->version, 'production_request_id' => $request?->id,
            'start_date' => $dates['start'], 'end_date' => $dates['end'], 'material_due_date' => $dates['materials'],
            'preparation_date' => $dates['preparation'], 'auto_proposed' => true, 'status' => 'tentative',
            'expires_at' => now()->addHours((int) Settings::get('schedule_tentative_hours', 48)),
            'reason' => 'Perkiraan awal dari persiapan H+2, kesiapan bahan B+3, dan target H+5.',
            'created_by' => $this->actor->id]);
        $this->audit('schedule', $slot->id, 'Permintaan jadwal dibuat otomatis', ['source' => $order?->number ?? $request?->number]);

        return $slot;
    }

    public static function plan(int $resource, ?int $skip = null, ?CarbonImmutable $earliest = null, ?int $duration = null): array
    {
        $dates = ScheduleDates::estimate();
        $dates['end'] = $dates['target'];
        $duration ??= (int) $dates['start']->diffInDays($dates['end']);
        if ($earliest) {
            $dates['start'] = $earliest->max(CarbonImmutable::today(config('app.timezone')));
            $dates['end'] = $dates['start']->addDays($duration);
        }
        $occupied = ScheduleSlot::reservesCapacity()->where('schedule_resource_id', $resource)
            ->when($skip, fn ($query) => $query->whereKeyNot($skip))
            ->whereDate('end_date', '>=', $dates['start'])->orderBy('start_date')->orderBy('end_date')->get();
        foreach ($occupied as $slot) {
            if ($slot->start_date->gt($dates['end'])) {
                break;
            }
            if ($slot->end_date->gte($dates['start'])) {
                $dates['start'] = CarbonImmutable::instance($slot->end_date)->addDay();
                $dates['end'] = $dates['start']->addDays($duration);
            }
        }

        return $dates;
    }

    public function renew(ScheduleSlot $slot, string $token): int
    {
        return $this->run('production.manage', $token, 'schedule.renew.'.$slot->id, function () use ($slot) {
            $order = $slot->order_id ? Order::lockForUpdate()->findOrFail($slot->order_id) : null;
            $request = $slot->production_request_id ? ProductionRequest::lockForUpdate()->findOrFail($slot->production_request_id) : null;
            $old = $slot->fresh();
            $this->ensure($old->status === 'tentative' && $old->expires_at?->isPast()
                && (! $order || ($order->status === 'draft' && $old->order_version === $order->version)),
                'Permintaan jadwal masih aktif atau sumbernya telah berubah.');
            $replacement = $this->queue($order, $request);
            $this->ensure($replacement !== null, 'Daftarkan antrean kerja yang aktif terlebih dahulu.');
            $old->update(['status' => 'cancelled']);

            return $replacement->id;
        });
    }

    public function resource(string $name, string $notes, string $token): int
    {
        return $this->run('production.manage', $token, 'schedule.resource', function () use ($name, $notes) {
            $resource = ScheduleResource::create(['name' => $name, 'notes' => $notes]);
            $this->audit('schedule_resource', $resource->id, 'Antrean kerja didaftarkan', ['name' => $name, 'notes' => $notes]);

            return $resource->id;
        });
    }

    public function propose(array $data, string $token): int
    {
        return $this->run('schedule.request', $token, 'schedule.propose', function () use ($data) {
            $order = ! empty($data['order_id']) ? Order::lockForUpdate()->findOrFail($data['order_id']) : null;
            $request = ! empty($data['production_request_id']) ? ProductionRequest::lockForUpdate()->findOrFail($data['production_request_id']) : null;
            $resource = ScheduleResource::where('active', true)->lockForUpdate()->findOrFail($data['schedule_resource_id']);
            $this->ensure(($order !== null) !== ($request !== null), 'Pilih tepat satu sumber pesanan atau Restock.');
            $this->ensure(! $order || ($order->type === 'custom' && $order->status === 'draft' && ! $order->current_agreement), 'Jadwal pesanan yang sudah disepakati perlu revisi lebih dahulu.');
            $this->ensure(! $request || ($this->actor->can('production.manage') && $request->type === 'restock' && $request->remaining > 0), 'Restock hanya dijadwalkan Kepala Produksi.');
            $start = Carbon::parse($data['start_date'])->startOfDay();
            $end = Carbon::parse($data['end_date'])->startOfDay();
            $materialDue = Carbon::parse($data['material_due_date'])->startOfDay();
            $this->ensure($start->gte(today()) && $end->gte($start) && $materialDue->lte($start), 'Periksa tanggal mulai, selesai dan kesiapan bahan.');
            $this->ensure(! $order || $end->lte($order->due_date), 'Target pelanggan lebih awal dari slot selesai. Revisi target dengan persetujuan pelanggan.');
            $source = ScheduleSlot::query()->when($order, fn ($q) => $q->where('order_id', $order->id))->when($request, fn ($q) => $q->where('production_request_id', $request->id));
            $this->ensure(! (clone $source)->whereNotNull('work_order_id')->exists(), 'Sumber sudah mempunyai SPK terjadwal. Tinjau pekerjaan aktif sebelum mengubah.');
            $source->active()->update(['status' => 'cancelled', 'updated_at' => now()]);
            $this->ensure(! ScheduleSlot::reservesCapacity()->where('schedule_resource_id', $resource->id)->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)->exists(), 'Jadwal bentrok dengan Custom atau Restock lain pada antrean ini.');
            $slot = ScheduleSlot::create(['schedule_resource_id' => $resource->id, 'order_id' => $order?->id,
                'order_version' => $order?->version, 'production_request_id' => $request?->id,
                'start_date' => $start, 'end_date' => $end, 'material_due_date' => $materialDue,
                'expires_at' => now()->addHours(48), 'reason' => $data['reason'], 'created_by' => $this->actor->id]);
            $this->audit('schedule', $slot->id, 'Slot tentatif diajukan', ['source' => $order?->number ?? $request?->number, 'reason' => $data['reason']]);

            return $slot->id;
        });
    }

    public function decide(ScheduleSlot $slot, bool $confirm, string $reason, string $token, array $changes = []): int
    {
        return $this->run('production.manage', $token, 'schedule.decide.'.$slot->id, function () use ($slot, $confirm, $reason, $changes) {
            $order = $slot->order_id ? Order::lockForUpdate()->findOrFail($slot->order_id) : null;
            if ($slot->production_request_id) {
                ProductionRequest::lockForUpdate()->findOrFail($slot->production_request_id);
            }
            $slot = $slot->fresh();
            if ($confirm && $slot->status === 'confirmed') {
                return $slot->id;
            }
            $resource = ScheduleResource::where('active', true)->lockForUpdate()
                ->findOrFail($changes['schedule_resource_id'] ?? $slot->schedule_resource_id);
            $this->ensure(! $slot->work_order_id, 'Jadwal sudah menjadi SPK; pekerjaan aktif tidak boleh diputus diam-diam.');
            $manual = filled($changes['start_date'] ?? null) || filled($changes['preparation_date'] ?? null) || filled($changes['end_date'] ?? null)
                || filled($changes['material_due_date'] ?? null) || $resource->id !== $slot->schedule_resource_id;
            $this->ensure(($confirm && ! $manual) || mb_strlen(trim($reason)) >= 5, 'Catat alasan perubahan atau pembatalan jadwal.');
            $this->ensure(! $order || ($order->status === 'draft' && ! $order->current_agreement && $slot->order_version === $order->version), 'Kesepakatan aktif perlu direvisi sebelum mengubah jadwal.');
            if ($confirm) {
                $this->ensure($slot->status === 'tentative' && $slot->expires_at?->isFuture(), 'Slot tentatif sudah berakhir atau tidak aktif. Ajukan ulang.');
                $plan = self::plan($resource->id, $slot->id);
                $preparation = CarbonImmutable::parse($changes['preparation_date']
                    ?? ($slot->auto_proposed ? $plan['preparation'] : ($slot->preparation_date ?? $slot->start_date)));
                $materials = Carbon::parse($changes['material_due_date'] ?? ($slot->auto_proposed ? $plan['materials'] : $slot->material_due_date));
                if ($slot->auto_proposed && $manual) {
                    $plan = self::plan($resource->id, $slot->id, $preparation->max($materials));
                }
                $start = Carbon::parse($changes['start_date'] ?? ($slot->auto_proposed ? $plan['start'] : $slot->start_date));
                $end = Carbon::parse($changes['end_date'] ?? ($slot->auto_proposed ? $plan['end'] : $slot->end_date));
                $this->ensure($start->gte(today()) && $end->gte($start) && $materials->lte($start) && $preparation->lte($start),
                    'Periksa urutan persiapan, bahan siap, mulai fisik, dan selesai.');
                $this->ensure(! $order || $end->lte($order->due_date), 'Target pelanggan belum layak. Sampaikan usulan selesai '.$end->format('d/m/Y').' sebelum menyepakati pesanan.');
                $this->ensure(! ScheduleSlot::reservesCapacity()->where('schedule_resource_id', $resource->id)->whereKeyNot($slot->id)
                    ->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)->exists(),
                    'Slot berbenturan. Usulan tersedia mulai '.$plan['start']->format('d/m/Y').'.');
                $slot->update(['status' => 'confirmed', 'confirmed_by' => $this->actor->id, 'confirmed_at' => now(), 'expires_at' => null,
                    'schedule_resource_id' => $resource->id, 'preparation_date' => $preparation,
                    'start_date' => $start, 'end_date' => $end, 'material_due_date' => $materials,
                    'reason' => filled($reason) ? $reason : $slot->reason]);
            } else {
                $this->ensure($slot->status !== 'cancelled', 'Slot sudah dibatalkan.');
                $slot->update(['status' => 'cancelled']);
            }
            $this->audit('schedule', $slot->id, $confirm ? 'Jadwal dikonfirmasi Kepala Produksi' : 'Jadwal dibatalkan', ['reason' => $reason]);

            return $slot->id;
        });
    }
}

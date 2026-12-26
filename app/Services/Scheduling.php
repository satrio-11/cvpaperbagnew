<?php

namespace App\Services;

use App\Models\Order;
use App\Models\ProductionRequest;
use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use Carbon\Carbon;

class Scheduling extends Operation
{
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
            $resource = ScheduleResource::where('active', true)->lockForUpdate()->findOrFail($data['schedule_resource_id']);
            $order = ! empty($data['order_id']) ? Order::lockForUpdate()->findOrFail($data['order_id']) : null;
            $request = ! empty($data['production_request_id']) ? ProductionRequest::lockForUpdate()->findOrFail($data['production_request_id']) : null;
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
            $this->ensure(! ScheduleSlot::active()->where('schedule_resource_id', $resource->id)->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)->exists(), 'Jadwal bentrok dengan Custom atau Restock lain pada antrean ini.');
            $slot = ScheduleSlot::create(['schedule_resource_id' => $resource->id, 'order_id' => $order?->id,
                'order_version' => $order?->version, 'production_request_id' => $request?->id,
                'start_date' => $start, 'end_date' => $end, 'material_due_date' => $materialDue,
                'expires_at' => now()->addHours(48), 'reason' => $data['reason'], 'created_by' => $this->actor->id]);
            $this->audit('schedule', $slot->id, 'Slot tentatif diajukan', ['source' => $order?->number ?? $request?->number, 'reason' => $data['reason']]);

            return $slot->id;
        });
    }

    public function decide(ScheduleSlot $slot, bool $confirm, string $reason, string $token): int
    {
        return $this->run('production.manage', $token, 'schedule.decide.'.$slot->id, function () use ($slot, $confirm, $reason) {
            ScheduleResource::lockForUpdate()->findOrFail($slot->schedule_resource_id);
            $slot = $slot->fresh();
            $this->ensure(! $slot->work_order_id, 'Jadwal sudah menjadi SPK; pekerjaan aktif tidak boleh diputus diam-diam.');
            $this->ensure(mb_strlen(trim($reason)) >= 5, 'Catat alasan keputusan jadwal.');
            $this->ensure(! $slot->order || ($slot->order->status === 'draft' && ! $slot->order->current_agreement && $slot->order_version === $slot->order->version), 'Kesepakatan aktif perlu direvisi sebelum mengubah jadwal.');
            if ($confirm) {
                $this->ensure($slot->status === 'tentative' && $slot->expires_at?->isFuture(), 'Slot tentatif sudah berakhir atau tidak aktif. Ajukan ulang.');
                $this->ensure($slot->start_date->gte(today()), 'Tanggal mulai sudah lewat. Ajukan jadwal yang sesuai antrean terbaru.');
                $this->ensure(! ScheduleSlot::active()->where('schedule_resource_id', $slot->schedule_resource_id)->whereKeyNot($slot->id)->whereDate('start_date', '<=', $slot->end_date)->whereDate('end_date', '>=', $slot->start_date)->exists(), 'Slot berbenturan.');
            } else {
                $this->ensure($slot->status !== 'cancelled', 'Slot sudah dibatalkan.');
            }
            $slot->update(['status' => $confirm ? 'confirmed' : 'cancelled', 'confirmed_by' => $this->actor->id]);
            $this->audit('schedule', $slot->id, $confirm ? 'Jadwal dikonfirmasi Kepala Produksi' : 'Jadwal dibatalkan', ['reason' => $reason]);

            return $slot->id;
        });
    }
}

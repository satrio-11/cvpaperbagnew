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
            $this->ensure(! $order || ($order->type === 'custom' && in_array($order->status, ['draft', 'confirmed'], true)), 'Jadwal hanya untuk pesanan Custom draf atau yang sudah disahkan.');
            $this->ensure(! $request || ($this->actor->can('production.manage') && $request->type === 'restock' && $request->remaining > 0), 'Restock hanya dijadwalkan Kepala Produksi.');
            $start = Carbon::parse($data['start_date'])->startOfDay();
            $end = Carbon::parse($data['end_date'])->startOfDay();
            $materialDue = Carbon::parse($data['material_due_date'] ?? $data['start_date'])->startOfDay();
            $this->ensure($start->gte(today()) && $end->gte($start) && $materialDue->lte($start), 'Periksa tanggal mulai, selesai dan kesiapan bahan.');
            $this->ensure(! $order || $end->lte($order->due_date), 'Target pelanggan lebih awal dari slot selesai. Revisi target dengan persetujuan pelanggan.');
            $source = ScheduleSlot::query()->when($order, fn ($q) => $q->where('order_id', $order->id))->when($request, fn ($q) => $q->where('production_request_id', $request->id));
            $this->ensure(! (clone $source)->whereNotNull('work_order_id')->exists(), 'Sumber sudah mempunyai SPK terjadwal. Tinjau pekerjaan aktif sebelum mengubah.');
            $source->active()->update(['status' => 'cancelled', 'updated_at' => now()]);
            $this->ensure(! ScheduleSlot::active()->where('schedule_resource_id', $resource->id)
                ->whereDoesntHave('workOrder', fn ($w) => $w->where('status', 'closed'))
                ->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)->exists(),
                'Jadwal bentrok dengan Custom atau Restock lain pada antrean ini.');
            $slot = ScheduleSlot::create(['schedule_resource_id' => $resource->id, 'order_id' => $order?->id,
                'order_version' => $order?->version, 'production_request_id' => $request?->id,
                'start_date' => $start, 'end_date' => $end, 'material_due_date' => $materialDue,
                'status' => 'confirmed', 'expires_at' => null, 'reason' => $data['reason'],
                'created_by' => $this->actor->id, 'confirmed_by' => $this->actor->id]);
            $this->audit('schedule', $slot->id, 'Jadwal ditetapkan Kepala Produksi', ['source' => $order?->number ?? $request?->number, 'reason' => $data['reason']]);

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
            $this->ensure(! $slot->order || $slot->order_version === $slot->order->version, 'Versi pesanan sudah berubah. Tinjau jadwal terbaru.');
            if ($confirm) {
                $this->ensure($slot->status === 'tentative' && $slot->expires_at?->isFuture(), 'Slot tentatif sudah berakhir atau tidak aktif. Ajukan ulang.');
                $this->ensure($slot->start_date->gte(today()), 'Tanggal mulai sudah lewat. Ajukan jadwal yang sesuai antrean terbaru.');
                $this->ensure(! ScheduleSlot::active()->where('schedule_resource_id', $slot->schedule_resource_id)->whereKeyNot($slot->id)
                    ->whereDoesntHave('workOrder', fn ($w) => $w->where('status', 'closed'))
                    ->whereDate('start_date', '<=', $slot->end_date)->whereDate('end_date', '>=', $slot->start_date)->exists(), 'Slot berbenturan.');
            } else {
                $this->ensure($slot->status !== 'cancelled', 'Slot sudah dibatalkan.');
            }
            $slot->update(['status' => $confirm ? 'confirmed' : 'cancelled', 'confirmed_by' => $this->actor->id]);
            $this->audit('schedule', $slot->id, $confirm ? 'Jadwal dikonfirmasi Kepala Produksi' : 'Jadwal dibatalkan', ['reason' => $reason]);

            return $slot->id;
        });
    }

    public function reschedule(ScheduleSlot $slot, array $data, string $token): int
    {
        return $this->run('production.manage', $token, 'schedule.reschedule.'.$slot->id, function () use ($slot, $data) {
            $slot = ScheduleSlot::lockForUpdate()->findOrFail($slot->id)->load(['order', 'productionRequest', 'workOrder']);
            $resourceId = (int) ($data['schedule_resource_id'] ?? $slot->schedule_resource_id);
            $resource = ScheduleResource::where('active', true)->lockForUpdate()->findOrFail($resourceId);

            $this->ensure($slot->status !== 'cancelled', 'Slot yang sudah dibatalkan tidak dapat dijadwalkan ulang.');
            $work = $slot->workOrder;
            $this->ensure(! $work || $work->status !== 'closed', 'SPK terkait sudah ditutup; jadwal tidak dapat diubah.');

            $reason = trim((string) ($data['reason'] ?? ''));
            $this->ensure(mb_strlen($reason) >= 5, 'Alasan perubahan jadwal wajib diisi minimal 5 karakter.');

            $start = Carbon::parse($data['start_date'])->startOfDay();
            $end = Carbon::parse($data['end_date'])->startOfDay();
            $materialDue = Carbon::parse($data['material_due_date'] ?? $data['start_date'])->startOfDay();
            $this->ensure($end->gte($start) && $materialDue->lte($start), 'Periksa tanggal mulai, selesai, dan kesiapan bahan.');
            $this->ensure(! $slot->order || $end->lte($slot->order->due_date), 'Target pelanggan lebih awal dari slot selesai baru. Ajukan revisi pesanan terlebih dahulu.');

            $earliestProgress = $slot->earliestProgressDate();
            $latestProgress = $slot->latestProgressDate();
            if ($work && ($work->status === 'running' || $earliestProgress !== null)) {
                if ($earliestProgress) {
                    $this->ensure($start->lte($earliestProgress), 'SPK sudah berjalan sejak '.$earliestProgress->format('d/m/Y').'. Tanggal mulai tidak boleh digeser melewati progres tercatat.');
                }
                if ($latestProgress) {
                    $this->ensure($end->gte($latestProgress), 'Pemotongan tanggal selesai tidak diizinkan melewati progres/batch yang sudah tercatat pada '.$latestProgress->format('d/m/Y').'.');
                }
                $this->ensure($end->gte(today()), 'SPK yang sedang berjalan tidak boleh dipotong selesai sebelum hari ini.');
            } else {
                $this->ensure($start->gte(today()), 'Tanggal mulai baru minimal hari ini.');
            }

            $conflict = ScheduleSlot::active()
                ->where('schedule_resource_id', $resource->id)
                ->whereKeyNot($slot->id)
                ->whereDoesntHave('workOrder', fn ($w) => $w->where('status', 'closed'))
                ->whereDate('start_date', '<=', $end)
                ->whereDate('end_date', '>=', $start)
                ->exists();
            $this->ensure(! $conflict, 'Jadwal bentrok dengan Custom atau Restock lain pada antrean ini.');

            $before = [
                'schedule_resource_id' => $slot->schedule_resource_id,
                'start_date' => $slot->start_date->toDateString(),
                'end_date' => $slot->end_date->toDateString(),
                'material_due_date' => $slot->material_due_date->toDateString(),
            ];

            $slot->update([
                'schedule_resource_id' => $resource->id,
                'start_date' => $start,
                'end_date' => $end,
                'material_due_date' => $materialDue,
                'reason' => $reason,
                'rescheduled_by' => $this->actor->id,
                'rescheduled_at' => now(),
                'reschedule_count' => (int) $slot->reschedule_count + 1,
                'expires_at' => $slot->status === 'tentative' ? now()->addHours(48) : $slot->expires_at,
            ]);

            if ($work) {
                $work->update(['start_date' => $start, 'due_date' => $end]);
                $this->audit('work', $work->id, 'Jadwal SPK diubah (reschedule)', [
                    'slot_id' => $slot->id,
                    'before' => $before,
                    'after' => ['schedule_resource_id' => $resource->id, 'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(), 'material_due_date' => $materialDue->toDateString()],
                    'reason' => $reason,
                ]);
            }

            if ($slot->production_request_id) {
                \App\Models\WorkOrder::where('production_request_id', $slot->production_request_id)
                    ->where('status', '!=', 'closed')
                    ->whereKeyNot($work?->id ?? 0)
                    ->update(['start_date' => $start, 'due_date' => $end]);
            }

            $this->audit('schedule', $slot->id, 'Slot dijadwalkan ulang Kepala Produksi', [
                'work_order' => $work?->number,
                'before' => $before,
                'after' => ['schedule_resource_id' => $resource->id, 'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(), 'material_due_date' => $materialDue->toDateString()],
                'reason' => $reason,
            ]);

            if ($before['material_due_date'] !== $materialDue->toDateString()) {
                $label = $work?->number ?? $slot->order?->number ?? $slot->productionRequest?->number ?? 'Jadwal #'.$slot->id;
                NotificationHub::notifyRoles(
                    ['warehouse', 'clerk'],
                    'material_due_changed',
                    'Tenggat kesiapan bahan berubah',
                    $label.': tenggat kesiapan bahan diubah dari '.Carbon::parse($before['material_due_date'])->format('d/m/Y').' menjadi '.$materialDue->format('d/m/Y').'.',
                    route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan']),
                    $work ? 'work' : 'schedule',
                    $work?->id ?? $slot->id,
                    $this->actor
                );
            }

            return $slot->id;
        });
    }
}

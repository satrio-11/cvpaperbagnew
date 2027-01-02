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
            $resource = ScheduleResource::create([
                'name' => $name,
                'notes' => $notes,
                'daily_capacity' => 2000,
                'overtime_limit' => 200,
                'work_days' => [1, 2, 3, 4, 5, 6],
                'category_capacities' => ['paperbag' => 2000, 'box' => 600, 'spunbond' => 800],
            ]);
            $this->audit('schedule_resource', $resource->id, 'Lini produksi didaftarkan', ['name' => $name, 'notes' => $notes]);

            return $resource->id;
        });
    }

    public function updateCapacity(ScheduleResource $resource, array $data, string $token): int
    {
        return $this->run('production.manage', $token, 'schedule.capacity.'.$resource->id, function () use ($resource, $data) {
            $resource = ScheduleResource::lockForUpdate()->findOrFail($resource->id);
            $workDays = array_values(array_unique(array_map('intval', $data['work_days'] ?? [])));
            sort($workDays);
            $this->ensure($workDays !== [] && collect($workDays)->every(fn ($d) => $d >= 1 && $d <= 7), 'Pilih minimal satu hari kerja yang valid.');

            $daily = (int) $data['daily_capacity'];
            $overtime = (int) $data['overtime_limit'];
            $this->ensure($daily >= 1 && $overtime >= 0, 'Kapasitas harian minimal 1 pcs dan lembur tidak boleh negatif.');

            $catCaps = [
                'paperbag' => max(1, (int) ($data['category_capacities']['paperbag'] ?? $daily)),
                'box' => max(1, (int) ($data['category_capacities']['box'] ?? max(1, (int) round($daily * 0.6)))),
                'spunbond' => max(1, (int) ($data['category_capacities']['spunbond'] ?? max(1, (int) round($daily * 0.8)))),
            ];

            $before = DailyCapacity::settings($resource);
            $resource->update([
                'daily_capacity' => $daily,
                'overtime_limit' => $overtime,
                'work_days' => $workDays,
                'category_capacities' => $catCaps,
            ]);

            $this->audit('schedule_resource', $resource->id, 'Kapasitas produksi harian diperbarui', [
                'before' => $before,
                'after' => DailyCapacity::settings($resource->fresh()),
            ]);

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

            $source = ScheduleSlot::query()->when($order, fn ($q) => $q->where('order_id', $order->id))->when($request, fn ($q) => $q->where('production_request_id', $request->id));
            $this->ensure(! (clone $source)->whereNotNull('work_order_id')->exists(), 'Sumber sudah mempunyai SPK terjadwal. Tinjau pekerjaan aktif sebelum mengubah.');

            $qty = DailyCapacity::quantityFor($request ?? $order);
            $category = DailyCapacity::categoryFor($request ?? $order);
            $allowOvertime = ! empty($data['allow_overtime']);

            $check = DailyCapacity::validateSpan($resource, $qty, $start, $end, $category, $allowOvertime);
            $this->ensure($check['ok'], 'Kapasitas harian tidak mencukupi pada rentang tanggal yang dipilih (kurang '.number_format($check['unallocated'], 0, ',', '.').' pcs). Perpanjang rentang tanggal atau setujui lembur jika masih dalam batas.');

            $source->active()->update(['status' => 'cancelled', 'updated_at' => now()]);

            $allocStart = Carbon::parse($check['allocations'][0]['date'])->startOfDay();
            $allocEnd = Carbon::parse(end($check['allocations'])['date'])->startOfDay();

            $slot = ScheduleSlot::create([
                'schedule_resource_id' => $resource->id,
                'order_id' => $order?->id,
                'order_version' => $order?->version,
                'production_request_id' => $request?->id,
                'start_date' => $allocStart,
                'end_date' => $allocEnd,
                'material_due_date' => $materialDue->lte($allocStart) ? $materialDue : $allocStart,
                'status' => 'confirmed',
                'expires_at' => null,
                'reason' => $data['reason'],
                'created_by' => $this->actor->id,
                'confirmed_by' => $this->actor->id,
            ]);
            DailyCapacity::syncSlotAllocations($slot, $check['allocations']);

            $this->audit('schedule', $slot->id, 'Jadwal ditetapkan Kepala Produksi', [
                'source' => $order?->number ?? $request?->number,
                'quantity' => $qty,
                'category' => $category,
                'overtime_qty' => $check['total_overtime_qty'],
                'reason' => $data['reason'],
            ]);

            return $slot->id;
        });
    }

    public function decide(ScheduleSlot $slot, bool $confirm, string $reason, string $token): int
    {
        return $this->run('production.manage', $token, 'schedule.decide.'.$slot->id, function () use ($slot, $confirm, $reason) {
            $resource = ScheduleResource::lockForUpdate()->findOrFail($slot->schedule_resource_id);
            $slot = $slot->fresh();
            $this->ensure(! $slot->work_order_id, 'Jadwal sudah menjadi SPK; pekerjaan aktif tidak boleh diputus diam-diam.');
            $this->ensure(mb_strlen(trim($reason)) >= 5, 'Catat alasan keputusan jadwal.');
            $this->ensure(! $slot->order || $slot->order_version === $slot->order->version, 'Versi pesanan sudah berubah. Tinjau jadwal terbaru.');
            if ($confirm) {
                $this->ensure($slot->status === 'tentative' && $slot->expires_at?->isFuture(), 'Slot tentatif sudah berakhir atau tidak aktif. Ajukan ulang.');
                $this->ensure($slot->start_date->gte(today()), 'Tanggal mulai sudah lewat. Ajukan jadwal terbaru.');
                $qty = DailyCapacity::quantityFor($slot->productionRequest ?? $slot->order);
                $cat = DailyCapacity::categoryFor($slot->productionRequest ?? $slot->order);
                $check = DailyCapacity::validateSpan($resource, $qty, $slot->start_date, $slot->end_date, $cat, false, $slot->id);
                $this->ensure($check['ok'], 'Kapasitas harian sudah terisi oleh jadwal lain.');
                DailyCapacity::syncSlotAllocations($slot, $check['allocations']);
            } else {
                $this->ensure($slot->status !== 'cancelled', 'Jadwal sudah dibatalkan.');
            }
            $slot->update(['status' => $confirm ? 'confirmed' : 'cancelled', 'confirmed_by' => $this->actor->id]);
            $this->audit('schedule', $slot->id, $confirm ? 'Jadwal dikonfirmasi Kepala Produksi' : 'Jadwal dibatalkan', ['reason' => $reason]);

            return $slot->id;
        });
    }

    public function reschedule(ScheduleSlot $slot, array $data, string $token): int
    {
        return $this->run('production.manage', $token, 'schedule.reschedule.'.$slot->id, function () use ($slot, $data) {
            $slot = ScheduleSlot::lockForUpdate()->findOrFail($slot->id)->load(['order', 'productionRequest', 'workOrder', 'allocations']);
            $resourceId = (int) ($data['schedule_resource_id'] ?? $slot->schedule_resource_id);
            $resource = ScheduleResource::where('active', true)->lockForUpdate()->findOrFail($resourceId);

            $this->ensure($slot->status !== 'cancelled', 'Jadwal yang sudah dibatalkan tidak dapat diubah.');
            $work = $slot->workOrder;
            $this->ensure(! $work || $work->status !== 'closed', 'SPK terkait sudah ditutup; jadwal tidak dapat diubah.');

            $reason = trim((string) ($data['reason'] ?? ''));
            $this->ensure(mb_strlen($reason) >= 5, 'Alasan perubahan jadwal wajib diisi minimal 5 karakter.');

            $start = Carbon::parse($data['start_date'])->startOfDay();
            $end = Carbon::parse($data['end_date'])->startOfDay();
            $materialDue = Carbon::parse($data['material_due_date'] ?? $data['start_date'])->startOfDay();
            $this->ensure($end->gte($start) && $materialDue->lte($start), 'Periksa tanggal mulai, selesai, dan kesiapan bahan.');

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

            $qty = DailyCapacity::quantityFor($work?->productionRequest ?? $slot->productionRequest ?? $slot->order);
            if ($work) {
                $qty = max(1, (int) $work->quantity);
            }
            $category = DailyCapacity::categoryFor($work ?? $slot->productionRequest ?? $slot->order);
            $allowOvertime = ! empty($data['allow_overtime']);

            $check = DailyCapacity::validateSpan($resource, $qty, $start, $end, $category, $allowOvertime, $slot->id);
            $this->ensure($check['ok'], 'Kapasitas harian tidak mencukupi pada rentang tanggal baru (kurang '.number_format($check['unallocated'], 0, ',', '.').' pcs). Perpanjang tanggal selesai atau setujui lembur jika masih dalam batas.');

            $before = [
                'schedule_resource_id' => $slot->schedule_resource_id,
                'start_date' => $slot->start_date->toDateString(),
                'end_date' => $slot->end_date->toDateString(),
                'material_due_date' => $slot->material_due_date->toDateString(),
                'allocations' => $slot->allocations->map(fn ($a) => ['date' => $a->work_date->toDateString(), 'qty' => $a->quantity, 'overtime' => $a->overtime_qty])->values()->all(),
            ];

            $allocStart = Carbon::parse($check['allocations'][0]['date'])->startOfDay();
            $effectiveEnd = $end->copy()->startOfDay();

            $slot->update([
                'schedule_resource_id' => $resource->id,
                'start_date' => $allocStart,
                'end_date' => $effectiveEnd,
                'material_due_date' => $materialDue->lte($allocStart) ? $materialDue : $allocStart,
                'reason' => $reason,
                'rescheduled_by' => $this->actor->id,
                'rescheduled_at' => now(),
                'reschedule_count' => (int) $slot->reschedule_count + 1,
                'expires_at' => $slot->status === 'tentative' ? now()->addHours(48) : $slot->expires_at,
            ]);
            DailyCapacity::syncSlotAllocations($slot, $check['allocations']);

            if ($work) {
                $work->update(['start_date' => $allocStart, 'due_date' => $effectiveEnd]);
                $this->audit('work', $work->id, 'Jadwal SPK diubah (reschedule)', [
                    'slot_id' => $slot->id,
                    'before' => $before,
                    'after' => [
                        'schedule_resource_id' => $resource->id,
                        'start_date' => $allocStart->toDateString(),
                        'end_date' => $effectiveEnd->toDateString(),
                        'material_due_date' => $slot->material_due_date->toDateString(),
                        'overtime_qty' => $check['total_overtime_qty'],
                    ],
                    'reason' => $reason,
                ]);
            }

            if ($slot->production_request_id) {
                \App\Models\WorkOrder::where('production_request_id', $slot->production_request_id)
                    ->where('status', '!=', 'closed')
                    ->whereKeyNot($work?->id ?? 0)
                    ->update(['start_date' => $allocStart, 'due_date' => $effectiveEnd]);
            }

            $this->audit('schedule', $slot->id, 'Jadwal diubah Kepala Produksi', [
                'work_order' => $work?->number,
                'before' => $before,
                'after' => [
                    'schedule_resource_id' => $resource->id,
                    'start_date' => $allocStart->toDateString(),
                    'end_date' => $effectiveEnd->toDateString(),
                    'material_due_date' => $slot->material_due_date->toDateString(),
                    'overtime_qty' => $check['total_overtime_qty'],
                ],
                'reason' => $reason,
            ]);

            $order = $slot->order ?? $work?->productionRequest?->orderLine?->order;
            if ($order?->type === 'custom' && $before['end_date'] !== $effectiveEnd->toDateString()) {
                NotificationHub::notifyRoles(
                    ['sales'],
                    'schedule_changed',
                    'Jadwal selesai pesanan diganti',
                    $order->number.' selesai '.$effectiveEnd->copy()->locale('id')->translatedFormat('j M Y').', sebelumnya '.Carbon::parse($before['end_date'])->locale('id')->translatedFormat('j M Y').'. Informasikan kepada pelanggan.',
                    route('orders.show', $order),
                    'order',
                    $order->id,
                    $this->actor
                );
            }

            if ($before['material_due_date'] !== $slot->material_due_date->toDateString()) {
                $label = $work?->number ?? $slot->order?->number ?? $slot->productionRequest?->number ?? 'Jadwal #'.$slot->id;
                NotificationHub::notifyRoles(
                    ['warehouse', 'clerk'],
                    'material_due_changed',
                    'Tenggat kesiapan bahan berubah',
                    $label.': tenggat kesiapan bahan diubah dari '.Carbon::parse($before['material_due_date'])->format('d/m/Y').' menjadi '.$slot->material_due_date->format('d/m/Y').'.',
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

<?php

namespace App\Services;

use App\Models\ProductionRequest;
use App\Models\ProductionSchedule;
use App\Models\WorkOrder;
use Illuminate\Support\Carbon;

class Scheduling extends Operation
{
    public static function queueSummary(): array
    {
        $activeSchedules = ProductionSchedule::whereIn('status', ['planned', 'in_progress', 'rescheduled'])
            ->orderBy('planned_end')
            ->get();

        $activeCount = $activeSchedules->count();
        $unscheduledNeeds = ProductionRequest::with(['workOrders', 'orderLine.order'])
            ->get()
            ->filter(fn ($req) => $req->remaining > 0 && (! $req->orderLine || $req->orderLine->order->status === 'confirmed'))
            ->count();

        $totalQueue = $activeCount + $unscheduledNeeds;
        $leadDays = $totalQueue === 0 ? 3 : min(21, 3 + $totalQueue * 2);
        $earliestStart = $activeCount >= 3 && $activeSchedules->isNotEmpty()
            ? Carbon::parse($activeSchedules->first()->planned_end)->addDay()
            : today()->addDay();

        return [
            'active_count' => $activeCount,
            'unscheduled_needs' => $unscheduledNeeds,
            'total_queue' => $totalQueue,
            'earliest_start' => $earliestStart,
            'estimated_ready' => $earliestStart->copy()->addDays($leadDays),
            'lead_days' => $leadDays,
        ];
    }

    public static function syncForWorkOrder(WorkOrder $work, ?int $actorId = null): ProductionSchedule
    {
        $request = $work->productionRequest;
        $status = match (true) {
            $work->status === 'closed' => 'completed',
            $work->status === 'running' => 'in_progress',
            default => 'planned',
        };

        $materialDue = $work->material_due_date
            ?? ($work->start_date->gt(today()->addDay()) ? $work->start_date->copy()->subDays(2) : today());

        $schedule = ProductionSchedule::where('work_order_id', $work->id)
            ->orWhere(fn ($q) => $q->whereNull('work_order_id')->where('production_request_id', $work->production_request_id))
            ->first();

        $payload = [
            'work_order_id' => $work->id,
            'production_request_id' => $work->production_request_id,
            'title' => $request->item->name.' ('.$work->quantity.' pcs)',
            'schedule_type' => $request->type,
            'status' => $status,
            'planned_start' => $work->start_date,
            'planned_end' => $work->due_date,
            'material_due_date' => $materialDue,
            'updated_by' => $actorId ?? $work->created_by,
        ];

        if ($schedule) {
            $schedule->update($payload);

            return $schedule->fresh();
        }

        return ProductionSchedule::create($payload);
    }

    public function scheduleRequest(ProductionRequest $request, array $data, string $token): int
    {
        return $this->run('production.schedule.manage', $token, 'schedule.request.'.$request->id, function () use ($request, $data) {
            $request = ProductionRequest::lockForUpdate()->findOrFail($request->id);
            $start = Carbon::parse($data['planned_start']);
            $end = Carbon::parse($data['planned_end']);
            $materialDue = Carbon::parse($data['material_due_date']);
            $this->ensure($end->gte($start), 'Tanggal selesai rencana harus sama atau setelah mulai.');
            $this->ensure($materialDue->lte($start), 'Batas siap bahan harus sebelum atau pada tanggal mulai produksi.');

            $request->update([
                'scheduled_start' => $start,
                'scheduled_end' => $end,
                'material_due_date' => $materialDue,
            ]);

            $schedule = ProductionSchedule::updateOrCreate(
                ['production_request_id' => $request->id, 'work_order_id' => null],
                [
                    'title' => $request->item->name.' ('.$request->quantity.' pcs)',
                    'schedule_type' => $request->type,
                    'status' => 'planned',
                    'planned_start' => $start,
                    'planned_end' => $end,
                    'material_due_date' => $materialDue,
                    'updated_by' => $this->actor->id,
                ]
            );

            $this->audit('request', $request->id, 'Jadwal rencana produksi ditetapkan', [
                'schedule_id' => $schedule->id,
                'planned_start' => $start->toDateString(),
                'planned_end' => $end->toDateString(),
                'material_due_date' => $materialDue->toDateString(),
            ]);

            return $schedule->id;
        });
    }

    public function reschedule(ProductionSchedule $schedule, array $data, string $reason, string $token): int
    {
        return $this->run('production.schedule.manage', $token, 'schedule.reschedule.'.$schedule->id, function () use ($schedule, $data, $reason) {
            $schedule = ProductionSchedule::lockForUpdate()->findOrFail($schedule->id);
            $this->ensure($schedule->status !== 'completed', 'Jadwal yang sudah selesai tidak dapat dijadwalkan ulang.');
            $start = Carbon::parse($data['planned_start']);
            $end = Carbon::parse($data['planned_end']);
            $materialDue = Carbon::parse($data['material_due_date']);
            $this->ensure($end->gte($start), 'Tanggal selesai harus sama atau setelah tanggal mulai.');
            $this->ensure($materialDue->lte($start), 'Tanggal siap bahan harus sebelum atau sama dengan mulai produksi.');
            $this->ensure(mb_strlen(trim($reason)) >= 5, 'Isi alasan penjadwalan ulang.');

            $schedule->update([
                'planned_start' => $start,
                'planned_end' => $end,
                'material_due_date' => $materialDue,
                'status' => $schedule->workOrder?->status === 'running' ? 'in_progress' : 'rescheduled',
                'reschedule_reason' => $reason,
                'updated_by' => $this->actor->id,
            ]);

            if ($work = $schedule->workOrder()->lockForUpdate()->first()) {
                $work->update([
                    'start_date' => $start,
                    'due_date' => $end,
                    'material_due_date' => $materialDue,
                ]);
                $this->audit('work', $work->id, 'Jadwal SPK diubah', [
                    'planned_start' => $start->toDateString(),
                    'planned_end' => $end->toDateString(),
                    'material_due_date' => $materialDue->toDateString(),
                    'reason' => $reason,
                ]);
            } elseif ($req = $schedule->productionRequest()->lockForUpdate()->first()) {
                $req->update([
                    'scheduled_start' => $start,
                    'scheduled_end' => $end,
                    'due_date' => $end,
                    'material_due_date' => $materialDue,
                ]);
                $this->audit('request', $req->id, 'Jadwal rencana produksi diubah', [
                    'planned_start' => $start->toDateString(),
                    'planned_end' => $end->toDateString(),
                    'reason' => $reason,
                ]);
            }

            return $schedule->id;
        });
    }
}

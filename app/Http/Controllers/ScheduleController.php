<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OutputHandover;
use App\Models\ProductionRequest;
use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use App\Models\WorkOrder;
use App\Services\Production;
use App\Services\Scheduling;
use App\Support\Format;
use App\Support\ProductionStatus;
use App\Support\SignatureStorage;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class ScheduleController extends Controller
{
    public function resource(Request $request)
    {
        $data = $request->validate(['operation_token' => 'required|uuid', 'name' => 'required|string|max:100|unique:schedule_resources,name', 'notes' => 'required|string|min:10|max:2000']);
        (new Scheduling($request->user()))->resource($data['name'], $data['notes'], $data['operation_token']);

        return back()->with('success', 'Lini produksi ditambahkan.');
    }

    public function index(Request $request)
    {
        Gate::authorize('schedule.view');
        $filters = $request->validate([
            'filter' => 'nullable|in:active,completed,cancelled,tentative,all',
            'status' => 'nullable|in:tentative,confirmed,cancelled',
            'state' => 'nullable|in:waiting,running,overdue',
            'date' => 'nullable|date',
            'week' => 'nullable|date',
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
        ]);

        // Keep legacy ?status= working while defaulting to active schedules only.
        $activeFilter = $filters['filter'] ?? match ($filters['status'] ?? null) {
            'cancelled' => 'cancelled',
            'tentative' => 'tentative',
            default => 'active',
        };
        $stateFilter = $filters['state'] ?? null;
        $selectedDate = isset($filters['date']) ? Carbon::parse($filters['date'])->startOfDay() : null;
        $today = today();
        $isOperator = $request->user()->role === 'operator';
        $userId = $request->user()->id;

        $resources = ScheduleResource::where('active', true)->orderBy('id')->get();
        $showLineColumn = $resources->count() > 1;

        $rawSlots = ScheduleSlot::with([
            'resource',
            'order.lines.item',
            'order.lines.productionRequest',
            'productionRequest.item',
            'productionRequest.orderLine.order',
            'workOrder.operator',
            'workOrder.stages.submissions',
            'workOrder.materials',
            'workOrder.productionRequest.item',
            'workOrder.productionRequest.orderLine.order',
            'rescheduler',
        ])
            ->when($isOperator, fn ($q) => $q->whereHas('workOrder', fn ($w) => $w->where('operator_id', $userId)))
            ->orderBy('start_date')
            ->orderBy('end_date')
            ->get();

        $tentativeCount = $rawSlots->where('status', 'tentative')->count();

        // Include legacy active SPKs that have no ScheduleSlot row so no active job is hidden.
        $unslottedWorks = WorkOrder::with([
            'operator',
            'stages.submissions',
            'materials',
            'productionRequest.item',
            'productionRequest.orderLine.item',
            'productionRequest.orderLine.order',
        ])
            ->whereDoesntHave('scheduleSlot')
            ->where('status', '!=', 'closed')
            ->when($isOperator, fn ($q) => $q->where('operator_id', $userId))
            ->orderBy('start_date')
            ->orderBy('due_date')
            ->get();

        $buildEntry = function (?ScheduleSlot $slot, ?WorkOrder $work) use ($today, $request) {
            $order = $slot?->order ?? $work?->productionRequest?->orderLine?->order ?? $slot?->productionRequest?->orderLine?->order;
            $need = $slot?->productionRequest ?? $work?->productionRequest;
            $firstLine = $order?->lines?->first();

            $isCustom = ($order !== null) || ($need?->type === 'custom');
            $kindLabel = $isCustom ? 'Custom' : 'Restock';
            $productName = $firstLine?->title
                ?? $firstLine?->item?->name
                ?? $need?->item?->name
                ?? $order?->title
                ?? 'Produk produksi';

            $startDate = $slot?->start_date ?? $work?->start_date ?? $today;
            $endDate = $slot?->end_date ?? $work?->due_date ?? $startDate;
            $materialDue = $slot?->material_due_date ?? $startDate;

            $isClosed = $work && $work->status === 'closed';
            $isCancelled = $slot && $slot->status === 'cancelled';
            $isTentative = $slot && $slot->status === 'tentative';
            $isActive = ! $isCancelled && ! $isTentative && ! $isClosed;

            if ($isCancelled) {
                $status = ['code' => 'cancelled', 'label' => 'Dibatalkan', 'tone' => 'gray'];
            } elseif ($isTentative) {
                $status = ['code' => 'tentative', 'label' => 'Tentatif (lama)', 'tone' => 'yellow'];
            } elseif ($work) {
                $status = ProductionStatus::forWorkOrder($work);
                if ($status['code'] === 'ready') {
                    $status['label'] = 'Siap dikerjakan';
                } elseif ($status['code'] === 'qc') {
                    $status['label'] = 'Menunggu QC';
                } elseif ($status['code'] === 'completed') {
                    $status['label'] = 'Selesai';
                }
            } else {
                $status = ['code' => 'waiting_spk', 'label' => 'Menunggu SPK', 'tone' => 'blue'];
            }

            $isOverdue = $isActive && $endDate->lt($today);
            $waitingMaterials = in_array($status['code'], ['waiting_spk', 'materials'], true);
            $isMaterialLate = $isActive && $waitingMaterials && $materialDue->lt($today);

            $materialNote = null;
            if ($isMaterialLate) {
                $materialNote = 'Bahan terlambat';
            } elseif ($isActive && $waitingMaterials && $materialDue->isSameDay($today) && ! $materialDue->isSameDay($startDate)) {
                $materialNote = 'Bahan hari ini';
            } elseif ($isActive && ! $materialDue->isSameDay($startDate)) {
                $materialNote = 'Bahan siap '.Format::dateShort($materialDue);
            }

            $stateGroup = match (true) {
                ! $isActive => 'other',
                in_array($status['code'], ['waiting_spk', 'materials', 'ready'], true) => 'waiting',
                in_array($status['code'], ['running', 'qc', 'rework', 'handover'], true) => 'running',
                default => 'other',
            };

            $openUrl = null;
            $openLabel = 'Buka SPK';
            if ($work && $request->user()->can('work.read', $work)) {
                $openUrl = route('production.show', $work);
                $openLabel = 'Buka SPK';
            } elseif ($need && $request->user()->can('production.manage')) {
                $openUrl = route('production.need', $need);
                $openLabel = 'Detail';
            } elseif ($order && $request->user()->can('order.read', $order)) {
                $slotNeed = $order->lines->map->productionRequest->filter()->first();
                if ($request->user()->can('production.manage') && ! $request->user()->can('sales.private') && $slotNeed) {
                    $openUrl = route('production.need', $slotNeed);
                    $openLabel = 'Detail';
                } else {
                    $openUrl = route('orders.show', $order);
                    $openLabel = 'Detail';
                }
            }

            return (object) [
                'slot' => $slot,
                'work' => $work,
                'order' => $order,
                'need' => $need,
                'product_name' => $productName,
                'kind_label' => $kindLabel,
                'ref_code' => $work?->number ?? 'Belum terbit SPK',
                'line_name' => $slot?->resource?->name ?? '—',
                'start_date' => $startDate,
                'end_date' => $endDate,
                'material_due_date' => $materialDue,
                'date_short' => Format::dateRange($startDate, $endDate),
                'date_full' => Format::dateRange($startDate, $endDate, true),
                'material_note' => $materialNote,
                'operator_name' => $work?->operator?->name ?? 'Belum ditetapkan',
                'status_code' => $status['code'],
                'status_label' => $status['label'],
                'status_tone' => $status['tone'],
                'is_active' => $isActive,
                'is_closed' => $isClosed,
                'is_cancelled' => $isCancelled,
                'is_tentative' => $isTentative,
                'is_overdue' => $isOverdue,
                'is_material_late' => $isMaterialLate,
                'state_group' => $stateGroup,
                'reschedule_count' => (int) ($slot?->reschedule_count ?? 0),
                'open_url' => $openUrl,
                'open_label' => $openLabel,
                'can_edit' => $request->user()->can('production.manage') && $slot !== null && ! $isCancelled && ! $isClosed,
            ];
        };

        $entries = $rawSlots->map(fn ($slot) => $buildEntry($slot, $slot->workOrder))
            ->concat($unslottedWorks->map(fn ($work) => $buildEntry(null, $work)));

        // 3 summary KPIs strictly from active schedules
        $activeEntries = $entries->where('is_active', true);
        $kpis = [
            'waiting' => $activeEntries->where('state_group', 'waiting')->count(),
            'running' => $activeEntries->where('state_group', 'running')->count(),
            'overdue' => $activeEntries->where('is_overdue', true)->count(),
        ];

        // 7-day compact weekly calendar strip
        $weekAnchor = isset($filters['week'])
            ? Carbon::parse($filters['week'])->startOfDay()
            : ($selectedDate?->copy() ?? $today->copy());
        $weekStart = $weekAnchor->copy()->startOfWeek(Carbon::MONDAY);
        $weekEnd = $weekStart->copy()->addDays(6);
        $weekPeriodLabel = Format::dateRange($weekStart, $weekEnd, true);

        $weekDays = collect(range(0, 6))->map(function (int $offset) use ($weekStart, $activeEntries, $today, $selectedDate) {
            $day = $weekStart->copy()->addDays($offset);
            $dayEntries = $activeEntries->filter(fn ($e) => $e->start_date->lte($day) && $e->end_date->gte($day));
            $count = $dayEntries->count();
            $hasAlert = $dayEntries->contains(fn ($e) => $e->is_overdue || $e->is_material_late);

            return (object) [
                'date' => $day,
                'date_string' => $day->toDateString(),
                'day_short' => $day->copy()->locale('id')->translatedFormat('D'),
                'day_num' => $day->day,
                'month_short' => $day->copy()->locale('id')->translatedFormat('M'),
                'count' => $count,
                'has_alert' => $hasAlert,
                'is_today' => $day->isSameDay($today),
                'is_selected' => $selectedDate !== null && $day->isSameDay($selectedDate),
                'tone' => $hasAlert ? 'alert' : ($count > 0 ? 'busy' : 'idle'),
            ];
        });

        // Apply view filters
        $filtered = $entries->filter(function ($e) use ($activeFilter, $stateFilter, $selectedDate, $filters) {
            $matchesFilter = match ($activeFilter) {
                'completed' => $e->is_closed && ! $e->is_cancelled,
                'cancelled' => $e->is_cancelled,
                'tentative' => $e->is_tentative,
                'all' => true,
                default => $e->is_active,
            };
            if (! $matchesFilter) {
                return false;
            }
            if ($stateFilter === 'waiting' && $e->state_group !== 'waiting') {
                return false;
            }
            if ($stateFilter === 'running' && $e->state_group !== 'running') {
                return false;
            }
            if ($stateFilter === 'overdue' && ! $e->is_overdue) {
                return false;
            }
            if ($selectedDate && ! ($e->start_date->lte($selectedDate) && $e->end_date->gte($selectedDate))) {
                return false;
            }
            if (! empty($filters['from']) && $e->end_date->lt(Carbon::parse($filters['from'])->startOfDay())) {
                return false;
            }
            if (! empty($filters['to']) && $e->start_date->gt(Carbon::parse($filters['to'])->startOfDay())) {
                return false;
            }

            return true;
        })->sortBy(fn ($e) => $e->start_date->format('Y-m-d').'|'.$e->end_date->format('Y-m-d').'|'.$e->product_name)->values();

        $perPage = 15;
        $page = max(1, (int) $request->query('page', 1));
        $slots = new LengthAwarePaginator(
            $filtered->slice(($page - 1) * $perPage, $perPage)->values(),
            $filtered->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $orders = $request->user()->can('production.manage')
            ? Order::where('type', 'custom')->whereIn('status', ['draft', 'confirmed'])
                ->whereNotIn('id', ScheduleSlot::whereNotNull('order_id')->whereNotNull('work_order_id')->select('order_id'))
                ->latest('id')->get()
            : collect();
        $restocks = $request->user()->can('production.manage') ? ProductionRequest::where('type', 'restock')->with('item')->get()->filter(fn ($r) => $r->remaining > 0) : collect();

        return view('production.schedule', compact(
            'slots', 'orders', 'restocks', 'resources', 'showLineColumn',
            'kpis', 'weekDays', 'weekStart', 'weekPeriodLabel', 'selectedDate',
            'activeFilter', 'stateFilter', 'tentativeCount'
        ));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'operation_token' => 'required|uuid',
            'schedule_resource_id' => 'nullable|integer|exists:schedule_resources,id',
            'order_id' => 'nullable|integer|exists:orders,id',
            'production_request_id' => 'nullable|integer|exists:production_requests,id',
            'start_date' => 'required|date|after_or_equal:today',
            'end_date' => 'required|date|after_or_equal:start_date',
            'material_due_date' => 'nullable|date|before_or_equal:start_date',
            'reason' => 'required|string|min:5|max:2000',
        ]);
        $data['schedule_resource_id'] = $data['schedule_resource_id'] ?? ScheduleResource::where('active', true)->orderBy('id')->value('id');
        $data['material_due_date'] = $data['material_due_date'] ?? $data['start_date'];
        (new Scheduling($request->user()))->propose($data, $data['operation_token']);

        return redirect()->route('schedule.index')->with('success', 'Jadwal produksi ditetapkan.');
    }

    public function decide(Request $request, ScheduleSlot $slot)
    {
        $data = $request->validate(['operation_token' => 'required|uuid', 'decision' => 'required|in:confirm,cancel', 'reason' => 'required|string|min:5|max:2000']);
        (new Scheduling($request->user()))->decide($slot, $data['decision'] === 'confirm', $data['reason'], $data['operation_token']);

        return back()->with('success', 'Keputusan jadwal tercatat.');
    }

    public function reschedule(Request $request, ScheduleSlot $slot)
    {
        $data = $request->validate([
            'operation_token' => 'required|uuid',
            'schedule_resource_id' => 'nullable|integer|exists:schedule_resources,id',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'material_due_date' => 'nullable|date|before_or_equal:start_date',
            'reason' => 'required|string|min:5|max:2000',
        ]);
        $data['schedule_resource_id'] = $data['schedule_resource_id'] ?? $slot->schedule_resource_id;
        $data['material_due_date'] = $data['material_due_date'] ?? $data['start_date'];
        (new Scheduling($request->user()))->reschedule($slot, $data, $data['operation_token']);

        return back()->with('success', 'Jadwal SPK berhasil diperbarui.');
    }

    public function output(Request $request, WorkOrder $work)
    {
        $data = $request->validate([
            'operation_token' => 'required|uuid',
            'quantity' => 'required|integer|min:1|max:1000000',
            'notes' => 'required|string|min:5|max:2000',
            'signature_data' => 'nullable|string|max:3000000',
        ]);
        $signaturePath = SignatureStorage::storeBase64Png($data['signature_data'] ?? null, 'signatures/sth-out');
        try {
            $id = (new Production($request->user()))->handoverOutput($work, $data['quantity'], $data['notes'], $data['operation_token'], $signaturePath);
        } finally {
            if ($signaturePath && ! OutputHandover::where('ttd_pengirim_path', $signaturePath)->exists()) {
                Storage::disk('local')->delete($signaturePath);
            }
        }

        return redirect()->route('documents.show', ['output', $id])->with('success', 'Serah hasil diajukan, menunggu pemeriksaan dan penerimaan Gudang.');
    }
}

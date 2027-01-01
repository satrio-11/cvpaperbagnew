<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OutputHandover;
use App\Models\ProductionRequest;
use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use App\Models\WorkOrder;
use App\Services\DailyCapacity;
use App\Services\Production;
use App\Services\Scheduling;
use App\Support\Format;
use App\Support\MaterialPurchasePlan;
use App\Support\MaterialSupplyAlert;
use App\Support\ProductionStatus;
use App\Support\RequiredProof;
use App\Support\SampleHandoverProof;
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
        $data = $request->validate(['operation_token' => 'required|uuid', 'name' => 'required|string|max:100|unique:lini_produksi,name', 'notes' => 'required|string|min:10|max:2000']);
        (new Scheduling($request->user()))->resource($data['name'], $data['notes'], $data['operation_token']);

        return back()->with('success', 'Lini produksi ditambahkan.');
    }

    public function capacity(Request $request, ScheduleResource $resource)
    {
        $data = $request->validate([
            'operation_token' => 'required|uuid',
            'daily_capacity' => 'required|integer|min:1|max:1000000',
            'overtime_limit' => 'required|integer|min:0|max:1000000',
            'work_days' => 'required|array|min:1',
            'work_days.*' => 'integer|min:1|max:7',
            'category_capacities' => 'nullable|array',
            'category_capacities.paperbag' => 'nullable|integer|min:1|max:1000000',
            'category_capacities.box' => 'nullable|integer|min:1|max:1000000',
            'category_capacities.spunbond' => 'nullable|integer|min:1|max:1000000',
        ]);
        (new Scheduling($request->user()))->updateCapacity($resource, $data, $data['operation_token']);

        return back()->with('success', 'Pengaturan kapasitas harian disimpan.');
    }

    public function index(Request $request)
    {
        Gate::authorize('schedule.view');
        $filters = $request->validate([
            'filter' => 'nullable|in:active,completed,cancelled,tentative,all',
            'status' => 'nullable|in:tentative,confirmed,cancelled',
            'state' => 'nullable|in:waiting,running,overdue',
            'view' => 'nullable|in:month,week',
            'month' => 'nullable|date_format:Y-m',
            'date' => 'nullable|date',
            'week' => 'nullable|date',
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
        ]);

        $calendarView = $filters['view'] ?? (isset($filters['month']) ? 'month' : 'week');

        $activeFilter = $filters['filter'] ?? match ($filters['status'] ?? null) {
            'cancelled' => 'cancelled',
            'tentative' => 'tentative',
            default => 'active',
        };
        $stateFilter = $filters['state'] ?? null;
        $selectedDate = isset($filters['date']) ? Carbon::parse($filters['date'])->startOfDay() : null;
        $today = today();
        $isOperator = $request->user()->role === 'operator';
        $isSales = $request->user()->role === 'sales';
        $canManage = $request->user()->can('production.manage');
        $showOperatorColumn = ! $isSales;
        $userId = $request->user()->id;

        $resources = ScheduleResource::where('active', true)->orderBy('id')->get();
        $primaryResource = $resources->first();
        $capacitySettings = $primaryResource ? DailyCapacity::settings($primaryResource) : [
            'daily_capacity' => 2000, 'overtime_limit' => 200, 'max_capacity' => 2200,
            'work_days' => [1, 2, 3, 4, 5, 6], 'category_capacities' => ['paperbag' => 2000, 'box' => 600, 'spunbond' => 800],
        ];
        $showLineColumn = $resources->count() > 1;

        $rawSlots = ScheduleSlot::with([
            'resource',
            'allocations',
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

        $materialPlans = $canManage
            ? MaterialPurchasePlan::forItems(
                $rawSlots->pluck('workOrder')
                    ->concat($unslottedWorks)
                    ->filter()
                    ->flatMap(fn ($w) => $w->materials->pluck('item'))
                    ->filter()
                    ->unique('id')
            )
            : collect();

        $buildEntry = function (?ScheduleSlot $slot, ?WorkOrder $work) use ($today, $request, $selectedDate, $isSales, $canManage, $materialPlans) {
            $order = $slot?->order ?? $work?->productionRequest?->orderLine?->order ?? $slot?->productionRequest?->orderLine?->order;
            $need = $slot?->productionRequest ?? $work?->productionRequest;
            $firstLine = $order?->lines?->first();

            $isCustom = ($order !== null) || ($need?->type === 'custom');
            $kindLabel = $isCustom ? 'Custom' : 'Restock';
            $productName = $isSales
                ? ($isCustom
                    ? ($firstLine?->title ?? $firstLine?->item?->name ?? $need?->item?->name ?? 'Pesanan Custom')
                    : ($need?->item?->name ?? 'Restock stok gudang'))
                : ($firstLine?->title
                    ?? $firstLine?->item?->name
                    ?? $need?->item?->name
                    ?? $order?->title
                    ?? 'Produk produksi');

            $startDate = $slot?->start_date ?? $work?->start_date ?? $today;
            $endDate = $slot?->end_date ?? $work?->due_date ?? $startDate;
            $materialDue = $slot?->material_due_date ?? $startDate;
            $totalQty = (int) ($work?->quantity ?? $need?->quantity ?? $order?->lines?->sum('quantity') ?? 0);

            $allocs = $slot?->allocations ?? collect();
            $dayAlloc = $selectedDate && $allocs->isNotEmpty()
                ? $allocs->first(fn ($a) => $a->work_date->isSameDay($selectedDate))
                : null;
            $hasOvertime = $allocs->sum('overtime_qty') > 0;
            $overtimeQty = (int) $allocs->sum('overtime_qty');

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
            $isMaterialLate = ! $isSales && $isActive && $waitingMaterials && $materialDue->lt($today);

            $materialNote = null;
            if (! $isSales) {
                $supplyAlerts = ($isActive && $waitingMaterials && $work && $canManage)
                    ? MaterialSupplyAlert::forWorkOrder($work, $materialPlans)
                    : [];
                if ($supplyAlerts !== []) {
                    $materialNote = $supplyAlerts[0]['short_label'];
                    $isMaterialLate = true;
                } elseif ($isMaterialLate) {
                    $materialNote = 'Bahan terlambat';
                } elseif ($isActive && $waitingMaterials && $materialDue->isSameDay($today) && ! $materialDue->isSameDay($startDate)) {
                    $materialNote = 'Bahan hari ini';
                } elseif ($isActive && ! $materialDue->isSameDay($startDate)) {
                    $materialNote = 'Bahan siap '.Format::dateShort($materialDue);
                }
            }

            $shortfall = (! $isSales && $isActive && $work && $slot && $canManage)
                ? DailyCapacity::shortfallForWork($work)
                : null;

            $stateGroup = match (true) {
                ! $isActive => 'other',
                in_array($status['code'], ['waiting_spk', 'materials', 'ready'], true) => 'waiting',
                in_array($status['code'], ['running', 'qc', 'rework', 'handover'], true) => 'running',
                default => 'other',
            };

            $openUrl = null;
            $openLabel = 'Buka SPK';
            if ($isSales) {
                if ($order && $request->user()->can('order.read', $order)) {
                    $openUrl = route('orders.show', $order);
                    $openLabel = 'Pesanan';
                }
            } elseif ($work && $request->user()->can('work.read', $work)) {
                $openUrl = route('production.show', $work);
                $openLabel = 'Buka SPK';
            } elseif ($need && $canManage) {
                $openUrl = route('production.need', $need);
                $openLabel = 'Detail';
            } elseif ($order && $request->user()->can('order.read', $order)) {
                $slotNeed = $order->lines->map->productionRequest->filter()->first();
                if ($canManage && ! $request->user()->can('sales.private') && $slotNeed) {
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
                'ref_code' => $isSales ? ($order?->number ?? ($work ? 'SPK aktif' : 'Terjadwal')) : ($work?->number ?? 'Belum terbit SPK'),
                'line_name' => $slot?->resource?->name ?? '—',
                'start_date' => $startDate,
                'end_date' => $endDate,
                'material_due_date' => $materialDue,
                'date_short' => Format::dateRange($startDate, $endDate),
                'date_full' => Format::dateRange($startDate, $endDate, true),
                'material_note' => $materialNote,
                'total_qty' => $totalQty,
                'day_qty' => $dayAlloc ? (int) $dayAlloc->quantity : null,
                'day_overtime_qty' => $dayAlloc ? (int) $dayAlloc->overtime_qty : 0,
                'allocations' => $allocs,
                'has_overtime' => $hasOvertime,
                'overtime_qty' => $overtimeQty,
                'shortfall' => $shortfall,
                'operator_name' => $isSales ? null : ($work?->operator?->name ?? 'Belum ditetapkan'),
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
                'reschedule_count' => $isSales ? 0 : (int) ($slot?->reschedule_count ?? 0),
                'open_url' => $openUrl,
                'open_label' => $openLabel,
                'can_edit' => $canManage && $slot !== null && ! $isCancelled && ! $isClosed,
            ];
        };

        $entries = $rawSlots->map(fn ($slot) => $buildEntry($slot, $slot->workOrder))
            ->concat($unslottedWorks->map(fn ($work) => $buildEntry(null, $work)));

        $activeEntries = $entries->where('is_active', true);
        $kpis = [
            'waiting' => $activeEntries->where('state_group', 'waiting')->count(),
            'running' => $activeEntries->where('state_group', 'running')->count(),
            'overdue' => $activeEntries->where('is_overdue', true)->count(),
        ];

        // Calendar builder (supports full-month grid & 7-day weekly strip)
        $buildDayTile = function (Carbon $day, bool $inMonth = true) use ($primaryResource, $today, $selectedDate, $activeEntries) {
            if ($primaryResource) {
                $usage = DailyCapacity::dayUsage($primaryResource, $day);
                $count = $usage['job_count'];
                $usedQty = (int) round($usage['used_load']);
                $normalCap = $usage['daily_capacity'];
                $tone = $usage['tone'];
                $isWorking = $usage['is_working'];
                $otQty = $usage['overtime_qty'];
            } else {
                $dayEntries = $activeEntries->filter(fn ($e) => $e->start_date->lte($day) && $e->end_date->gte($day));
                $count = $dayEntries->count();
                $usedQty = 0;
                $normalCap = 1000;
                $tone = $count > 0 ? 'busy' : 'available';
                $isWorking = true;
                $otQty = 0;
            }

            return (object) [
                'date' => $day,
                'date_string' => $day->toDateString(),
                'day_short' => $day->copy()->locale('id')->translatedFormat('D'),
                'day_num' => $day->day,
                'month_short' => $day->copy()->locale('id')->translatedFormat('M'),
                'in_month' => $inMonth,
                'used_qty' => $usedQty,
                'daily_capacity' => $normalCap,
                'pct' => $primaryResource ? min(100, (int) ($usage['pct'] ?? 0)) : 0,
                'overtime_qty' => $otQty,
                'count' => $count,
                'is_working' => $isWorking,
                'is_today' => $day->isSameDay($today),
                'is_selected' => $selectedDate !== null && $day->isSameDay($selectedDate),
                'tone' => $tone,
            ];
        };

        $monthAnchor = isset($filters['month'])
            ? Carbon::createFromFormat('Y-m', $filters['month'])->startOfMonth()
            : ($selectedDate?->copy()->startOfMonth() ?? $today->copy()->startOfMonth());
        $weekAnchor = isset($filters['week'])
            ? Carbon::parse($filters['week'])->startOfDay()
            : ($selectedDate?->copy() ?? $today->copy());
        $weekStart = $weekAnchor->copy()->startOfWeek(Carbon::MONDAY);
        $weekEnd = $weekStart->copy()->addDays(6);

        if ($calendarView === 'month') {
            if ($primaryResource) {
                $grid = DailyCapacity::monthGrid($primaryResource, $monthAnchor, $selectedDate);
                $calendarDays = collect($grid['days'])->map(fn ($d) => (object) ($d + ['tone' => $d['raw_tone']]));
                $periodLabel = $grid['month_label'];
            } else {
                $gridStart = $monthAnchor->copy()->startOfMonth()->startOfWeek(Carbon::MONDAY);
                $gridEnd = $monthAnchor->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);
                $calendarDays = collect();
                $cursor = $gridStart->copy();
                while ($cursor->lte($gridEnd)) {
                    $calendarDays->push($buildDayTile($cursor->copy(), $cursor->month === $monthAnchor->month));
                    $cursor->addDay();
                }
                $periodLabel = ucfirst($monthAnchor->copy()->locale('id')->translatedFormat('F Y'));
            }
        } else {
            $calendarDays = collect(range(0, 6))->map(fn (int $offset) => $buildDayTile($weekStart->copy()->addDays($offset), true));
            $periodLabel = Format::dateRange($weekStart, $weekEnd, true);
        }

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
            if ($selectedDate) {
                if ($e->allocations->isNotEmpty()) {
                    if (! $e->allocations->contains(fn ($a) => $a->work_date->isSameDay($selectedDate))) {
                        return false;
                    }
                } elseif (! ($e->start_date->lte($selectedDate) && $e->end_date->gte($selectedDate))) {
                    return false;
                }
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

        $activeTotalQty = (int) $activeEntries->sum('total_qty');
        $activeCount = $activeEntries->count();

        return view('production.schedule', compact(
            'slots', 'orders', 'restocks', 'resources', 'primaryResource', 'capacitySettings',
            'showLineColumn', 'showOperatorColumn', 'kpis', 'activeTotalQty', 'activeCount',
            'calendarView', 'calendarDays', 'monthAnchor', 'weekStart',
            'periodLabel', 'selectedDate', 'activeFilter', 'stateFilter', 'tentativeCount'
        ));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'operation_token' => 'required|uuid',
            'schedule_resource_id' => 'nullable|integer|exists:lini_produksi,id',
            'order_id' => 'nullable|integer|exists:pesanan,id',
            'production_request_id' => 'nullable|integer|exists:kebutuhan_produksi,id',
            'start_date' => 'required|date|after_or_equal:today',
            'end_date' => 'required|date|after_or_equal:start_date',
            'material_due_date' => 'nullable|date|before_or_equal:start_date',
            'allow_overtime' => 'nullable|boolean',
            'reason' => 'required|string|min:5|max:2000',
        ]);
        $data['schedule_resource_id'] = $data['schedule_resource_id'] ?? ScheduleResource::where('active', true)->orderBy('id')->value('id');
        $data['material_due_date'] = $data['material_due_date'] ?? $data['start_date'];
        $data['allow_overtime'] = $request->boolean('allow_overtime');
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
            'schedule_resource_id' => 'nullable|integer|exists:lini_produksi,id',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'material_due_date' => 'nullable|date|before_or_equal:start_date',
            'allow_overtime' => 'nullable|boolean',
            'reason' => 'required|string|min:5|max:2000',
        ]);
        $data['schedule_resource_id'] = $data['schedule_resource_id'] ?? $slot->schedule_resource_id;
        $data['material_due_date'] = $data['material_due_date'] ?? $data['start_date'];
        $data['allow_overtime'] = $request->boolean('allow_overtime');
        (new Scheduling($request->user()))->reschedule($slot, $data, $data['operation_token']);

        return back()->with('success', 'Jadwal SPK berhasil diperbarui.');
    }

    public function sampleOutputProof(Request $request, WorkOrder $work)
    {
        abort_unless(SampleHandoverProof::enabled(), 403);
        $user = $request->user();
        abort_unless(
            $user->can('production.manage') || ($user->can('production.operate') && (int) $work->operator_id === (int) $user->id),
            403
        );
        $quantity = max(0, (int) $request->query('quantity', 0));
        $notes = (string) $request->query('notes', '');
        $png = SampleHandoverProof::forPickupRequest($work, $quantity, $notes, $user->name);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="'.SampleHandoverProof::filename('pickup', $work).'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function output(Request $request, WorkOrder $work)
    {
        $useSample = $request->boolean('use_sample_proof');
        if ($useSample && ! SampleHandoverProof::enabled()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'bukti_serah' => 'Contoh bukti hanya tersedia pada mode demo atau pengujian.',
            ]);
        }
        $data = $request->validate([
            'operation_token' => 'required|uuid',
            'quantity' => 'required|integer|min:1|max:1000000',
            'notes' => 'nullable|string|max:2000',
            'signature_data' => 'nullable|string|max:3000000',
            'bukti_serah' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'use_sample_proof' => 'nullable|boolean',
        ]);
        RequiredProof::check($request, 'bukti_serah', 'Lampirkan bukti serah hasil.');
        $data['notes'] = trim((string) ($data['notes'] ?? '')) ?: 'Hasil siap dijemput di area Produksi.';
        $signaturePath = SignatureStorage::storeBase64Png($data['signature_data'] ?? null, 'signatures/sth-out');
        $proofPath = null;
        if ($request->hasFile('bukti_serah')) {
            $proofPath = $request->file('bukti_serah')->store('sth-handovers', 'local');
            if (! $proofPath) {
                if ($signaturePath) {
                    Storage::disk('local')->delete($signaturePath);
                }
                throw \Illuminate\Validation\ValidationException::withMessages(['bukti_serah' => 'Bukti selesai & penjemputan gagal disimpan. Unggah kembali.']);
            }
        } elseif ($useSample) {
            $proofPath = 'sth-handovers/contoh-sth-'.$work->id.'-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6)).'.png';
            Storage::disk('local')->put($proofPath, SampleHandoverProof::forPickupRequest($work, (int) $data['quantity'], (string) $data['notes'], $request->user()->name));
        }
        try {
            (new Production($request->user()))->handoverOutput($work, $data['quantity'], $data['notes'], $data['operation_token'], $signaturePath, $proofPath);
        } finally {
            if ($signaturePath && ! OutputHandover::where('ttd_pengirim_path', $signaturePath)->exists()) {
                Storage::disk('local')->delete($signaturePath);
            }
            if ($proofPath && ! OutputHandover::where('bukti_serah_path', $proofPath)->exists()) {
                Storage::disk('local')->delete($proofPath);
            }
        }

        return redirect(route('production.show', $work).'#serah-hasil')->with('success', 'Permintaan jemput terkirim ke Gudang.');
    }
}

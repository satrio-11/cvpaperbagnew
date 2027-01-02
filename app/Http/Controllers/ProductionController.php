<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\Item;
use App\Models\MaterialAddition;
use App\Models\ProductionDailyLog;
use App\Models\ProductionRequest;
use App\Models\QcInspection;
use App\Models\QcSubmission;
use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use App\Models\Stage;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Production;
use App\Support\MaterialPurchasePlan;
use App\Support\MaterialRecommendation;
use App\Support\RequiredProof;
use App\Support\SampleQcProof;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductionController extends Controller
{
    public function index(Request $r)
    {
        Gate::authorize('production.view');
        $filters = $r->validate([
            'tab' => 'nullable|in:spk,needs,jadwal',
            'q' => 'nullable|string|max:100',
            'status' => 'nullable|in:needs,open,active,materials,ready,running,qc,rework,scrap,troubled,handover,closed',
            'view' => 'nullable|in:week,month',
            'week' => 'nullable|date',
            'month' => 'nullable|date_format:Y-m',
            'date' => 'nullable|date',
        ]);
        $canManage = $r->user()->can('production.manage');
        $requestedTab = $filters['tab'] ?? 'spk';
        $activeTab = ($canManage && $requestedTab === 'jadwal') ? 'jadwal' : 'spk';
        $search = $filters['q'] ?? null;
        $status = $filters['status'] ?? ($canManage && $requestedTab === 'needs' ? 'needs' : null);
        $selectedDate = ($activeTab === 'jadwal' && isset($filters['date']))
            ? \Carbon\Carbon::parse($filters['date'])->startOfDay()
            : null;

        $worksQuery = WorkOrder::with([
            'productionRequest.item',
            'productionRequest.orderLine.order',
            'operator',
            'stages.submissions',
            'materials.item',
            'scheduleSlot.resource',
            'scheduleSlot.allocations',
            'outputHandovers.receipts',
        ])
            ->when($status === 'needs', fn ($q) => $q->whereRaw('1 = 0'))
            ->when($r->user()->role === 'operator', fn ($q) => $q->where('operator_id', $r->user()->id)->openForOperator())
            // SPK yang sudah ditutup dilihat Kepala Produksi di Riwayat pekerjaan.
            ->when(($activeTab === 'jadwal' || $canManage) && ! $status, fn ($q) => $q->where('status', '!=', 'closed'))
            ->when($selectedDate, function ($q) use ($selectedDate) {
                $d = $selectedDate->toDateString();
                $q->where(function ($sub) use ($d) {
                    $sub->whereHas('scheduleSlot.allocations', fn ($a) => $a->whereDate('work_date', $d))
                        ->orWhere(function ($fallback) use ($d) {
                            $fallback->whereDoesntHave('scheduleSlot.allocations')
                                ->whereDate('start_date', '<=', $d)
                                ->whereDate('due_date', '>=', $d);
                        });
                });
            })
            ->when($search, function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(fn ($query) => $query->where('number', 'like', $like)
                    ->orWhereHas('productionRequest.item', fn ($item) => $item->where('name', 'like', $like)->orWhere('code', 'like', $like))
                    ->orWhereHas('productionRequest.orderLine.order', fn ($order) => $order->where('number', 'like', $like)));
            })
            ->when($status === 'open', fn ($q) => $q->where('status', '!=', 'closed'))
            ->when($status === 'active', fn ($q) => $q->whereIn('status', ['ready', 'running']))
            ->when(in_array($status, ['materials', 'ready', 'running', 'closed'], true), fn ($q) => $q->where('status', $status))
            ->when($status === 'qc', fn ($q) => $q->where('status', '!=', 'closed')->whereHas('stages', fn ($s) => $s->where('requires_qc', true)->whereHas('submissions', fn ($sub) => $sub->whereColumn('quantity', '>', 'reviewed'))))
            ->when($status === 'rework', fn ($q) => $q->where('status', '!=', 'closed')->whereHas('stages.submissions', fn ($sub) => $sub->whereRaw('(failed - scrapped - scrap_proposed) > COALESCE((SELECT SUM(r.quantity) FROM pengajuan_qc r WHERE r.parent_id = pengajuan_qc.id), 0)')))
            ->when($status === 'scrap', fn ($q) => $q->where('status', '!=', 'closed')->whereHas('stages.submissions', fn ($sub) => $sub->where('scrap_proposed', '>', 0)))
            ->when($status === 'troubled', fn ($q) => $q->where('status', '!=', 'closed')->where(fn ($t) => $t
                ->whereDate('due_date', '<', today())
                ->orWhereRaw('replacement_quantity < COALESCE((SELECT SUM(qs.scrapped) FROM pengajuan_qc qs JOIN tahap_produksi st ON st.id = qs.stage_id WHERE st.work_order_id = spk_produksi.id), 0)')
                ->orWhereHas('stages.submissions', fn ($sub) => $sub->where('scrap_proposed', '>', 0)
                    ->orWhereRaw('(failed - scrapped - scrap_proposed) > COALESCE((SELECT SUM(r.quantity) FROM pengajuan_qc r WHERE r.parent_id = pengajuan_qc.id), 0)'))))
            ->when($status === 'handover', fn ($q) => $q->where('status', '!=', 'closed')
                ->whereRaw('received < COALESCE((SELECT SUM(qs.passed) FROM pengajuan_qc qs JOIN tahap_produksi st ON st.id = qs.stage_id WHERE st.work_order_id = spk_produksi.id AND st.is_final = 1), 0)')
                ->where(fn ($h) => $h
                    ->whereHas('outputHandovers', fn ($oh) => $oh->whereRaw('quantity > COALESCE((SELECT SUM(r.quantity) FROM penerimaan_hasil_produksi r WHERE r.output_handover_id = serah_hasil_produksi.id), 0)'))
                    ->orWhere(fn ($complete) => $complete
                        ->whereRaw('quantity <= COALESCE((SELECT SUM(qs.passed) FROM pengajuan_qc qs JOIN tahap_produksi st ON st.id = qs.stage_id WHERE st.work_order_id = spk_produksi.id AND st.is_final = 1), 0)')
                        ->whereDoesntHave('stages.submissions', fn ($sub) => $sub->whereColumn('quantity', '>', 'reviewed')
                            ->orWhere('scrap_proposed', '>', 0)
                            ->orWhereRaw('(failed - scrapped - scrap_proposed) > COALESCE((SELECT SUM(r.quantity) FROM pengajuan_qc r WHERE r.parent_id = pengajuan_qc.id), 0)')))));

        $works = ($activeTab === 'jadwal' ? $worksQuery->orderBy('start_date')->orderBy('due_date') : $worksQuery->latest())
            ->paginate(10)->withQueryString();

        $showNeeds = $canManage && $activeTab === 'spk' && ($status === null || $status === 'needs') && $works->currentPage() === 1;
        $needs = $showNeeds
            ? ProductionRequest::with(['item', 'workOrders', 'orderLine.order'])
                ->get()
                ->filter(fn ($n) => $n->remaining > 0 && (! $n->orderLine || $n->orderLine->order->status === 'confirmed'))
                ->when($search, function ($col) use ($search) {
                    $needle = mb_strtolower($search);

                    return $col->filter(fn ($n) => str_contains(mb_strtolower($n->number), $needle)
                        || str_contains(mb_strtolower((string) $n->item?->name), $needle)
                        || str_contains(mb_strtolower((string) $n->orderLine?->order?->number), $needle));
                })
                ->values()
            : collect();
        $needSlots = $needs->isNotEmpty()
            ? ScheduleSlot::with('resource')->where('status', 'confirmed')
                ->where(function ($q) use ($needs) {
                    $requestIds = $needs->pluck('id');
                    $orderIds = $needs->map(fn ($n) => $n->orderLine?->order_id)->filter()->unique();
                    $q->whereIn('production_request_id', $requestIds);
                    if ($orderIds->isNotEmpty()) {
                        $q->orWhereIn('order_id', $orderIds);
                    }
                })->get()
            : collect();

        $resources = $canManage ? ScheduleResource::where('active', true)->orderBy('id')->get() : collect();
        $primaryResource = $resources->first();
        $capacitySettings = $primaryResource ? \App\Services\DailyCapacity::settings($primaryResource) : [
            'daily_capacity' => 2000, 'overtime_limit' => 200, 'max_capacity' => 2200,
            'work_days' => [1, 2, 3, 4, 5, 6], 'category_capacities' => ['paperbag' => 2000, 'box' => 600, 'spunbond' => 800],
        ];
        $showLineColumn = $resources->count() > 1;

        $calendarView = $filters['view'] ?? (isset($filters['month']) ? 'month' : 'week');
        $today = today();
        $monthAnchor = isset($filters['month'])
            ? \Carbon\Carbon::createFromFormat('Y-m', $filters['month'])->startOfMonth()
            : ($selectedDate ? $selectedDate->copy()->startOfMonth() : $today->copy()->startOfMonth());
        $weekStart = isset($filters['week'])
            ? \Carbon\Carbon::parse($filters['week'])->startOfWeek(\Carbon\Carbon::MONDAY)
            : ($selectedDate ? $selectedDate->copy()->startOfWeek(\Carbon\Carbon::MONDAY) : $today->copy()->startOfWeek(\Carbon\Carbon::MONDAY));
        $calendarDays = collect();
        $periodLabel = '';

        if ($activeTab === 'jadwal' && $primaryResource) {
            if ($calendarView === 'month') {
                $grid = \App\Services\DailyCapacity::monthGrid($primaryResource, $monthAnchor, $selectedDate);
                $periodLabel = $grid['month_label'];
                $calendarDays = collect($grid['days'])->map(fn ($d) => (object) $d);
            } else {
                $weekEnd = $weekStart->copy()->addDays(6);
                $periodLabel = \App\Support\Format::dateRange($weekStart, $weekEnd, true);
                for ($i = 0; $i < 7; $i++) {
                    $day = $weekStart->copy()->addDays($i);
                    $usage = \App\Services\DailyCapacity::dayUsage($primaryResource, $day);
                    $calendarDays->push((object) [
                        'date' => $day,
                        'date_string' => $day->toDateString(),
                        'day_short' => \App\Services\DailyCapacity::WEEKDAY_LABELS[(int) $day->dayOfWeekIso] ?? $day->format('D'),
                        'day_num' => $day->day,
                        'month_short' => $day->copy()->locale('id')->translatedFormat('M'),
                        'is_today' => $day->isSameDay($today),
                        'is_selected' => $selectedDate ? $day->isSameDay($selectedDate) : false,
                        'is_working' => $usage['is_working'],
                        'used_qty' => (int) round($usage['used_load']),
                        'daily_capacity' => $usage['daily_capacity'],
                        'pct' => $usage['pct'],
                        'count' => $usage['job_count'],
                        'tone' => $usage['tone'],
                    ]);
                }
            }
        }

        $indexUser = $r->user();
        $pendingDeliveries = collect();
        if ($indexUser->role === 'operator') {
            $pendingDeliveries = \App\Models\MaterialDelivery::with([
                'dispatcher',
                'assignee',
                'items.workOrder',
                'transfers.workOrder',
                'transfers.lines.receipts',
            ])
                ->whereNotNull('dispatched_at')
                ->whereNull('cancelled_at')
                ->whereHas('transfers', fn ($tq) => $tq->whereNull('cancelled_at')
                    ->whereHas('workOrder', fn ($wq) => $wq->where('operator_id', $indexUser->id))
                    ->whereHas('lines', fn ($lq) => $lq->whereRaw('quantity > (SELECT COALESCE(SUM(quantity), 0) FROM penerimaan_serah_bahan WHERE material_transfer_line_id = detail_serah_bahan.id) + COALESCE(discrepancy_quantity, 0)')))
                ->latest('dispatched_at')
                ->get()
                ->values();
        }

        $reworkTasks = $activeTab === 'spk'
            ? QcSubmission::with([
                'stage.workOrder.productionRequest.item',
                'stage.workOrder.operator',
                'inspections',
                'reworks',
            ])
                ->whereRaw('(failed - scrapped - scrap_proposed) > COALESCE((SELECT SUM(r.quantity) FROM pengajuan_qc r WHERE r.parent_id = pengajuan_qc.id), 0)')
                ->whereHas('stage.workOrder', fn ($wq) => $wq->where('status', '!=', 'closed')
                    ->when($indexUser->role === 'operator', fn ($opQ) => $opQ->where('operator_id', $indexUser->id)))
                ->latest('id')
                ->get()
                ->filter(fn ($sub) => $sub->availableForRework() > 0)
                ->values()
            : collect();

        return view('production.index', compact(
            'works', 'needs', 'needSlots', 'activeTab', 'status',
            'resources', 'primaryResource', 'capacitySettings', 'showLineColumn',
            'calendarView', 'monthAnchor', 'weekStart', 'selectedDate', 'calendarDays', 'periodLabel', 'pendingDeliveries', 'reworkTasks'
        ));
    }

    public function history(Request $r)
    {
        $search = trim((string) ($r->validate(['q' => 'nullable|string|max:100'])['q'] ?? ''));
        $canManage = $r->user()->can('production.manage');
        $works = WorkOrder::with(['productionRequest.item', 'operator', 'materials', 'outputHandovers.receipts'])
            ->when(! $canManage, fn ($q) => $q->where('operator_id', $r->user()->id))
            ->productionDone()
            ->when($search !== '', fn ($q) => $q->where(fn ($match) => $match->where('number', 'like', '%'.$search.'%')
                ->orWhereHas('productionRequest.item', fn ($item) => $item->where('name', 'like', '%'.$search.'%'))))
            ->latest('id')->paginate(10)->withQueryString();

        return view('production.history', compact('works', 'search', 'canManage'));
    }

    public function showNeed(ProductionRequest $need)
    {
        Gate::authorize('production.manage');
        $need->load([
            'item',
            'workOrders.stages.submissions',
            'workOrders.materials.transferLines.receipts',
            'workOrders.outputHandovers.receipts',
            'orderLine.order.agreements',
            'orderLine.order.referenceProduct',
        ]);

        return $this->renderNeed($need, $need->orderLine?->order);
    }

    public function renderNeed(ProductionRequest $need, ?\App\Models\Order $order = null)
    {
        $slot = ScheduleSlot::with('resource')->where('status', 'confirmed')
            ->when($order, fn ($q) => $q->where('order_id', $order->id)->where('order_version', $order->version))
            ->when(! $order, fn ($q) => $q->where('production_request_id', $need->id))
            ->latest('id')->first();
        $specification = MaterialRecommendation::specification($need);
        $workIds = $need->workOrders->pluck('id');
        $events = AuditEvent::with('user')
            ->where(function ($q) use ($need, $workIds) {
                $q->where(fn ($sub) => $sub->where('subject_type', 'production_request')->where('subject_id', $need->id));
                if ($workIds->isNotEmpty()) {
                    $q->orWhere(fn ($sub) => $sub->where('subject_type', 'work')->whereIn('subject_id', $workIds));
                }
            })
            ->latest()->get();

        return view('production.need-show', compact('need', 'order', 'slot', 'specification', 'events'));
    }

    public function create(Request $r, ProductionRequest $need)
    {
        Gate::authorize('production.manage');
        $need->load(['item.bom.material', 'workOrders', 'orderLine.order.agreements', 'orderLine.order.referenceProduct']);
        $filters = $r->validate(['bom_item_id' => 'nullable|integer', 'mode' => 'nullable|in:manual']);
        $bomProducts = $need->type === 'custom' ? MaterialRecommendation::candidates() : collect();
        $categoryTemplates = MaterialRecommendation::categoryTemplates();
        $manual = ($filters['mode'] ?? null) === 'manual';
        $reference = old('bom_item_id', $filters['bom_item_id'] ?? null);
        $resolved = MaterialRecommendation::resolve($need, $bomProducts, $reference, $manual);
        $bom = $resolved['bom'];
        $bomSource = $resolved['source'];
        $bomSourceLabel = $resolved['source_label'];
        $bomIsEstimate = $resolved['is_estimate'];
        $differences = $resolved['differences'];
        $ambiguousMaterial = $resolved['ambiguous_material'];
        $missingMaterials = $resolved['missing_materials'] ?? [];
        $applicableBomLines = $resolved['applicable_lines'];
        $specification = MaterialRecommendation::specification($need);
        $stagePlan = Stage::planFor($need, $specification);
        $materials = Item::where('kind', 'material')->orderBy('name')->get();
        $schedule = ScheduleSlot::with(['resource', 'allocations'])->where('status', 'confirmed')
            ->when($need->type === 'custom', fn ($q) => $q->where('order_id', $need->orderLine->order_id)->where('order_version', $need->orderLine->order->version))
            ->when($need->type !== 'custom', fn ($q) => $q->where('production_request_id', $need->id))->first();
        $resources = ScheduleResource::where('active', true)->orderBy('id')->get();
        $capCategory = \App\Services\DailyCapacity::categoryFor($need);
        $defaultQualityStandard = \App\Services\DailyCapacity::defaultQualityStandard($capCategory, $specification['handle'] ?? null);
        $capacityPlan = null;
        $calendarGrid = null;
        if (! $schedule && $resources->isNotEmpty()) {
            $primaryRes = $resources->first();
            $capacityPlan = \App\Services\DailyCapacity::plan($primaryRes, (int) $need->remaining, today(), $capCategory, false, null, $need->type);
            $calendarGrid = \App\Services\DailyCapacity::monthGrid($primaryRes, $capacityPlan['start_date']->copy()->startOfMonth(), $capacityPlan['start_date']);
        }

        return view('production.create', compact(
            'need', 'bom', 'bomProducts', 'categoryTemplates', 'bomSource', 'bomSourceLabel', 'bomIsEstimate',
            'applicableBomLines', 'ambiguousMaterial', 'missingMaterials', 'stagePlan', 'materials', 'manual', 'specification',
            'differences', 'schedule', 'capacityPlan', 'calendarGrid', 'capCategory', 'defaultQualityStandard'
        ) + [
            'operators' => User::where('role', 'operator')->where('active', true)->get(),
            'resources' => $resources,
        ]);
    }

    public function schedulePreview(Request $r)
    {
        Gate::authorize('production.manage');
        $d = $r->validate([
            'resource_id' => 'nullable|integer|exists:lini_produksi,id',
            'quantity' => 'required|integer|min:1|max:1000000',
            'start_date' => 'nullable|date',
            'month' => 'nullable|date_format:Y-m',
            'category' => 'nullable|in:paperbag,box,spunbond',
            'type' => 'nullable|in:custom,restock',
            'allow_overtime' => 'nullable|boolean',
            'customer_due_date' => 'nullable|date',
        ]);

        $resource = ! empty($d['resource_id'])
            ? ScheduleResource::where('active', true)->findOrFail($d['resource_id'])
            : ScheduleResource::where('active', true)->orderBy('id')->firstOrFail();

        $fromDate = ! empty($d['start_date']) ? \Carbon\Carbon::parse($d['start_date'])->startOfDay() : today();
        if ($fromDate->lt(today())) {
            $fromDate = today();
        }
        $category = $d['category'] ?? 'paperbag';
        $type = $d['type'] ?? 'restock';
        $allowOvertime = $r->boolean('allow_overtime');

        $plan = \App\Services\DailyCapacity::plan($resource, (int) $d['quantity'], $fromDate, $category, $allowOvertime, null, $type);
        $monthAnchor = ! empty($d['month'])
            ? \Carbon\Carbon::createFromFormat('Y-m', $d['month'])->startOfMonth()
            : $plan['start_date']->copy()->startOfMonth();
        $grid = \App\Services\DailyCapacity::monthGrid($resource, $monthAnchor, $plan['start_date']);

        $customerDue = ! empty($d['customer_due_date']) ? \Carbon\Carbon::parse($d['customer_due_date'])->startOfDay() : null;
        $exceedsCustomerDue = $type === 'custom' && $customerDue && $plan['ready_estimate']->gt($customerDue);

        return response()->json([
            'month' => $grid['month'],
            'month_label' => $grid['month_label'],
            'prev_month' => $grid['prev_month'],
            'next_month' => $grid['next_month'],
            'days' => array_map(fn ($day) => [
                'date' => $day['date_string'],
                'day_num' => $day['day_num'],
                'in_month' => $day['in_month'],
                'is_today' => $day['is_today'],
                'is_selected' => $day['is_selected'],
                'is_working' => $day['is_working'],
                'used_qty' => $day['used_qty'],
                'daily_capacity' => $day['daily_capacity'],
                'remaining_qty' => $day['remaining_qty'],
                'overtime_qty' => $day['overtime_qty'],
                'count' => $day['count'],
                'tone' => $day['tone'],
                'selectable' => $day['selectable'],
            ], $grid['days']),
            'plan' => [
                'start_date' => $plan['start_date']->toDateString(),
                'start_label' => \App\Support\Format::dateShort($plan['start_date'], true),
                'material_due_date' => $plan['material_due_date']->toDateString(),
                'material_due_label' => \App\Support\Format::dateShort($plan['material_due_date'], true),
                'material_due_note' => $plan['material_due_date']->lt($plan['start_date']) ? '1 hari kerja sebelum mulai' : 'Hari yang sama saat mulai',
                'ready_date' => $plan['ready_estimate']->toDateString(),
                'ready_label' => \App\Support\Format::dateShort($plan['ready_estimate'], true),
                'min_working_days' => $plan['min_working_days'],
                'daily_capacity' => $plan['daily_capacity'],
                'overtime_limit' => $plan['overtime_limit'],
                'needs_overtime' => $plan['needs_overtime'],
                'uses_overtime' => $plan['uses_overtime'],
                'total_overtime_qty' => $plan['total_overtime_qty'],
                'overtime_recommendation' => $plan['overtime_recommendation'] ? [
                    'date_label' => \App\Support\Format::dateShort(\Carbon\Carbon::parse($plan['overtime_recommendation']['date'])),
                    'overtime_qty' => $plan['overtime_recommendation']['overtime_qty'],
                ] : null,
                'exceeds_customer_due' => $exceedsCustomerDue,
                'customer_due_label' => $customerDue ? \App\Support\Format::dateShort($customerDue, true) : null,
                'allocations' => array_map(fn ($a) => [
                    'date' => $a['date'],
                    'label' => \App\Support\Format::dateShort(\Carbon\Carbon::parse($a['date'])),
                    'quantity' => $a['quantity'],
                    'normal_qty' => $a['normal_qty'],
                    'overtime_qty' => $a['overtime_qty'],
                ], $plan['allocations']),
            ],
        ]);
    }

    public function store(Request $r, ProductionRequest $need)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'quantity' => 'required|integer|min:1|max:1000000',
            'operator_id' => 'required|exists:pengguna,id', 'start_date' => 'required|date', 'due_date' => 'required|date|after_or_equal:start_date',
            'schedule_resource_id' => 'nullable|integer|exists:lini_produksi,id',
            'material_due_date' => 'nullable|date|before_or_equal:start_date',
            'allow_overtime' => 'nullable|boolean',
            'priority' => 'required|in:normal,high', 'quality_standard' => 'nullable|string|max:3000',
            'bom_item_id' => ['nullable', 'integer', Rule::exists('barang', 'id')->whereIn('kind', ['product', 'bom_template'])],
            'bom_revision' => 'nullable|string|size:64',
            'versi_desain' => 'nullable|integer|min:1',
            'tinjau_acuan' => 'nullable|boolean',
            'materials' => 'required|array|min:1|max:20', 'materials.*.item_id' => 'required|distinct|exists:barang,id',
            'materials.*.per_unit' => 'nullable|numeric|decimal:0,5|min:0.00001|max:10000',
            'materials.*.quantity' => 'required|numeric|decimal:0,3|min:0.001|max:10000000',
            'materials.*.cadangan_persen' => 'nullable|numeric|decimal:0,2|min:0|max:100',
            'stages' => 'required|array|min:2|max:5', 'stages.*' => ['required', 'string', 'distinct', Rule::in(Stage::PRODUCTION_STAGES)]]);
        $d['qc_workflow'] = 'three_checkpoints';
        $d['allow_overtime'] = $r->boolean('allow_overtime');
        $id = (new Production($r->user()))->issue($need, $d, $d['operation_token']);

        return redirect()->route('production.show', $id)->with('success', 'SPK diterbitkan. Gudang dapat melihat kebutuhan bahan.');
    }

    public function show(WorkOrder $work)
    {
        Gate::authorize('production.view');
        Gate::authorize('work.read', $work);
        $work->load(['productionRequest.item', 'productionRequest.orderLine.order', 'agreement', 'materials.item', 'bomProduct',
            'materialAdditions.stage', 'materialAdditions.requirement.item', 'operator', 'stages.submissions.inspections',
            'stages.submissions.reworks', 'scheduleSlot.resource', 'scheduleSlot.rescheduler', 'outputHandovers.creator', 'outputHandovers.receipts.receiver',
            'materialTransfers.creator', 'materialTransfers.issuer', 'materialTransfers.lines.receipts.receiver', 'materialTransfers.lines.resolver',
            'materialReturns.lines.requirement.item', 'materialReturns.lines.receipts.receiver', 'materialReturns.creator', 'materialReturns.canceller']);
        if (auth()->user()->can('warehouse.execute')) {
            $work->productionRequest->orderLine?->order?->load(['payments', 'lines.reservation']);
        }
        $events = AuditEvent::with('user')->where('subject_type', 'work')->where('subject_id', $work->id)->latest()->get();
        $purchasePlans = auth()->user()->can('warehouse.view')
            ? MaterialPurchasePlan::forItems($work->materials->pluck('item')) : collect();
        $materialSupplyAlerts = auth()->user()->can('production.manage') && $work->status === 'materials'
            ? \App\Support\MaterialSupplyAlert::forWorkOrder($work, $purchasePlans->isNotEmpty() ? $purchasePlans : null)
            : [];
        $dailyLogs = ProductionDailyLog::whereHas('stage', fn ($q) => $q->where('work_order_id', $work->id))
            ->with(['stage', 'operator', 'allocations'])->latest('id')->get();

        $materials = auth()->user()->can('production.manage') ? Item::where('kind', 'material')->orderBy('name')->get() : collect();

        return view('production.show', compact('work', 'events', 'purchasePlans', 'materialSupplyAlerts', 'materials', 'dailyLogs'));
    }

    public function requestMaterial(Request $r, WorkOrder $work)
    {
        if ($r->has('items')) {
            $d = $r->validate([
                'operation_token' => 'required|uuid',
                'stage_id' => 'required|integer|exists:tahap_produksi,id',
                'qc_submission_id' => 'nullable|integer|exists:pengajuan_qc,id',
                'reason' => ['required', Rule::in(array_keys(MaterialAddition::REASONS))],
                'notes' => 'nullable|string|max:2000',
                'items' => 'required|array|min:1|max:30',
                'items.*.item_id' => ['required', Rule::exists('barang', 'id')->where('kind', 'material')],
                'items.*.quantity' => 'nullable|numeric|decimal:0,3|min:0|max:10000000',
            ]);
            $requested = collect($d['items'])
                ->filter(fn ($row) => (float) ($row['quantity'] ?? 0) > 0)
                ->map(fn ($row) => ['item_id' => (int) $row['item_id'], 'quantity' => round((float) $row['quantity'], 3)])
                ->values()
                ->all();
            if ($requested === []) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'items' => 'Isi minimal satu bahan dengan jumlah lebih dari 0.',
                ]);
            }
            $d['items'] = $requested;
        } else {
            $d = $r->validate(['operation_token' => 'required|uuid', 'item_id' => ['required', Rule::exists('barang', 'id')->where('kind', 'material')],
                'stage_id' => 'required|integer|exists:tahap_produksi,id', 'qc_submission_id' => 'nullable|integer|exists:pengajuan_qc,id',
                'quantity' => 'required|numeric|decimal:0,3|min:0.001|max:10000000',
                'reason' => ['required', Rule::in(array_keys(MaterialAddition::REASONS))], 'notes' => 'nullable|string|max:2000']);
        }
        (new Production($r->user()))->requestMaterial($work, $d, $d['operation_token']);

        return redirect(route('production.show', $work).'#bahan-tambahan')->with('success', 'Permintaan bahan tambahan diteruskan ke Gudang.');
    }

    public function cancelMaterial(Request $r, MaterialAddition $addition)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'reason' => 'required|string|min:5|max:2000']);
        $workId = (new Production($r->user()))->cancelMaterial($addition, $d['reason'], $d['operation_token']);

        return redirect(route('production.show', $workId).'#bahan-tambahan')->with('success', 'Sisa bahan yang belum diserahkan dibatalkan.');
    }

    public function replacement(Request $r, WorkOrder $work)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'quantity' => 'required|integer|min:1|max:1000000', 'reason' => 'required|string|min:5|max:2000']);
        (new Production($r->user()))->authorizeReplacement($work, $d['quantity'], $d['reason'], $d['operation_token']);

        return redirect(route('production.show', $work).'#bahan-tambahan')->with('success', 'Operator dapat memulai produksi pengganti pada SPK ini.');
    }

    public function stageAction(Request $r, Stage $stage, string $action)
    {
        $r->validate(['operation_token' => 'required|uuid']);
        $service = new Production($r->user());
        if ($action === 'start') {
            $d = $r->validate(['obstacle' => 'nullable|string|max:1000']);
            $workId = $service->start($stage, $r->operation_token, $d['obstacle'] ?? null);
            $message = $stage->started_at ? 'Catatan hambatan tersimpan.' : ($stage->requires_qc
                ? 'Tahap dimulai. Setorkan hasil untuk pemeriksaan QC setelah pekerjaan selesai.'
                : 'Tahap dimulai. Catat hasil selesai untuk melanjutkan ke tahap berikutnya.');
        } elseif ($action === 'submit') {
            $d = $r->validate(['quantity' => 'required|integer|min:1|max:1000000', 'parent_id' => 'nullable|integer', 'notes' => 'nullable|string|max:2000']);
            $notes = trim((string) ($d['notes'] ?? ''));
            if ($notes === '') {
                $notes = ! empty($d['parent_id']) ? 'Hasil perbaikan dicatat oleh Operator.' : 'Hasil tahap dicatat oleh Operator.';
            }
            $proofPath = $stage->requires_qc ? $this->storeSubmissionProof($r, $stage, $d, $notes) : null;
            try {
                $workId = $service->submit($stage, $d['quantity'], $d['parent_id'] ?? null, $notes, $r->operation_token, $proofPath);
            } finally {
                if ($proofPath && ! QcSubmission::where('bukti_pengajuan_path', $proofPath)->exists()) {
                    Storage::disk('local')->delete($proofPath);
                }
            }
            $message = $stage->requires_qc ? 'Hasil masuk antrean pemeriksaan Staf QC.' : 'Hasil tahap tercatat.';
        } elseif ($action === 'daily') {
            $d = $r->validate(['target' => 'required|integer|min:1|max:1000000', 'quantity' => 'required|integer|min:0|max:1000000',
                'started_at' => 'required|date|before_or_equal:now', 'finished_at' => 'required|date|after_or_equal:started_at|before_or_equal:now', 'notes' => 'required|string|min:5|max:2000']);
            $workId = $service->logDaily($stage, $d, $r->operation_token);
            $message = 'Hasil harian tersimpan. Setoran hasil dilakukan terpisah dan tidak menghitung hasil dua kali; QC mengikuti titik pemeriksaan tahap.';
        } else {
            abort(404);
        }

        return redirect(route('production.show', $workId).'#tahap-'.$stage->id)->with('success', $message);
    }

    private function storeSubmissionProof(Request $r, Stage $stage, array $data, string $notes): string
    {
        $r->validate([
            'bukti_pengajuan' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'use_sample_proof' => 'nullable|boolean',
        ], [
            'bukti_pengajuan.mimes' => 'Format bukti harus JPG, PNG, atau PDF.',
            'bukti_pengajuan.max' => 'Ukuran bukti maksimal 5 MB.',
        ]);
        RequiredProof::check($r, 'bukti_pengajuan', 'Lampirkan bukti pengajuan bertanda tangan Operator.');
        if ($r->boolean('use_sample_proof')) {
            if (! SampleQcProof::enabled()) {
                throw ValidationException::withMessages(['bukti_pengajuan' => 'Contoh bukti hanya tersedia pada mode demo atau pengujian.']);
            }
            // Dibuat ulang dari isian akhir agar jumlah pada bukti selalu sama dengan yang diajukan.
            $path = 'qc-submissions/'.Str::uuid().'.png';
            Storage::disk('local')->put($path, SampleQcProof::forSubmission($stage, (int) $data['quantity'], isset($data['parent_id']) ? (int) $data['parent_id'] : null, $notes, $r->user()->name));

            return $path;
        }
        $path = $r->file('bukti_pengajuan')->store('qc-submissions', 'local');
        if (! $path) {
            throw ValidationException::withMessages(['bukti_pengajuan' => 'Bukti belum tersimpan. Unggah kembali.']);
        }

        return $path;
    }

    private function authorizeSubmission(Request $r, Stage $stage): void
    {
        Gate::authorize('production.operate');
        abort_unless($stage->requires_qc && (int) $stage->workOrder->operator_id === (int) $r->user()->id, 403);
    }

    public function sampleSubmissionProof(Request $r, Stage $stage)
    {
        $this->authorizeSubmission($r, $stage);
        abort_unless(SampleQcProof::enabled(), 403);
        $png = SampleQcProof::forSubmission($stage, max(1, $r->integer('quantity', 1)), $r->integer('parent_id') ?: null, (string) $r->query('notes', ''), $r->user()->name);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="'.SampleQcProof::submissionFilename($stage).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Lembar kosong untuk ditandatangani Operator sebelum hasil diajukan. */
    public function previewSubmission(Request $r, Stage $stage)
    {
        $this->authorizeSubmission($r, $stage);
        $submission = new QcSubmission([
            'stage_id' => $stage->id, 'quantity' => max(1, $r->integer('quantity', 1)), 'parent_id' => $r->integer('parent_id') ?: null,
            'notes' => trim((string) $r->query('notes', '')), 'submitted_by' => $r->user()->id,
        ]);
        $submission->created_at = now();
        $submission->setRelation('stage', $stage->loadMissing('workOrder.productionRequest.item'));
        $submission->setRelation('submitter', $r->user());

        return response(view('documents.operational', ['document' => $submission, 'kind' => 'qc-submission', 'designImage' => null]))
            ->header('Cache-Control', 'private, no-store');
    }

    public function quality(Request $r)
    {
        Gate::authorize('quality.manage');
        if ($r->boolean('history')) {
            $filters = $r->validate([
                'filter' => 'nullable|in:all,rework,scrap,final_today',
                'q' => 'nullable|string|max:100',
            ]);
            $filter = $filters['filter'] ?? 'all';
            $search = trim((string) ($filters['q'] ?? ''));
            $inspections = QcInspection::with([
                'submission.stage.workOrder.productionRequest.item',
                'submission.stage.workOrder.operator',
                'submission.reworks',
                'submission.submitter',
                'inspector',
            ])
                ->when($filter === 'rework', fn ($q) => $q->whereHas('submission', fn ($sub) => $sub
                    ->whereRaw('(failed - scrapped - scrap_proposed) > COALESCE((SELECT SUM(r.quantity) FROM pengajuan_qc r WHERE r.parent_id = pengajuan_qc.id), 0)')))
                ->when($filter === 'scrap', fn ($q) => $q->whereHas('submission', fn ($sub) => $sub->where('scrap_proposed', '>', 0)))
                ->when($filter === 'final_today', fn ($q) => $q->whereDate('created_at', today())
                    ->whereHas('submission.stage', fn ($st) => $st->where('is_final', true)))
                ->when($search !== '', function ($q) use ($search) {
                    $like = '%'.$search.'%';
                    $q->where(fn ($match) => $match
                        ->where('number', 'like', $like)
                        ->orWhereHas('submission.stage.workOrder', fn ($w) => $w->where('number', 'like', $like))
                        ->orWhereHas('submission.stage.workOrder.productionRequest.item', fn ($i) => $i->where('name', 'like', $like)));
                })
                ->latest('id')
                ->paginate(15)
                ->withQueryString();

            return view('production.quality-history', compact('inspections', 'filter', 'search'));
        }
        $queue = QcSubmission::with([
            'stage.workOrder.productionRequest.item',
            'stage.workOrder.productionRequest.orderLine.order',
            'stage.workOrder.agreement',
            'stage.workOrder.operator',
            'submitter',
        ])
            ->whereHas('stage', fn ($q) => $q->where('requires_qc', true)->whereHas('workOrder', fn ($w) => $w->where('status', '!=', 'closed')))
            ->whereColumn('quantity', '>', 'reviewed')->oldest()->orderBy('id')->paginate(10);

        $waiting = [];

        return view('production.quality', compact('queue', 'waiting'));
    }

    public function previewQc(Request $r, QcSubmission $submission)
    {
        Gate::authorize('quality.manage');
        $submission->loadMissing([
            'stage.workOrder.productionRequest.item',
            'stage.workOrder.operator',
            'submitter',
        ]);
        $remainingBefore = max(0, (int) $submission->quantity - (int) $submission->reviewed);
        $maxCap = max(1, $remainingBefore);
        $checked = min($maxCap, max(1, (int) $r->input('checked_qty', $maxCap)));
        $failed = max(0, min($checked, (int) $r->input('failed', 0)));
        $passed = max(0, $checked - $failed);
        $remainingAfter = max(0, $remainingBefore - $checked);
        $scrapProposed = $failed > 0 ? max(0, min($failed, (int) $r->input('propose_scrap_qty', 0))) : 0;
        $reworkQty = max(0, $failed - $scrapProposed);

        $inspection = new QcInspection([
            'qc_submission_id' => $submission->id,
            'passed' => $passed,
            'failed' => $failed,
            'remaining_after' => $remainingAfter,
            'defect' => $failed > 0 ? trim((string) $r->input('defect', '')) ?: null : null,
            'cause' => $failed > 0 ? trim((string) $r->input('cause', '')) ?: null : null,
            'notes' => trim((string) $r->input('notes', '')) ?: null,
            'rework_qty' => $reworkQty,
            'scrap_proposed_qty' => $scrapProposed,
            'scrap_reason' => $scrapProposed > 0 ? trim((string) $r->input('scrap_reason', '')) ?: null : null,
            'inspected_by' => $r->user()->id,
        ]);
        $inspection->created_at = now();
        $inspection->setRelation('submission', $submission);
        $inspection->setRelation('inspector', $r->user());

        $view = view('documents.operational', ['document' => $inspection, 'kind' => 'qc', 'designImage' => null]);
        if ($r->boolean('pdf')) {
            $pdf = new \Dompdf\Dompdf(new \Dompdf\Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans']));
            $pdf->setPaper('A4');
            $pdf->loadHtml($view->render().'<style>.print-controls{display:none}.sheet{margin:0;padding:0;border:0;box-shadow:none;min-height:0}.meta,.signatures,.foot{display:block}.meta>div{display:inline-block;width:48%;vertical-align:top}.signatures>div{display:inline-block;width:45%;vertical-align:top}.foot>span{display:inline-block;width:49%}.foot>span:last-child{text-align:right}.total-row{display:block}.total-row>span,.total-row>strong{display:inline-block;width:49%}.total-row>:last-child{text-align:right}table{page-break-inside:auto}tr{page-break-inside:avoid}body{font-family:"DejaVu Sans",sans-serif;background:#fff}.letterhead-table{display:table;width:100%}.letterhead-table td{display:table-cell;vertical-align:middle}.letterhead-logo-cell{width:68px}.letterhead-doc-cell{width:36%;text-align:right}</style>', 'UTF-8');
            $pdf->render();

            return response($pdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="draf-lembar-qc-'.$submission->id.'.pdf"',
                'Cache-Control' => 'private, no-store',
            ]);
        }

        return response($view)->header('Cache-Control', 'private, no-store');
    }

    public function sampleQcProof(Request $r, QcSubmission $submission)
    {
        Gate::authorize('quality.manage');
        abort_unless(\App\Support\SampleQcProof::enabled(), 403);
        $png = \App\Support\SampleQcProof::generatePng($submission, $r->only(['checked_qty', 'passed', 'failed', 'defect', 'cause', 'notes', 'propose_scrap_qty', 'scrap_reason']));

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="'.\App\Support\SampleQcProof::filename($submission).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function qcAction(Request $r, QcSubmission $submission, string $action)
    {
        Gate::authorize(match ($action) {
            'inspect', 'propose' => 'quality.manage',
            'decide' => 'production.manage',
            default => abort(404),
        });
        $r->validate(['operation_token' => 'required|uuid']);
        $service = new Production($r->user());
        if ($action === 'inspect') {
            $useSample = $r->boolean('use_sample_proof');
            if ($useSample && ! \App\Support\SampleQcProof::enabled()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'bukti_qc' => 'Contoh bukti QC hanya tersedia pada mode demo atau pengujian.',
                ]);
            }
            $causeKeys = implode(',', array_keys(\App\Support\QcTemplates::CAUSES));
            $d = $r->validate([
                'checked_qty' => 'nullable|integer|min:1|max:1000000',
                'passed' => 'nullable|integer|min:0|max:1000000',
                'failed' => 'required|integer|min:0|max:1000000',
                'defect' => 'nullable|string|max:500',
                'defect_choices' => 'nullable|array',
                'defect_choices.*' => 'string|max:160',
                'defect_other' => 'nullable|string|max:160',
                'cause' => 'nullable|in:'.$causeKeys,
                'notes' => 'nullable|string|max:2000',
                'bukti_qc' => ($useSample ? 'nullable' : 'required').'|file|mimes:jpg,jpeg,png,pdf|max:5120',
                'use_sample_proof' => 'nullable|boolean',
                'sample_snapshot' => 'nullable|string|max:4000',
                'propose_scrap_qty' => 'nullable|integer|min:0|max:1000000',
                'scrap_reason' => 'nullable|string|max:2000',
            ], [
                'bukti_qc.required' => 'Unggah bukti hasil pemeriksaan QC bertanda tangan (JPG, PNG, atau PDF).',
                'bukti_qc.mimes' => 'Format bukti harus JPG, PNG, atau PDF maksimal 5 MB.',
                'bukti_qc.max' => 'Ukuran berkas bukti maksimal 5 MB.',
            ]);
            if (empty($d['defect']) && ! empty($d['defect_choices'])) {
                $picked = collect($d['defect_choices'])
                    ->filter(fn ($v) => trim((string) $v) !== '' && $v !== 'Lainnya.')
                    ->values();
                $other = trim((string) ($d['defect_other'] ?? ''));
                if ($other !== '') {
                    $picked->push($other);
                } elseif (in_array('Lainnya.', $d['defect_choices'], true)) {
                    $picked->push('Lainnya');
                }
                $d['defect'] = $picked->implode('; ');
            }
            if (isset($d['checked_qty']) && $d['checked_qty'] !== null) {
                if ((int) $d['failed'] > (int) $d['checked_qty']) {
                    return back()->withErrors(['failed' => 'Jumlah tidak lolos tidak boleh melebihi jumlah diperiksa.'])->withInput();
                }
                $d['passed'] = (int) $d['checked_qty'] - (int) $d['failed'];
            } else {
                $d['passed'] = (int) ($d['passed'] ?? 0);
                $d['checked_qty'] = $d['passed'] + (int) $d['failed'];
            }
            $scrapProposedQty = (int) ($d['propose_scrap_qty'] ?? 0);
            if ($scrapProposedQty > (int) $d['failed']) {
                return back()->withErrors(['propose_scrap_qty' => 'Usulan rusak permanen tidak boleh melebihi jumlah tidak lolos.'])->withInput();
            }
            if ($scrapProposedQty > 0 && trim((string) ($d['scrap_reason'] ?? '')) === '') {
                $d['scrap_reason'] = trim((string) ($d['defect'] ?? '')) ?: 'Tidak layak diperbaiki';
            }
            if ($useSample && ! empty($d['sample_snapshot'])) {
                $snap = json_decode((string) $d['sample_snapshot'], true);
                if (! is_array($snap)
                    || (int) ($snap['checked_qty'] ?? -1) !== (int) $d['checked_qty']
                    || (int) ($snap['failed'] ?? -1) !== (int) $d['failed']
                    || trim((string) ($snap['defect'] ?? '')) !== trim((string) ($d['defect'] ?? ''))
                    || (string) ($snap['cause'] ?? '') !== (string) ($d['cause'] ?? '')
                    || (int) ($snap['propose_scrap_qty'] ?? 0) !== $scrapProposedQty
                    || (array_key_exists('notes', $snap) && trim((string) $snap['notes']) !== trim((string) ($d['notes'] ?? '')))
                    || (array_key_exists('scrap_reason', $snap) && trim((string) $snap['scrap_reason']) !== trim((string) ($d['scrap_reason'] ?? '')))) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'bukti_qc' => 'Nilai pemeriksaan berubah setelah contoh bukti dibuat. Buat ulang contoh bukti terlebih dahulu.',
                    ]);
                }
            }
            $path = null;
            if ($r->hasFile('bukti_qc')) {
                $path = $r->file('bukti_qc')->store('qc-proofs', 'local');
                if (! $path) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['bukti_qc' => 'Bukti QC gagal disimpan. Coba unggah kembali.']);
                }
            } elseif ($useSample) {
                $path = 'qc-proofs/contoh-qc-'.$submission->id.'-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6)).'.png';
                \Illuminate\Support\Facades\Storage::disk('local')->put($path, \App\Support\SampleQcProof::generatePng($submission, $d));
            }
            $d['bukti_qc_path'] = $path;
            try {
                $id = $service->inspect($submission, $d, $r->operation_token);
                if (! empty($d['propose_scrap_qty']) && (int) $d['propose_scrap_qty'] > 0 && (int) $d['failed'] > 0) {
                    $scrapReason = trim((string) ($d['scrap_reason'] ?? '')) ?: ('Usulan rusak dari QC: '.($d['defect'] ?? 'cacat tidak layak perbaikan'));
                    $service->proposeScrap($submission->fresh(), (int) $d['propose_scrap_qty'], $scrapReason, (string) \Illuminate\Support\Str::uuid());
                }
            } finally {
                if ($path && ! QcInspection::where('bukti_qc_path', $path)->exists()) {
                    \Illuminate\Support\Facades\Storage::disk('local')->delete($path);
                }
            }
            if ($r->boolean('from_queue')) {
                return redirect()->route('quality.index')->with('success', 'Hasil pemeriksaan QC tersimpan.');
            }
        } elseif ($action === 'propose') {
            $d = $r->validate(['quantity' => 'required|integer|min:1', 'reason' => 'required|string|min:5|max:2000']);
            $id = $service->proposeScrap($submission, $d['quantity'], $d['reason'], $r->operation_token);
        } else {
            $d = $r->validate(['decision' => 'required|in:accept,reject', 'reason' => 'required|string|min:5|max:2000']);
            $id = $service->decideScrap($submission, $d['decision'] === 'accept', $d['reason'], $r->operation_token);
        }

        return redirect(route('production.show', $id).'#tahap-'.$submission->stage_id)->with('success', 'Keputusan mutu tersimpan.');
    }

    public function recordMaterialUsage(Request $r, WorkOrder $work)
    {
        $d = $r->validate([
            'operation_token' => 'required|uuid',
            'materials' => 'required|array|min:1',
            'materials.*.consumed' => 'required|numeric|decimal:0,3|min:0',
            'materials.*.waste' => 'required|numeric|decimal:0,3|min:0',
        ], [], ['materials.*.consumed' => 'jumlah terpakai', 'materials.*.waste' => 'jumlah rusak']);
        (new Production($r->user()))->recordMaterialUsage($work, $d['materials'], $d['operation_token']);
        $work->refresh()->load('materials');
        $finished = $work->isHeld() || $work->final_passed >= $work->quantity;
        if ($finished && $work->status !== 'closed' && $work->materials->contains(fn ($material) => $material->returnable > 0)) {
            // Langsung lanjut ke formulir pengembalian dengan jumlah sisa yang sudah terisi.
            return redirect(route('production.show', $work).'#aksi-bahan-gudang')->withInput(['_dialog' => 'dialog-request-srb'])
                ->with('success', 'Pemakaian bahan tersimpan. Ajukan sisanya agar diambil Gudang.');
        }

        return back()->with('success', 'Pemakaian bahan tersimpan.');
    }

    public function close(Request $r, WorkOrder $work)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'reason' => 'required|string|min:5|max:2000', 'allow_shortage' => 'nullable|boolean']);
        (new Production($r->user()))->close($work, $d['reason'], $d['operation_token'], (bool) ($d['allow_shortage'] ?? false));

        return back()->with('success', 'SPK ditutup. Kekurangan hasil tetap muncul pada kebutuhan produksi.');
    }
}

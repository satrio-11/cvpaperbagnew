<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\Item;
use App\Models\MaterialAddition;
use App\Models\MaterialRequirement;
use App\Models\OrderRevision;
use App\Models\ProductionDailyLog;
use App\Models\ProductionRequest;
use App\Models\QcSubmission;
use App\Models\QcInspection;
use App\Models\Stage;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use App\Services\Production;
use App\Support\MaterialPurchasePlan;
use App\Support\MaterialRecommendation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ProductionController extends Controller
{
    public function index(Request $r)
    {
        Gate::authorize('production.view');
        $filters = $r->validate([
            'q' => 'nullable|string|max:100',
            'status' => 'nullable|in:open,materials,ready,running,qc,rework,scrap,handover,closed',
        ]);
        $search = $filters['q'] ?? null;
        $status = $filters['status'] ?? null;
        $works = WorkOrder::with(['productionRequest.item', 'productionRequest.orderLine.order', 'operator', 'stages.submissions', 'materials.item', 'scheduleSlot.resource', 'outputHandovers.receipts'])
            ->when($r->user()->role === 'operator', fn ($q) => $q->where('operator_id', $r->user()->id))
            ->when($search, function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(fn ($query) => $query->where('number', 'like', $like)
                    ->orWhereHas('productionRequest.item', fn ($item) => $item->where('name', 'like', $like)->orWhere('code', 'like', $like))
                    ->orWhereHas('productionRequest.orderLine.order', fn ($order) => $order->where('number', 'like', $like)));
            })
            ->when($status === 'open', fn ($q) => $q->where('status', '!=', 'closed'))
            ->when(in_array($status, ['materials', 'ready', 'running', 'closed'], true), fn ($q) => $q->where('status', $status))
            ->when($status === 'qc', fn ($q) => $q->where('status', '!=', 'closed')->whereHas('stages', fn ($s) => $s->where('requires_qc', true)->whereHas('submissions', fn ($sub) => $sub->whereColumn('quantity', '>', 'reviewed'))))
            ->when($status === 'rework', fn ($q) => $q->where('status', '!=', 'closed')->whereHas('stages.submissions', fn ($sub) => $sub->whereRaw('(failed - scrapped - scrap_proposed) > COALESCE((SELECT SUM(r.quantity) FROM qc_submissions r WHERE r.parent_id = qc_submissions.id), 0)')))
            ->when($status === 'scrap', fn ($q) => $q->where('status', '!=', 'closed')->whereHas('stages.submissions', fn ($sub) => $sub->where('scrap_proposed', '>', 0)))
            ->when($status === 'handover', fn ($q) => $q->where('status', '!=', 'closed')->whereRaw('received < COALESCE((SELECT SUM(qs.passed) FROM qc_submissions qs JOIN stages st ON st.id = qs.stage_id WHERE st.work_order_id = work_orders.id AND st.is_final = 1), 0)'))
            ->latest()->paginate(10)->withQueryString();
        $needs = $r->user()->can('production.manage')
            ? ProductionRequest::with(['item', 'workOrders', 'orderLine.order'])->get()->filter(fn ($n) => $n->remaining > 0 && (! $n->orderLine || $n->orderLine->order->status === 'confirmed'))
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
        $revisions = $r->user()->can('production.manage') ? OrderRevision::with('order')->where('status', 'pending')->get() : collect();

        return view('production.index', compact('works', 'needs', 'needSlots', 'revisions'));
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
            'orderLine.order.revisions',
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
            'resource_id' => 'nullable|integer|exists:schedule_resources,id',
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
                'ready_date' => $plan['ready_estimate']->toDateString(),
                'ready_label' => \App\Support\Format::dateShort($plan['ready_estimate'], true),
                'min_working_days' => $plan['min_working_days'],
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
            'operator_id' => 'required|exists:users,id', 'start_date' => 'required|date', 'due_date' => 'required|date|after_or_equal:start_date',
            'schedule_resource_id' => 'nullable|integer|exists:schedule_resources,id',
            'material_due_date' => 'nullable|date|before_or_equal:start_date',
            'allow_overtime' => 'nullable|boolean',
            'priority' => 'required|in:normal,high', 'quality_standard' => 'nullable|string|max:3000',
            'bom_item_id' => ['nullable', 'integer', Rule::exists('items', 'id')->whereIn('kind', ['product', 'bom_template'])],
            'bom_revision' => 'nullable|string|size:64',
            'versi_desain' => 'nullable|integer|min:1',
            'tinjau_acuan' => 'nullable|boolean',
            'materials' => 'required|array|min:1|max:20', 'materials.*.item_id' => 'required|distinct|exists:items,id',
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
        $purchasePlans = auth()->user()->canAny(['production.manage', 'warehouse.execute'])
            ? MaterialPurchasePlan::forItems($work->materials->pluck('item')) : collect();
        $dailyLogs = ProductionDailyLog::whereHas('stage', fn ($q) => $q->where('work_order_id', $work->id))
            ->with(['stage', 'operator', 'allocations'])->latest('id')->get();

        $materials = auth()->user()->can('production.manage') ? Item::where('kind', 'material')->orderBy('name')->get() : collect();

        return view('production.show', compact('work', 'events', 'purchasePlans', 'materials', 'dailyLogs'));
    }

    public function requestMaterial(Request $r, WorkOrder $work)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'item_id' => ['required', Rule::exists('items', 'id')->where('kind', 'material')],
            'stage_id' => 'required|integer|exists:stages,id', 'qc_submission_id' => 'nullable|integer|exists:qc_submissions,id',
            'quantity' => 'required|numeric|decimal:0,3|min:0.001|max:10000000',
            'reason' => ['required', Rule::in(array_keys(MaterialAddition::REASONS))], 'notes' => 'nullable|string|max:2000']);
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
            $d = $r->validate(['quantity' => 'required|integer|min:1|max:1000000', 'parent_id' => 'nullable|integer', 'notes' => 'required|string|min:3|max:2000']);
            $workId = $service->submit($stage, $d['quantity'], $d['parent_id'] ?? null, $d['notes'], $r->operation_token);
            $message = $stage->requires_qc ? 'Hasil masuk antrean pemeriksaan Staf QC.' : 'Hasil tahap tercatat dan dapat diteruskan ke tahap berikutnya.';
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

    public function quality(Request $r)
    {
        Gate::authorize('quality.manage');
        if ($r->boolean('history')) {
            $inspections = QcInspection::with(['submission.stage.workOrder', 'inspector'])->latest('id')->paginate(15)->withQueryString();

            return view('production.quality-history', compact('inspections'));
        }
        $queue = QcSubmission::with(['stage.workOrder.productionRequest.item', 'stage.workOrder.productionRequest.orderLine.order', 'stage.workOrder.agreement', 'stage.workOrder.operator'])
            ->whereHas('stage', fn ($q) => $q->where('requires_qc', true)->whereHas('workOrder', fn ($w) => $w->where('status', '!=', 'closed')))
            ->whereColumn('quantity', '>', 'reviewed')->oldest()->orderBy('id')->paginate(10);

        $waiting = [];
        $works = WorkOrder::with(['productionRequest.orderLine.order', 'operator', 'materials', 'stages.submissions.reworks'])
            ->whereIn('status', ['ready', 'running'])
            ->whereDoesntHave('stages.submissions', fn ($q) => $q->whereColumn('quantity', '>', 'reviewed'))
            ->lazyByIdDesc(50);
        foreach ($works as $work) {
            if ($work->isHeld() || ! $work->hasInitialMaterials()) {
                continue;
            }
            $stage = $work->stages->first(fn ($stage) => $stage->requires_qc && (
                $stage->remainingFresh($work->stageCapacity($stage)) > 0
                || $stage->submissions->contains(fn ($submission) => $submission->availableForRework() > 0)));
            if ($stage) {
                $waiting[] = $stage->setRelation('workOrder', $work);
                if (count($waiting) === 5) {
                    break;
                }
            }
        }

        return view('production.quality', compact('queue', 'waiting'));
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
            $d = $r->validate(['passed' => 'required|integer|min:0|max:1000000', 'failed' => 'required|integer|min:0|max:1000000',
                'defect' => 'nullable|string|max:200', 'cause' => 'nullable|in:mesin,bahan,proses,lainnya', 'notes' => 'nullable|string|max:2000']);
            $id = $service->inspect($submission, $d, $r->operation_token);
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

    public function reconcile(Request $r, MaterialRequirement $material)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'consumed' => 'required|numeric|decimal:0,3|min:0', 'waste' => 'required|numeric|decimal:0,3|min:0']);
        (new Production($r->user()))->reconcile($material, $d['consumed'], $d['waste'], $d['operation_token']);

        return back()->with('success', 'Realisasi bahan diperbarui.');
    }

    public function close(Request $r, WorkOrder $work)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'reason' => 'required|string|min:5|max:2000', 'allow_shortage' => 'nullable|boolean']);
        (new Production($r->user()))->close($work, $d['reason'], $d['operation_token'], (bool) ($d['allow_shortage'] ?? false));

        return back()->with('success', 'SPK ditutup. Kekurangan hasil tetap muncul pada kebutuhan produksi.');
    }

    public function decideRevision(Request $r, OrderRevision $revision)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'decision' => 'required|in:accept,reject', 'reason' => 'required|string|min:10|max:3000']);
        $id = (new Production($r->user()))->decideRevision($revision, $d['decision'] === 'accept', $d['reason'], $d['operation_token']);

        return redirect()->route('orders.show', $id)->with('success', 'Keputusan revisi tersimpan. Periksa langkah berikutnya pada pesanan.');
    }
}

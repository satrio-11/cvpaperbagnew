<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\Item;
use App\Models\MaterialAddition;
use App\Models\MaterialRequirement;
use App\Models\MaterialTransfer;
use App\Models\OrderRevision;
use App\Models\ProductionRequest;
use App\Models\ProductionSchedule;
use App\Models\QcSubmission;
use App\Models\QcInspection;
use App\Models\Stage;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Production;
use App\Services\Scheduling;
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
        $works = WorkOrder::with(['productionRequest.item', 'operator', 'stages.submissions', 'materials.item'])
            ->when($r->user()->role === 'operator', fn ($q) => $q->where('operator_id', $r->user()->id))
            ->when($r->filled('q'), fn ($q) => $q->where('number', 'like', '%'.$r->q.'%'))
            ->when($r->status === 'open', fn ($q) => $q->where('status', '!=', 'closed'))
            ->when($r->status === 'closed', fn ($q) => $q->where('status', 'closed'))
            ->latest()->paginate(8)->withQueryString();
        $needs = $r->user()->can('production.manage')
            ? ProductionRequest::with(['item', 'workOrders', 'orderLine.order'])->get()->filter(fn ($n) => $n->remaining > 0 && (! $n->orderLine || $n->orderLine->order->status === 'confirmed'))
            : collect();
        $revisions = $r->user()->can('production.manage') ? OrderRevision::with('order')->where('status', 'pending')->get() : collect();

        return view('production.index', compact('works', 'needs', 'revisions'));
    }

    public function create(Request $r, ProductionRequest $need)
    {
        Gate::authorize('production.manage');
        $need->load(['item.bom.material', 'workOrders', 'orderLine.order.agreements', 'orderLine.order.referenceProduct']);
        $filters = $r->validate(['bom_item_id' => 'nullable|integer', 'mode' => 'nullable|in:manual']);
        $bomProducts = $need->type === 'custom' ? MaterialRecommendation::candidates() : collect();
        $manual = ($filters['mode'] ?? null) === 'manual';
        $reference = old('bom_item_id', $filters['bom_item_id'] ?? null);
        $bom = match (true) {
            $need->type === 'restock' => $need->item,
            $manual => null,
            (bool) $reference => $bomProducts->firstWhere('id', $reference),
            default => MaterialRecommendation::automatic($need, $bomProducts),
        };
        $specification = MaterialRecommendation::specification($need);
        $differences = $need->type === 'custom' && $bom
            ? MaterialRecommendation::differences($specification, $bom->spesifikasi_bom) : [];
        $materials = Item::where('kind', 'material')->orderBy('name')->get();
        $committed = MaterialRequirement::awaitingIssue()->selectRaw('item_id, SUM(quantity - issued) AS committed')
            ->groupBy('item_id')->pluck('committed', 'item_id');
        $queueSummary = Scheduling::queueSummary();

        return view('production.create', compact('need', 'bom', 'bomProducts', 'materials', 'manual', 'specification', 'differences', 'committed', 'queueSummary') + [
            'operators' => User::where('role', 'operator')->where('active', true)->get()]);
    }

    public function store(Request $r, ProductionRequest $need)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'quantity' => 'required|integer|min:1|max:1000000',
            'operator_id' => 'required|exists:users,id', 'start_date' => 'required|date', 'due_date' => 'required|date|after_or_equal:start_date',
            'material_due_date' => 'nullable|date|before_or_equal:due_date',
            'require_material_handover' => 'nullable|boolean',
            'priority' => 'required|in:normal,high', 'quality_standard' => 'required|string|min:10|max:3000',
            'bom_item_id' => ['nullable', 'integer', Rule::exists('items', 'id')->where('kind', 'product')],
            'bom_revision' => 'nullable|string|size:64',
            'versi_desain' => 'nullable|integer|min:1',
            'tinjau_acuan' => 'nullable|boolean',
            'materials' => 'required|array|min:1|max:20', 'materials.*.item_id' => 'required|distinct|exists:items,id',
            'materials.*.quantity' => 'required|numeric|decimal:0,3|min:0.001|max:10000000',
            'materials.*.cadangan_persen' => 'nullable|numeric|decimal:0,2|min:0|max:100',
            'stages' => 'required|array|min:1|max:10', 'stages.*' => 'required|string|max:150']);
        $id = (new Production($r->user()))->issue($need, $d, $d['operation_token']);

        return redirect()->route('production.show', $id)->with('success', 'SPK diterbitkan. Gudang dapat melihat kebutuhan bahan.');
    }

    public function show(WorkOrder $work)
    {
        Gate::authorize('work.read', $work);
        $work->load([
            'productionRequest.item', 'productionRequest.orderLine.order', 'agreement', 'materials.item', 'bomProduct',
            'materialAdditions.stage', 'materialAdditions.requirement.item', 'operator',
            'stages.submissions.inspections', 'stages.submissions.reworks', 'stages.dailyLogs.operator',
            'materialTransfers.item', 'materialTransfers.issuer', 'materialTransfers.receiver', 'schedule',
        ]);
        if (auth()->user()->can('warehouse.execute')) {
            $work->productionRequest->orderLine?->order?->load(['payments', 'lines.reservation']);
        }
        $events = AuditEvent::with('user')->where('subject_type', 'work')->where('subject_id', $work->id)->latest()->get();
        $purchasePlans = auth()->user()->canAny(['production.manage', 'warehouse.execute'])
            ? MaterialPurchasePlan::forItems($work->materials->pluck('item')) : collect();

        $materials = auth()->user()->can('production.manage') ? Item::where('kind', 'material')->orderBy('name')->get() : collect();
        $dailyLogs = $work->dailyLogs()->with(['stage', 'operator'])->get();

        return view('production.show', compact('work', 'events', 'purchasePlans', 'materials', 'dailyLogs'));
    }

    public function confirmTransfer(Request $r, MaterialTransfer $transfer)
    {
        Gate::authorize('production.confirm-material');
        abort_unless($r->user()->can('production.manage') || $transfer->workOrder->operator_id === $r->user()->id, 403);
        $d = $r->validate([
            'operation_token' => 'required|uuid',
            'received_quantity' => 'required|numeric|decimal:0,3|min:0|max:10000000',
            'notes' => 'nullable|string|max:2000',
            'allow_proceed' => 'nullable|boolean',
        ]);
        $workId = (new Production($r->user()))->confirmMaterialReceipt($transfer, $d, $d['operation_token']);

        return redirect(route('production.show', $workId).'#transfer-bahan')
            ->with('success', 'Konfirmasi penerimaan bahan tersimpan.');
    }

    public function dailyLog(Request $r, Stage $stage)
    {
        Gate::authorize('production.operate');
        $d = $r->validate([
            'operation_token' => 'required|uuid',
            'log_date' => 'required|date_format:Y-m-d|before_or_equal:today',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
            'output_quantity' => 'required|integer|min:1|max:1000000',
            'obstacle' => 'nullable|string|max:1000',
            'notes' => 'nullable|string|max:2000',
        ]);
        $workId = (new Production($r->user()))->recordDailyLog($stage, $d, $d['operation_token']);

        return redirect(route('production.show', $workId).'#tahap-'.$stage->id)
            ->with('success', 'Log progres harian operator tersimpan.');
    }

    public function schedule(Request $r)
    {
        Gate::authorize('production.schedule.view');
        $type = $r->validate(['type' => 'nullable|in:custom,restock'])['type'] ?? null;
        $schedules = ProductionSchedule::with(['workOrder.operator', 'productionRequest.item', 'updater'])
            ->when($type, fn ($q) => $q->where('schedule_type', $type))
            ->orderByRaw("CASE WHEN status = 'completed' THEN 1 ELSE 0 END")
            ->orderBy('planned_start')
            ->paginate(12)->withQueryString();
        $unscheduled = ProductionRequest::with(['item', 'workOrders', 'orderLine.order'])
            ->when($type, fn ($q) => $q->where('type', $type))
            ->whereDoesntHave('schedule')
            ->get()
            ->filter(fn ($n) => $n->remaining > 0 && (! $n->orderLine || $n->orderLine->order->status === 'confirmed'));
        $queueSummary = Scheduling::queueSummary();

        return view('production.schedule', compact('schedules', 'unscheduled', 'queueSummary', 'type'));
    }

    public function scheduleNeed(Request $r, ProductionRequest $need)
    {
        Gate::authorize('production.schedule.manage');
        $d = $r->validate([
            'operation_token' => 'required|uuid',
            'planned_start' => 'required|date',
            'planned_end' => 'required|date|after_or_equal:planned_start',
            'material_due_date' => 'required|date|before_or_equal:planned_start',
        ]);
        (new Scheduling($r->user()))->scheduleRequest($need, $d, $d['operation_token']);

        return back()->with('success', 'Jadwal kebutuhan produksi disimpan.');
    }

    public function reschedule(Request $r, ProductionSchedule $schedule)
    {
        Gate::authorize('production.schedule.manage');
        $d = $r->validate([
            'operation_token' => 'required|uuid',
            'planned_start' => 'required|date',
            'planned_end' => 'required|date|after_or_equal:planned_start',
            'material_due_date' => 'required|date|before_or_equal:planned_start',
            'reason' => 'required|string|min:5|max:2000',
        ]);
        (new Scheduling($r->user()))->reschedule($schedule, $d, $d['reason'], $d['operation_token']);

        return back()->with('success', 'Jadwal produksi dan tanggal bahan siap diperbarui.');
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
            $message = $stage->started_at ? 'Catatan hambatan tersimpan.' : 'Tahap dimulai. Kirim hasil ke QC setelah pekerjaan selesai.';
        } elseif ($action === 'submit') {
            $d = $r->validate(['quantity' => 'required|integer|min:1|max:1000000', 'parent_id' => 'nullable|integer', 'notes' => 'required|string|min:3|max:2000']);
            $workId = $service->submit($stage, $d['quantity'], $d['parent_id'] ?? null, $d['notes'], $r->operation_token);
            $message = 'Hasil masuk antrean pemeriksaan Staf QC.';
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
        $queue = QcSubmission::with(['stage.workOrder.productionRequest.item', 'stage.workOrder.operator'])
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
            $stage = $work->stages->first(fn ($stage) => $stage->remainingFresh($work->stageCapacity($stage)) > 0
                || $stage->submissions->contains(fn ($submission) => $submission->availableForRework() > 0));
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

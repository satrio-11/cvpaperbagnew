<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\Item;
use App\Models\MaterialRequirement;
use App\Models\OrderRevision;
use App\Models\ProductionRequest;
use App\Models\QcSubmission;
use App\Models\Stage;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Production;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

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

    public function create(ProductionRequest $need)
    {
        Gate::authorize('production.manage');
        $need->load(['item.bom.material', 'workOrders', 'orderLine.order.agreements']);

        return view('production.create', ['need' => $need, 'materials' => Item::where('kind', 'material')->get(),
            'operators' => User::where('role', 'operator')->where('active', true)->get()]);
    }

    public function store(Request $r, ProductionRequest $need)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'quantity' => 'required|integer|min:1|max:1000000',
            'operator_id' => 'required|exists:users,id', 'start_date' => 'required|date', 'due_date' => 'required|date|after_or_equal:start_date',
            'priority' => 'required|in:normal,high', 'quality_standard' => 'required|string|min:10|max:3000',
            'materials' => 'required|array|min:1|max:20', 'materials.*.item_id' => 'required|distinct|exists:items,id',
            'materials.*.quantity' => 'required|numeric|decimal:0,3|min:0.001|max:10000000',
            'stages' => 'required|array|min:1|max:10', 'stages.*' => 'required|string|max:150']);
        $id = (new Production($r->user()))->issue($need, $d, $d['operation_token']);

        return redirect()->route('production.show', $id)->with('success', 'SPK diterbitkan. Gudang dapat melihat kebutuhan bahan.');
    }

    public function show(WorkOrder $work)
    {
        Gate::authorize('work.read', $work);
        $work->load(['productionRequest.item', 'productionRequest.orderLine.order', 'agreement', 'materials.item', 'operator', 'stages.submissions.inspections', 'stages.submissions.reworks']);
        $events = AuditEvent::with('user')->where('subject_type', 'work')->where('subject_id', $work->id)->latest()->get();

        return view('production.show', compact('work', 'events'));
    }

    public function stageAction(Request $r, Stage $stage, string $action)
    {
        $r->validate(['operation_token' => 'required|uuid']);
        $service = new Production($r->user());
        if ($action === 'start') {
            $d = $r->validate(['obstacle' => 'nullable|string|max:1000']);
            $service->start($stage, $r->operation_token, $d['obstacle'] ?? null);
        } elseif ($action === 'submit') {
            $d = $r->validate(['quantity' => 'required|integer|min:1|max:1000000', 'parent_id' => 'nullable|integer', 'notes' => 'required|string|min:3|max:2000']);
            $service->submit($stage, $d['quantity'], $d['parent_id'] ?? null, $d['notes'], $r->operation_token);
        } else {
            abort(404);
        }

        return back()->with('success', 'Pekerjaan diperbarui.');
    }

    public function quality(Request $r)
    {
        Gate::authorize('quality.manage');
        $queue = QcSubmission::with(['stage.workOrder.productionRequest.item', 'inspections', 'reworks'])
            ->whereColumn('quantity', '>', 'reviewed')->oldest()->paginate(10);

        return view('production.quality', compact('queue'));
    }

    public function qcAction(Request $r, QcSubmission $submission, string $action)
    {
        $r->validate(['operation_token' => 'required|uuid']);
        $service = new Production($r->user());
        if ($action === 'inspect') {
            $d = $r->validate(['passed' => 'required|integer|min:0|max:1000000', 'failed' => 'required|integer|min:0|max:1000000',
                'defect' => 'nullable|string|max:200', 'cause' => 'nullable|in:mesin,bahan,proses,lainnya', 'notes' => 'nullable|string|max:2000']);
            $id = $service->inspect($submission, $d, $r->operation_token);
        } elseif ($action === 'propose') {
            $d = $r->validate(['quantity' => 'required|integer|min:1', 'reason' => 'required|string|min:5|max:2000']);
            $id = $service->proposeScrap($submission, $d['quantity'], $d['reason'], $r->operation_token);
        } elseif ($action === 'decide') {
            $d = $r->validate(['decision' => 'required|in:accept,reject', 'reason' => 'required|string|min:5|max:2000']);
            $id = $service->decideScrap($submission, $d['decision'] === 'accept', $d['reason'], $r->operation_token);
        } else {
            abort(404);
        }

        return redirect()->route('production.show', $id)->with('success', 'Keputusan mutu tersimpan.');
    }

    public function reconcile(Request $r, MaterialRequirement $material)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'consumed' => 'required|numeric|decimal:0,3|min:0', 'waste' => 'required|numeric|decimal:0,3|min:0']);
        (new Production($r->user()))->reconcile($material, $d['consumed'], $d['waste'], $d['operation_token']);

        return back()->with('success', 'Realisasi bahan diperbarui.');
    }

    public function close(Request $r, WorkOrder $work)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'reason' => 'required|string|min:5|max:2000']);
        (new Production($r->user()))->close($work, $d['reason'], $d['operation_token']);

        return back()->with('success', 'SPK ditutup. Kekurangan hasil tetap muncul pada kebutuhan produksi.');
    }

    public function decideRevision(Request $r, OrderRevision $revision)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'decision' => 'required|in:accept,reject', 'reason' => 'required|string|min:10|max:3000']);
        $id = (new Production($r->user()))->decideRevision($revision, $d['decision'] === 'accept', $d['reason'], $d['operation_token']);

        return redirect()->route('orders.show', $id)->with('success', 'Keputusan revisi tersimpan. Periksa langkah berikutnya pada pesanan.');
    }
}

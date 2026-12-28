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
use App\Support\SignatureStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class ScheduleController extends Controller
{
    public function resource(Request $request)
    {
        $data = $request->validate(['operation_token' => 'required|uuid', 'name' => 'required|string|max:100|unique:schedule_resources,name', 'notes' => 'required|string|min:10|max:2000']);
        (new Scheduling($request->user()))->resource($data['name'], $data['notes'], $data['operation_token']);

        return back()->with('success', 'Antrean kerja ditambahkan. Gunakan hanya resource yang benar-benar dapat berjalan terpisah.');
    }

    public function index(Request $request)
    {
        Gate::authorize('schedule.view');
        $filters = $request->validate(['status' => 'nullable|in:tentative,confirmed,cancelled', 'from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from']);
        $schedule = ScheduleSlot::query()
            ->when($request->user()->role === 'operator', fn ($q) => $q->whereHas('workOrder', fn ($w) => $w->where('operator_id', $request->user()->id)))
            ->when($filters['from'] ?? null, fn ($q, $s) => $q->whereDate('end_date', '>=', $s))
            ->when($filters['to'] ?? null, fn ($q, $s) => $q->whereDate('start_date', '<=', $s));
        $statusCounts = (clone $schedule)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $slots = $schedule->with(['resource', 'order', 'productionRequest.item', 'workOrder.operator', 'workOrder.stages', 'rescheduler'])
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->orderBy('start_date')->paginate(15)->withQueryString();
        $orders = $request->user()->can('production.manage')
            ? Order::where('type', 'custom')->whereIn('status', ['draft', 'confirmed'])
                ->whereNotIn('id', ScheduleSlot::whereNotNull('order_id')->whereNotNull('work_order_id')->select('order_id'))
                ->latest('id')->get()
            : collect();
        $restocks = $request->user()->can('production.manage') ? ProductionRequest::where('type', 'restock')->with('item')->get()->filter(fn ($r) => $r->remaining > 0) : collect();
        $resources = ScheduleResource::where('active', true)->get();

        return view('production.schedule', compact('slots', 'orders', 'restocks', 'resources', 'statusCounts'));
    }

    public function store(Request $request)
    {
        $data = $request->validate(['operation_token' => 'required|uuid', 'schedule_resource_id' => 'required|integer|exists:schedule_resources,id',
            'order_id' => 'nullable|integer|exists:orders,id', 'production_request_id' => 'nullable|integer|exists:production_requests,id',
            'start_date' => 'required|date|after_or_equal:today', 'end_date' => 'required|date|after_or_equal:start_date',
            'material_due_date' => 'required|date|before_or_equal:start_date', 'reason' => 'required|string|min:5|max:2000']);
        (new Scheduling($request->user()))->propose($data, $data['operation_token']);

        return redirect()->route('schedule.index')->with('success', 'Jadwal produksi ditetapkan dan langsung berstatus Dikonfirmasi.');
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
            'schedule_resource_id' => 'required|integer|exists:schedule_resources,id',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'material_due_date' => 'required|date|before_or_equal:start_date',
            'reason' => 'required|string|min:5|max:2000',
        ]);
        (new Scheduling($request->user()))->reschedule($slot, $data, $data['operation_token']);

        return back()->with('success', 'Jadwal berhasil diperbarui dan dicatat pada audit log.');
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

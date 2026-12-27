<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\ProductionRequest;
use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use App\Models\WorkOrder;
use App\Services\Production;
use App\Services\Scheduling;
use App\Support\MaterialAvailability;
use App\Support\MaterialRecommendation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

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
        $slots = $schedule->with(['resource', 'order.lines', 'order.referenceProduct.bom.material', 'productionRequest.item.bom.material', 'workOrder.operator'])
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($request->user()->can('production.manage'), fn ($q) => $q->orderByRaw("CASE WHEN status = 'tentative' THEN 0 ELSE 1 END"))
            ->orderBy('start_date')->paginate(15)->withQueryString();
        $resources = ScheduleResource::where('active', true)->get();
        $materialRisks = $request->user()->can('production.manage') ? $this->materialRisks($slots->getCollection()) : [];

        return view('production.schedule', compact('slots', 'resources', 'statusCounts', 'materialRisks'));
    }

    private function materialRisks(\Illuminate\Support\Collection $slots): array
    {
        $candidates = MaterialRecommendation::candidates();
        $standards = $slots->mapWithKeys(function (ScheduleSlot $slot) use ($candidates) {
            if ($slot->productionRequest) {
                return [$slot->id => $slot->productionRequest->item?->bom ?? collect()];
            }
            $spec = $slot->order?->specification ?? [];
            $product = $candidates->firstWhere('id', $spec['master_product_id'] ?? $slot->order?->produk_acuan_id);
            $bom = $product && ! MaterialRecommendation::differences($spec, $product->spesifikasi_bom) ? $product->bom : collect();

            return [$slot->id => $bom];
        });
        $available = MaterialAvailability::forItems($standards->flatten(1)->pluck('material')->filter()->unique('id'));

        return $slots->mapWithKeys(function (ScheduleSlot $slot) use ($standards, $available) {
            $bom = $standards[$slot->id];
            $target = $slot->order?->lines->sum('quantity') ?? $slot->productionRequest?->quantity ?? 0;
            $short = $bom->map(function ($line) use ($available, $target) {
                $gap = round($line->quantityFor((int) $target) - ($available[$line->material_id]['available'] ?? 0), 3);

                return $gap > 0 ? $line->material->name.' '.\App\Support\Format::qty($gap).' '.$line->material->unit : null;
            })->filter()->join(', ');

            return [$slot->id => $bom->isEmpty() ? 'Periksa standar dan ketersediaan bahan.' : ($short === '' ? 'Bahan acuan tersedia.' : 'Risiko kekurangan bahan '.$short.'.')];
        })->all();
    }

    public function store(Request $request)
    {
        $data = $request->validate(['operation_token' => 'required|uuid', 'schedule_resource_id' => 'required|integer|exists:schedule_resources,id',
            'order_id' => 'nullable|integer|exists:orders,id', 'production_request_id' => 'nullable|integer|exists:production_requests,id',
            'start_date' => 'required|date|after_or_equal:today', 'end_date' => 'required|date|after_or_equal:start_date',
            'material_due_date' => 'required|date|before_or_equal:start_date', 'reason' => 'required|string|min:5|max:2000']);
        (new Scheduling($request->user()))->propose($data, $data['operation_token']);

        return redirect()->route('schedule.index')->with('success', 'Slot tentatif diajukan. Kepala Produksi perlu mengonfirmasi sebelum pelanggan menyepakati.');
    }

    public function decide(Request $request, ScheduleSlot $slot)
    {
        $data = $request->validate(['operation_token' => 'required|uuid', 'decision' => 'required|in:confirm,cancel,renew', 'reason' => 'nullable|string|max:2000',
            'schedule_resource_id' => 'nullable|integer|exists:schedule_resources,id', 'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d', 'preparation_date' => 'nullable|date_format:Y-m-d',
            'material_due_date' => 'nullable|date_format:Y-m-d']);
        $service = new Scheduling($request->user());
        if ($data['decision'] === 'renew') {
            $service->renew($slot, $data['operation_token']);
        } else {
            $service->decide($slot, $data['decision'] === 'confirm', $data['reason'] ?? '', $data['operation_token'], $data);
        }

        return back()->with('success', 'Keputusan jadwal tercatat.');
    }

    public function output(Request $request, WorkOrder $work)
    {
        $data = $request->validate(['operation_token' => 'required|uuid', 'quantity' => 'required|integer|min:1|max:1000000', 'notes' => 'required|string|min:5|max:2000']);
        $id = (new Production($request->user()))->handoverOutput($work, $data['quantity'], $data['notes'], $data['operation_token']);

        return redirect()->route('documents.show', ['output', $id])->with('success', 'Serah hasil diajukan, menunggu pemeriksaan dan penerimaan Gudang.');
    }
}

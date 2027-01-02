<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\Item;
use App\Models\MaterialAddition;
use App\Models\MaterialDelivery;
use App\Models\MaterialRequirement;
use App\Models\MaterialReturn;
use App\Models\MaterialTransfer;
use App\Models\Order;
use App\Models\OutputReceipt;
use App\Models\PurchaseLine;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReceipt;
use App\Models\Shipment;
use App\Models\ShipmentLine;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\MaterialDeliveryService;
use App\Services\Warehouse;
use App\Support\InboundHistory;
use App\Support\MaterialPurchasePlan;
use App\Support\OrderNextStep;
use App\Support\RequiredProof;
use App\Support\SampleDeliveryProof;
use App\Support\SampleHandoverProof;
use App\Support\SampleMaterialProof;
use App\Support\SignatureStorage;
use App\Support\StockPlan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class WarehouseController extends Controller
{
    public function inventory(Request $r)
    {
        Gate::authorize('warehouse.view');
        $filters = $r->validate(['q' => 'nullable|string|max:100', 'kind' => 'nullable|in:product,material',
            'filter' => 'nullable|in:attention,empty,low,minimum,safe',
            'view' => 'nullable|in:grid,table']);
        $viewMode = $filters['view'] ?? 'grid';
        $condition = $filters['filter'] ?? null;
        $items = Item::query()
            // Hasil Custom milik satu pesanan, jadi dipantau di Barang masuk dan Barang keluar.
            ->whereIn('kind', ['product', 'material'])
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$term.'%')->orWhere('code', 'like', '%'.$term.'%')))
            ->when($filters['kind'] ?? null, fn ($q, $kind) => $q->where('kind', $kind))
            ->stockCondition($condition)
            ->when($condition === 'attention', fn ($q) => $q->orderByRaw('CASE WHEN ROUND(stock - reserved, 3) <= 0 THEN 0 ELSE 1 END'))
            ->orderByRaw('CASE WHEN photo_path IS NOT NULL AND photo_path != \'\' THEN 0 ELSE 1 END')
            ->orderBy('kind')->orderBy('name')->paginate(12)->withQueryString();
        $low = Item::where('kind', 'material')->stockCondition('attention')->count();
        $toBuy = $low ? $this->restockLines()->count() : 0;
        $purchases = MaterialPurchasePlan::forItems($items->getCollection());
        $restocks = StockPlan::forItems($items->getCollection());

        return view('warehouse.inventory', compact('items', 'low', 'toBuy', 'restocks', 'purchases', 'viewMode'));
    }

    /** Bahan di bawah minimum beserta jumlah beli sampai target, di luar yang sudah diajukan. */
    private function restockLines(): \Illuminate\Support\Collection
    {
        $items = Item::where('kind', 'material')->stockCondition('attention')->orderBy('name')->get();
        $plans = MaterialPurchasePlan::forItems($items);

        return $items->filter(fn ($item) => $plans[$item->id]['suggested'] > 0)->map(fn ($item) => [
            'item_id' => $item->id, 'supplier_id' => $item->supplier_id, 'quantity' => $plans[$item->id]['suggested'],
        ])->values();
    }

    public function item(Item $item)
    {
        Gate::authorize('warehouse.view');
        abort_if($item->kind === 'bom_template', 404);
        $movements = $item->movements()->with('creator')->latest()->paginate(15);
        $item->load('supplier');
        $plan = StockPlan::forItems(collect([$item]))->get($item->id);
        $purchasePlan = MaterialPurchasePlan::forItems(collect([$item]))->get($item->id);
        $activeRestocks = $item->kind === 'product'
            ? \App\Models\ProductionRequest::with('workOrders')
                ->where('item_id', $item->id)
                ->where('type', 'restock')
                ->latest('id')
                ->get()
                ->filter(fn ($req) => $req->remaining > 0 || $req->workOrders->contains(fn ($w) => $w->status !== 'closed'))
                ->values()
            : collect();

        return view('warehouse.item', compact('item', 'movements', 'plan', 'purchasePlan', 'activeRestocks'));
    }

    public function itemAction(Request $r, Item $item, string $action)
    {
        $r->validate(['operation_token' => 'required|uuid']);
        $service = new Warehouse($r->user());
        if ($action === 'adjust') {
            $d = $r->validate(['baseline' => 'required|numeric|decimal:0,3', 'counted' => 'required|numeric|decimal:0,3|min:0|max:10000000', 'reason' => 'required|string|min:5|max:2000']);
            $service->adjust($item, $d['baseline'], $d['counted'], $d['reason'], $r->operation_token);
        } elseif ($action === 'restock') {
            $d = $r->validate(['quantity' => 'required|integer|min:1|max:1000000', 'reason' => 'required|string|min:5|max:2000']);
            $service->restock($item, $d['quantity'], $d['reason'], $r->operation_token);
        } elseif ($action === 'limits') {
            Gate::authorize('warehouse.manage');
            $quantity = $item->kind === 'material' ? 'numeric|decimal:0,3' : 'integer';
            $d = $r->validate(['minimum' => "required|$quantity|min:0|max:10000000",
                'target' => "required|$quantity|min:0|gte:minimum|max:10000000"]);
            $service->stockLimits($item, $d['minimum'], $d['target'], $r->operation_token);

            return redirect()->route('inventory.show', $item)->with('success', 'Stok minimum dan target diperbarui.');
        } else {
            abort(404);
        }

        return back()->with('success', 'Transaksi persediaan tersimpan.');
    }

    public function tasks(Request $request)
    {
        Gate::authorize('warehouse.view');
        $filters = $request->validate([
            'group' => 'nullable|in:in,out,returns',
            'tab' => 'nullable|in:pembelian,produksi,sisa,retur,bahan,pelanggan',
            'sub' => 'nullable|in:kebutuhan,pengiriman,riwayat,aktif',
            'q' => 'nullable|string|max:100',
        ]);
        $rawGroup = $filters['group'] ?? 'in';
        $group = $rawGroup === 'returns' ? 'in' : $rawGroup;
        $validTabs = $group === 'in' ? ['pembelian', 'produksi', 'sisa', 'retur'] : ['pelanggan', 'bahan'];
        $defaultTab = $rawGroup === 'returns' ? 'retur' : ($group === 'in' ? 'produksi' : 'pelanggan');
        $tab = in_array($filters['tab'] ?? null, $validTabs, true) ? $filters['tab'] : $defaultTab;
        $validSubs = $tab === 'bahan' ? ['kebutuhan', 'pengiriman', 'riwayat'] : ['aktif', 'riwayat'];
        $defaultSub = $tab === 'bahan' ? 'kebutuhan' : 'aktif';
        $sub = in_array($filters['sub'] ?? null, $validSubs, true) ? $filters['sub'] : $defaultSub;
        if ($tab === 'retur') {
            $sub = 'riwayat';
        }

        $materials = collect();
        $outputs = collect();
        $orders = collect();
        $outboundHistory = collect();
        $materialReturns = collect();
        $purchases = collect();
        $inboundHistory = collect();
        $inboundHistoryCount = 0;
        $returnCount = 0;
        $purchasePlans = collect();
        $recentTransfers = collect();
        $workOverviews = collect();
        $activeDeliveries = collect();
        $historyDeliveries = collect();
        $legacyTransfers = collect();
        $clerks = collect();
        $defaultScheduleDate = MaterialDeliveryService::nextWorkingDay(today())->toDateString();

        if ($group === 'in') {
            $purchases = \App\Models\PurchaseOrder::with(['supplier', 'lines.item'])
                ->whereIn('status', \App\Models\PurchaseOrder::OPEN_SENT)->latest('id')->get();
            $outputs = WorkOrder::with(['stages.submissions', 'productionRequest.item', 'scheduleSlot', 'outputHandovers.receipts'])
                ->where('status', '!=', 'closed')->get()
                ->filter(fn ($w) => $w->final_passed > $w->received || $w->outputHandovers->sum('remaining') > 0);
            $materialReturns = MaterialReturn::with(['workOrder', 'creator', 'lines.requirement.item', 'lines.receipts'])
                ->whereNull('cancelled_at')->latest('id')->get()->filter(fn ($r) => $r->remaining > 0);
            $inboundHistoryCount = InboundHistory::count($tab);
            $returnCount = InboundHistory::count('retur');
            $inboundHistory = $sub === 'riwayat' ? InboundHistory::rows($tab) : collect();
        } else {
            $materials = MaterialRequirement::with(['item', 'workOrder.scheduleSlot', 'workOrder.operator', 'workOrder.productionRequest.item', 'workOrder.materials.item', 'workOrder.materialAdditions.requirement.item', 'workOrder.materialAdditions.stage', 'workOrder.materialTransfers.lines.receipts', 'additions.stage'])->awaitingIssue()->get();
            $purchasePlans = MaterialPurchasePlan::forItems($materials->pluck('item')->unique('id'));

            $scheduledByItem = MaterialDeliveryService::scheduledReservedByItem();
            $scheduledByReq = MaterialDeliveryService::scheduledByRequirement();
            $scheduledByAdd = MaterialDeliveryService::scheduledByAddition();

            $workOverviews = $materials->groupBy('work_order_id')
                ->map(fn ($groupRows) => MaterialDeliveryService::workOrderMaterialOverview(
                    $groupRows->first()->workOrder,
                    $scheduledByItem,
                    $scheduledByReq,
                    $scheduledByAdd
                ))
                // SPK yang seluruh sisanya sudah masuk jadwal dipantau di tab Terjadwal & dikirim.
                ->filter(fn ($ov) => $ov['has_unscheduled'])
                ->sortBy(fn ($ov) => $ov['deadline_date']?->timestamp ?? PHP_INT_MAX)
                ->values();

            $allDeliveries = MaterialDelivery::with([
                'assignee',
                'creator',
                'dispatcher',
                'items.workOrder.operator',
                'items.workOrder.productionRequest.item',
                'items.requirement.item',
                'transfers.workOrder.operator',
                'transfers.lines.receipts',
            ])->latest('scheduled_date')->latest('id')->get();

            $activeDeliveries = $allDeliveries
                ->filter(fn ($d) => in_array($d->status_code, ['scheduled', 'in_delivery', 'partial'], true))
                ->sortBy(fn ($d) => $d->scheduled_date->format('Y-m-d').' '.$d->scheduled_time)
                ->values();

            $historyDeliveries = $allDeliveries
                ->filter(fn ($d) => in_array($d->status_code, ['completed', 'cancelled'], true))
                ->values();

            $legacyTransfers = MaterialTransfer::with(['workOrder.operator', 'workOrder.productionRequest.item', 'issuer', 'lines.requirement.item', 'lines.receipts'])
                ->whereNull('material_delivery_id')
                ->whereNotNull('issued_at')
                ->whereNull('cancelled_at')
                ->latest('issued_at')
                ->latest('id')
                ->take(15)
                ->get();

            $clerks = User::where('role', 'clerk')->where('active', true)->orderBy('name')->get(['id', 'name']);

            $firstReady = $workOverviews->first(fn ($ov) => $ov['can_schedule_full']);
            if ($firstReady) {
                $defaultScheduleDate = $firstReady['recommended_date']->toDateString();
            }

            $orders = Order::with(OrderNextStep::RELATIONS)->where('status', 'confirmed')
                ->when($filters['q'] ?? null, fn ($query, $term) => $query->where(fn ($orders) => $orders
                    ->where('number', 'like', '%'.$term.'%')->orWhere('customer_name', 'like', '%'.$term.'%')))
                ->latest()->get()
                // Pesanan yang seluruh barangnya sudah diterima pelanggan cukup tampil di Riwayat.
                ->filter(fn ($order) => $order->lines->contains(fn ($line) => $line->quantity > $line->delivered)
                    || $order->shipments->contains(fn ($shipment) => $shipment->awaiting_receipt))
                ->sortByDesc(fn ($order) => $order->outstanding === 0 && $order->available_to_ship > 0);

            $outboundHistory = Shipment::with(['order.lines.item', 'creator', 'lines.orderLine.item'])
                ->whereNotNull('waktu_diterima')
                ->when($filters['q'] ?? null, fn ($query, $term) => $query->where(fn ($q) => $q
                    ->where('number', 'like', '%'.$term.'%')
                    ->orWhere('recipient', 'like', '%'.$term.'%')
                    ->orWhere('diterima_oleh', 'like', '%'.$term.'%')
                    ->orWhereHas('order', fn ($oq) => $oq->where('number', 'like', '%'.$term.'%')
                        ->orWhere('customer_name', 'like', '%'.$term.'%'))))
                ->latest('waktu_diterima')
                ->latest('id')
                ->get();
        }

        return view('warehouse.tasks', compact('group', 'tab', 'sub', 'materials', 'outputs', 'orders', 'outboundHistory', 'inboundHistory', 'inboundHistoryCount', 'returnCount', 'materialReturns', 'purchases', 'purchasePlans', 'recentTransfers', 'workOverviews', 'activeDeliveries', 'historyDeliveries', 'legacyTransfers', 'clerks', 'defaultScheduleDate'));
    }

    public function sampleWorkOrderProof(Request $r, WorkOrder $work)
    {
        Gate::authorize('warehouse.execute');
        abort_unless(SampleMaterialProof::enabled(), 403);
        $entries = is_array($r->query('lines')) ? $r->query('lines') : [];
        $png = SampleMaterialProof::forWorkOrderIssue($work, $entries, $r->user()->name);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="'.SampleMaterialProof::filename('issue', $work->number).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function previewWorkOrderStb(Request $r, WorkOrder $work)
    {
        Gate::authorize('warehouse.execute');
        $d = $r->validate([
            'notes' => 'nullable|string|max:2000',
            'lines' => 'nullable|array|max:30',
            'lines.*.requirement_id' => 'nullable|integer',
            'lines.*.addition_id' => 'nullable|integer',
            'lines.*.quantity' => 'nullable|numeric|decimal:0,3|min:0|max:10000000',
        ]);
        $document = (new Warehouse($r->user()))->previewWorkOrderStb($work, $d['lines'] ?? [], $d['notes'] ?? null);

        return response()->view('documents.operational', ['document' => $document, 'kind' => 'transfer'])
            ->header('Cache-Control', 'private, no-store');
    }

    public function issueWorkOrder(Request $r, WorkOrder $work)
    {
        $d = $r->validate([
            'operation_token' => 'required|uuid',
            'notes' => 'nullable|string|max:2000',
            'bukti_keluar' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'use_sample_proof' => 'nullable|boolean',
            'signature_data' => 'nullable|string|max:3000000',
            'lines' => 'required|array|min:1|max:30',
            'lines.*.requirement_id' => 'nullable|integer',
            'lines.*.addition_id' => 'nullable|integer',
            'lines.*.quantity' => 'nullable|numeric|decimal:0,3|min:0|max:10000000',
        ]);
        $useSample = $r->boolean('use_sample_proof');
        if ($useSample && ! SampleMaterialProof::enabled()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['bukti_keluar' => 'Contoh bukti hanya tersedia pada mode demo/testing.']);
        }
        RequiredProof::check($r, 'bukti_keluar', 'Lampirkan bukti pengiriman bahan.');
        $proof = $r->file('bukti_keluar');
        $path = null;
        if ($proof) {
            $path = $proof->store('stb-dispatch', 'local');
            if (! $path) {
                throw \Illuminate\Validation\ValidationException::withMessages(['bukti_keluar' => 'Bukti belum tersimpan. Unggah kembali.']);
            }
        } elseif ($useSample) {
            $path = 'stb-dispatch/'.\Illuminate\Support\Str::uuid().'.png';
            Storage::disk('local')->put($path, SampleMaterialProof::forWorkOrderIssue($work, $d['lines'], $r->user()->name));
        }
        $signaturePath = SignatureStorage::storeBase64Png($d['signature_data'] ?? null, 'signatures/stb-out');
        try {
            (new Warehouse($r->user()))->issueWorkOrderMaterials($work, $d['lines'], $d['operation_token'], [
                'bukti_keluar_path' => $path,
                'ttd_pengirim_path' => $signaturePath,
                'notes' => $d['notes'] ?? null,
            ]);
        } finally {
            if ($path && ! MaterialTransfer::where('bukti_keluar_path', $path)->exists()) {
                Storage::disk('local')->delete($path);
            }
            if ($signaturePath && ! MaterialTransfer::where('ttd_pengirim_path', $signaturePath)->exists()) {
                Storage::disk('local')->delete($signaturePath);
            }
        }

        return back()->with('success', 'Seluruh bahan terpilih diserahkan ke Produksi dalam satu surat bahan.');
    }

    public function sampleMaterialProof(Request $r, MaterialRequirement $material)
    {
        Gate::authorize('warehouse.execute');
        abort_unless(SampleMaterialProof::enabled(), 403);
        $material->loadMissing('workOrder');
        $qty = is_numeric($r->query('quantity')) && (float) $r->query('quantity') > 0
            ? (float) $r->query('quantity')
            : (float) $material->initial_remaining;
        $png = SampleMaterialProof::forMaterialIssue($material, $qty, $r->user()->name);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="'.SampleMaterialProof::filename('issue', $material->workOrder->number).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function sampleAdditionProof(Request $r, MaterialAddition $addition)
    {
        Gate::authorize('warehouse.execute');
        abort_unless(SampleMaterialProof::enabled(), 403);
        $addition->loadMissing('requirement.workOrder');
        $qty = is_numeric($r->query('quantity')) && (float) $r->query('quantity') > 0
            ? (float) $r->query('quantity')
            : (float) $addition->remaining;
        $png = SampleMaterialProof::forMaterialIssue($addition->requirement, $qty, $r->user()->name, $addition);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="'.SampleMaterialProof::filename('issue', $addition->requirement->workOrder->number).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function previewMaterialStb(Request $r, MaterialRequirement $material)
    {
        Gate::authorize('warehouse.execute');
        $d = $r->validate([
            'quantity' => 'nullable|numeric|decimal:0,3|min:0.001|max:10000000',
            'notes' => 'nullable|string|max:2000',
        ]);
        $qty = isset($d['quantity']) ? (float) $d['quantity'] : max(0.001, (float) $material->initial_remaining);
        $document = (new Warehouse($r->user()))->previewMaterialTransfer($material->workOrder, $material, $qty, null, $d['notes'] ?? null);

        return response()->view('documents.operational', ['document' => $document, 'kind' => 'transfer'])
            ->header('Cache-Control', 'private, no-store');
    }

    public function previewAdditionStb(Request $r, MaterialAddition $addition)
    {
        Gate::authorize('warehouse.execute');
        $addition->loadMissing('requirement.workOrder');
        $d = $r->validate([
            'quantity' => 'nullable|numeric|decimal:0,3|min:0.001|max:10000000',
            'notes' => 'nullable|string|max:2000',
        ]);
        $qty = isset($d['quantity']) ? (float) $d['quantity'] : max(0.001, (float) $addition->remaining);
        $document = (new Warehouse($r->user()))->previewMaterialTransfer($addition->requirement->workOrder, $addition->requirement, $qty, $addition->id, $d['notes'] ?? null);

        return response()->view('documents.operational', ['document' => $document, 'kind' => 'transfer'])
            ->header('Cache-Control', 'private, no-store');
    }

    public function issueAddition(Request $r, MaterialAddition $addition)
    {
        $d = $r->validate([
            'operation_token' => 'required|uuid',
            'quantity' => 'required|numeric|decimal:0,3|min:0.001|max:10000000',
            'notes' => 'nullable|string|max:2000',
            'bukti_keluar' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'use_sample_proof' => 'nullable|boolean',
            'signature_data' => 'nullable|string|max:3000000',
        ]);
        [$path, $signaturePath] = $this->storeMaterialDispatchEvidence($r, $addition->requirement, (float) $d['quantity'], $addition);
        try {
            (new Warehouse($r->user()))->issueAddition($addition, (float) $d['quantity'], $d['operation_token'], [
                'bukti_keluar_path' => $path,
                'ttd_pengirim_path' => $signaturePath,
                'notes' => $d['notes'] ?? null,
            ]);
        } finally {
            if ($path && ! MaterialTransfer::where('bukti_keluar_path', $path)->exists()) {
                Storage::disk('local')->delete($path);
            }
            if ($signaturePath && ! MaterialTransfer::where('ttd_pengirim_path', $signaturePath)->exists()) {
                Storage::disk('local')->delete($signaturePath);
            }
        }

        return back()->with('success', 'Penyerahan bahan tambahan tercatat.');
    }

    public function material(Request $r, MaterialRequirement $material, string $action)
    {
        $d = $r->validate([
            'operation_token' => 'required|uuid',
            'quantity' => 'required|numeric|decimal:0,3|min:0.001|max:10000000',
            'notes' => 'nullable|string|max:2000',
            'bukti_keluar' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'use_sample_proof' => 'nullable|boolean',
            'signature_data' => 'nullable|string|max:3000000',
        ]);
        $service = new Warehouse($r->user());
        if ($action === 'issue') {
            [$path, $signaturePath] = $this->storeMaterialDispatchEvidence($r, $material, (float) $d['quantity']);
            try {
                $service->issueMaterial($material, (float) $d['quantity'], $d['operation_token'], [
                    'bukti_keluar_path' => $path,
                    'ttd_pengirim_path' => $signaturePath,
                    'notes' => $d['notes'] ?? null,
                ]);
            } finally {
                if ($path && ! MaterialTransfer::where('bukti_keluar_path', $path)->exists()) {
                    Storage::disk('local')->delete($path);
                }
                if ($signaturePath && ! MaterialTransfer::where('ttd_pengirim_path', $signaturePath)->exists()) {
                    Storage::disk('local')->delete($signaturePath);
                }
            }
        } elseif ($action === 'return') {
            $r->validate(['notes' => 'required|string|min:5|max:2000']);
            $service->returnMaterial($material, $d['quantity'], $d['notes'], $d['operation_token']);
        } else {
            abort(404);
        }

        return back()->with('success', 'Pergerakan bahan dikonfirmasi.');
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function storeMaterialDispatchEvidence(Request $r, MaterialRequirement $material, float $quantity, ?MaterialAddition $addition = null): array
    {
        $useSample = $r->boolean('use_sample_proof');
        if ($useSample && ! SampleMaterialProof::enabled()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['bukti_keluar' => 'Contoh bukti hanya tersedia pada mode demo/testing.']);
        }
        RequiredProof::check($r, 'bukti_keluar', 'Lampirkan bukti pengiriman bahan.');
        $proof = $r->file('bukti_keluar');
        $path = null;
        if ($proof) {
            $path = $proof->store('stb-dispatch', 'local');
            if (! $path) {
                throw \Illuminate\Validation\ValidationException::withMessages(['bukti_keluar' => 'Bukti belum tersimpan. Unggah kembali.']);
            }
        } elseif ($useSample) {
            $path = 'stb-dispatch/'.\Illuminate\Support\Str::uuid().'.png';
            Storage::disk('local')->put($path, SampleMaterialProof::forMaterialIssue($material, $quantity, $r->user()->name, $addition));
        }
        $signaturePath = SignatureStorage::storeBase64Png($r->input('signature_data'), 'signatures/stb-out');

        return [$path, $signaturePath];
    }

    public function sampleOutputProof(Request $r, WorkOrder $work)
    {
        Gate::authorize('warehouse.execute');
        abort_unless(SampleHandoverProof::enabled(), 403);
        $work->load(['productionRequest.item', 'stages.submissions', 'outputHandovers.receipts', 'outputHandovers.creator']);
        $latestPendingSth = $work->outputHandovers->first(fn ($h) => $h->remaining > 0) ?? $work->outputHandovers->last();
        $quantity = max(0, (int) $r->query('quantity', 0));
        $notes = (string) $r->query('notes', '');
        $png = SampleHandoverProof::forWarehouseReceipt($work, $quantity, $notes, $r->user()->name, $latestPendingSth);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="'.SampleHandoverProof::filename('receipt', $work).'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function output(Request $r, WorkOrder $work)
    {
        $useSample = $r->boolean('use_sample_proof');
        if ($useSample && ! SampleHandoverProof::enabled()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'bukti_terima' => 'Contoh bukti terima hanya tersedia pada mode demo atau pengujian.',
            ]);
        }
        $d = $r->validate([
            'operation_token' => 'required|uuid',
            'quantity' => 'required|integer|min:1|max:1000000',
            'notes' => 'nullable|string|max:2000',
            'signature_data' => 'nullable|string|max:3000000',
            'bukti_terima' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'use_sample_proof' => 'nullable|boolean',
        ]);
        RequiredProof::check($r, 'bukti_terima', 'Lampirkan bukti penerimaan.');
        $d['notes'] = trim((string) ($d['notes'] ?? '')) ?: 'Diterima tanpa catatan.';
        $signaturePath = SignatureStorage::storeBase64Png($d['signature_data'] ?? null, 'signatures/sth-in');
        $proofPath = null;
        if ($r->hasFile('bukti_terima')) {
            $proofPath = $r->file('bukti_terima')->store('sth-receipts', 'local');
            if (! $proofPath) {
                if ($signaturePath) {
                    Storage::disk('local')->delete($signaturePath);
                }
                throw \Illuminate\Validation\ValidationException::withMessages(['bukti_terima' => 'Bukti penerimaan gagal disimpan. Unggah kembali.']);
            }
        } elseif ($useSample) {
            $work->loadMissing(['outputHandovers.receipts', 'outputHandovers.creator']);
            $latestPendingSth = $work->outputHandovers->first(fn ($h) => $h->remaining > 0) ?? $work->outputHandovers->last();
            $proofPath = 'sth-receipts/contoh-terima-'.$work->id.'-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6)).'.png';
            Storage::disk('local')->put($proofPath, SampleHandoverProof::forWarehouseReceipt($work, (int) $d['quantity'], (string) $d['notes'], $r->user()->name, $latestPendingSth));
        }
        try {
            (new Warehouse($r->user()))->receiveOutput(
                $work,
                $d['quantity'],
                $d['notes'],
                $d['operation_token'],
                ['ttd_penerima_path' => $signaturePath, 'bukti_terima_path' => $proofPath]
            );
        } finally {
            if ($signaturePath && ! OutputReceipt::where('ttd_penerima_path', $signaturePath)->exists()) {
                Storage::disk('local')->delete($signaturePath);
            }
            if ($proofPath && ! OutputReceipt::where('bukti_terima_path', $proofPath)->exists()) {
                Storage::disk('local')->delete($proofPath);
            }
        }

        $order = $work->productionRequest->type === 'custom' ? $work->productionRequest->orderLine?->order?->fresh() : null;
        if (! $order) {
            return back()->with('success', 'Hasil produksi diterima dan masuk stok siap jual.');
        }
        $next = OrderNextStep::for($order);

        return back()->with('success', 'Hasil produksi diterima. Pesanan '.$order->number.': '.$next['title'].($next['owner'] ? ' (menunggu '.$next['owner'].').' : '.'));
    }

    public function sampleDispatchProof(Request $r, Order $order)
    {
        Gate::authorize('sales.ship');
        abort_unless(SampleDeliveryProof::enabled(), 403);

        $order->load(['lines.reservation', 'lines.item']);
        $recipient = trim((string) $r->query('recipient', $order->customer_name)) ?: $order->customer_name;
        $courier = trim((string) $r->query('courier', '')) ?: null;
        $requestedLines = $r->query('lines');
        $lines = [];
        if (is_array($requestedLines)) {
            foreach ($requestedLines as $row) {
                $lineId = (int) ($row['line_id'] ?? 0);
                $qty = (int) ($row['quantity'] ?? 0);
                $line = $order->lines->firstWhere('id', $lineId);
                if ($line && $qty > 0) {
                    $lines[] = [
                        'name' => $line->name,
                        'detail' => SampleDeliveryProof::formatLineDetail($order, $line),
                        'qty' => $qty,
                        'unit' => $line->item?->unit ?: 'pcs',
                    ];
                }
            }
        }
        if (empty($lines)) {
            $lines = $order->lines->map(fn ($line) => [
                'name' => $line->name,
                'detail' => SampleDeliveryProof::formatLineDetail($order, $line),
                'qty' => max(0, min($line->quantity - $line->delivered, $line->reservation?->quantity ?? 0)),
                'unit' => $line->item?->unit ?: 'pcs',
            ])->filter(fn ($row) => $row['qty'] > 0)->values()->all();
        }
        if (empty($lines)) {
            $lines = $order->lines->map(fn ($line) => [
                'name' => $line->name,
                'detail' => SampleDeliveryProof::formatLineDetail($order, $line),
                'qty' => (int) $line->quantity,
                'unit' => $line->item?->unit ?: 'pcs',
            ])->all();
        }
        $png = SampleDeliveryProof::forOrderDispatch($order, $recipient, $courier, $lines, $r->user()->name);
        $kind = $order->delivery_method === 'delivery' ? 'courier' : 'pickup';

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="'.SampleDeliveryProof::filename($kind, $order->number).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function ship(Request $r, Order $order)
    {
        Gate::authorize('sales.ship');
        $d = $this->shipmentData($r, $order);
        $useSample = $r->boolean('use_sample_proof');
        if ($useSample && ! SampleDeliveryProof::enabled()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['bukti_keluar' => 'Contoh bukti hanya tersedia pada mode demo/testing.']);
        }
        $proof = $r->file('bukti_keluar');
        $path = null;
        if ($proof) {
            $path = $proof->store('warehouse-dispatch', 'local');
            if (! $path) {
                throw \Illuminate\Validation\ValidationException::withMessages(['bukti_keluar' => 'Bukti belum tersimpan. Unggah kembali.']);
            }
        } elseif ($useSample) {
            $order->load('lines.item');
            $lines = collect($d['lines'])->filter(fn ($row) => (int) $row['quantity'] > 0)->map(function ($row) use ($order) {
                $line = $order->lines->firstWhere('id', (int) $row['line_id']);

                return [
                    'name' => $line?->name ?? 'Produk',
                    'detail' => SampleDeliveryProof::formatLineDetail($order, $line),
                    'qty' => (int) $row['quantity'],
                    'unit' => $line?->item?->unit ?: 'pcs',
                ];
            })->values()->all();
            $path = 'warehouse-dispatch/'.\Illuminate\Support\Str::uuid().'.png';
            Storage::disk('local')->put($path, SampleDeliveryProof::forOrderDispatch($order, $d['recipient'], $d['nama_kurir'] ?? null, $lines, $r->user()->name));
        }
        $signaturePath = null;
        try {
            $signaturePath = SignatureStorage::storeBase64Png($d['signature_data'] ?? null, 'signatures/sj-out');
            (new Warehouse($r->user()))->ship(
                $order,
                $d + ['bukti_keluar_path' => $path, 'ttd_gudang_path' => $signaturePath],
                $d['operation_token']
            );
        } finally {
            if ($path && ! Shipment::where('bukti_keluar_path', $path)->exists()) {
                Storage::disk('local')->delete($path);
            }
            if ($signaturePath && ! Shipment::where('ttd_gudang_path', $signaturePath)->exists()) {
                Storage::disk('local')->delete($signaturePath);
            }
        }

        return back()->with('success', $order->delivery_method === 'pickup' ? 'Penyerahan dikonfirmasi oleh Petugas Gudang. Surat jalan tersedia pada detail pesanan.'
            : 'Barang keluar tercatat. Status berubah menjadi Dikirim.');
    }

    public function previewShipment(Request $r, Order $order)
    {
        Gate::authorize('sales.ship');
        $data = $this->shipmentData($r, $order, true);
        $document = (new Warehouse($r->user()))->previewShipment($order, $data, $data['operation_token']);

        return response()->view('documents.show', ['document' => $document, 'kind' => 'delivery'])
            ->header('Cache-Control', 'private, no-store');
    }

    public function dispatchProof(Shipment $shipment)
    {
        $disk = Storage::disk('local');
        abort_unless($shipment->bukti_keluar_path && $disk->exists($shipment->bukti_keluar_path), 404);

        return $disk->download($shipment->bukti_keluar_path);
    }

    private function shipmentData(Request $r, ?Order $order = null, bool $isPreview = false): array
    {
        $courierRule = ! $isPreview && $order?->delivery_method === 'delivery' ? 'required|string|max:150' : 'nullable|string|max:150';

        return $r->validate([
            'operation_token' => 'required|uuid',
            'recipient' => 'required|string|max:150',
            'reference' => 'nullable|string|max:150',
            'nama_kurir' => $courierRule,
            'bukti_keluar' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'use_sample_proof' => 'nullable|boolean',
            'signature_data' => 'nullable|string|max:3000000',
            'nama_ekspedisi' => 'nullable|string|max:150',
            'notes' => 'nullable|string|max:2000',
            'lines' => 'required|array|min:1|max:20',
            'lines.*.line_id' => 'required|integer|distinct',
            'lines.*.quantity' => 'required|integer|min:0|max:1000000',
        ], [
            'nama_kurir.required' => 'Isi nama kurir sebelum barang dikirim oleh perusahaan.',
        ]);
    }

    public function customerReturn(Request $r, ShipmentLine $line)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'quantity' => 'required|integer|min:1|max:1000000', 'accepted' => 'required|integer|min:0|max:1000000', 'reason' => 'required|string|min:5|max:2000']);
        (new Warehouse($r->user()))->returnCustomer($line, $d['quantity'], $d['accepted'], $d['reason'], $d['operation_token']);

        return back()->with('success', 'Retur dan hasil pemeriksaan tersimpan. Barang gagal tidak masuk stok layak.');
    }

    public function purchases(Request $r)
    {
        Gate::authorize('purchase.view');
        $purchases = PurchaseOrder::with(['supplier', 'lines.item', 'workOrder.scheduleSlot', 'workOrder.productionRequest.item'])->when($r->filled('q'), fn ($q) => $q->where('number', 'like', '%'.$r->q.'%'))
            ->when($r->user()->cannot('purchase.financial'), fn ($q) => $q->released())
            ->when($r->status === 'requested', fn ($q) => $q->awaitingApproval())
            ->when($r->status !== 'requested' && is_string($r->status) && isset(PurchaseOrder::STATUSES[$r->status]), fn ($q) => $q->where('status', $r->status))
            ->latest()->paginate(10)->withQueryString();

        return view('warehouse.purchases', compact('purchases'));
    }

    public function createPurchase(Request $r)
    {
        Gate::authorize('purchase.request');

        $selected = $r->validate(['item_id' => ['nullable', 'integer', Rule::exists('barang', 'id')->where('kind', 'material')],
            'work_order_id' => 'nullable|integer|exists:spk_produksi,id', 'quantity' => 'nullable|numeric|decimal:0,3|min:0.001|max:10000000',
            'recommendation' => 'nullable|boolean', 'restock' => 'nullable|boolean']);
        $materials = Item::where('kind', 'material')->orderBy('name')->get();
        $material = $materials->find($selected['item_id'] ?? 0);
        $recommendation = ! empty($selected['recommendation']) && $material
            ? MaterialPurchasePlan::forItems(collect([$material]))->get($material->id) : null;
        $work = $selected['work_order_id'] ?? ($recommendation['work'] ?? null)?->id;
        $quantity = $recommendation ? ($recommendation['suggested'] ?: null) : ($selected['quantity'] ?? null);
        // Satu pengajuan memuat paling banyak 20 bahan.
        $restock = ! empty($selected['restock']) ? $this->restockLines()->take(20) : collect();
        $lines = $restock->isNotEmpty() ? $restock->all() : [['item_id' => $material?->id, 'quantity' => $quantity]];
        // Harga diisi dari pembelian terakhir bila pernah ada.
        $prices = PurchaseLine::whereIn('item_id', array_filter(array_column($lines, 'item_id')))->orderBy('id')->pluck('unit_price', 'item_id');
        $lines = array_map(fn ($line) => $line + ['unit_price' => $prices[$line['item_id']] ?? null], $lines);
        $suppliers = $restock->pluck('supplier_id')->unique();

        return view('warehouse.purchase-create', [
            'suppliers' => Supplier::orderBy('name')->get(),
            'materials' => $materials,
            'material' => $material,
            'recommendation' => $recommendation,
            'work' => $work,
            'lines' => $lines,
            'restockAll' => $restock->isNotEmpty(),
            'supplierId' => $suppliers->count() === 1 ? $suppliers->first() : $material?->supplier_id,
        ]);
    }

    public function storePurchase(Request $r)
    {
        $d = $r->validate([
            'operation_token' => 'required|uuid',
            'supplier_id' => 'required|exists:pemasok,id',
            'work_order_id' => 'nullable|exists:spk_produksi,id',
            'recommendation_item_id' => 'nullable|integer|exists:barang,id',
            'supply_override' => 'nullable|string|min:10|max:2000',
            'expected_date' => 'required|date|after_or_equal:today',
            'reason' => 'nullable|string|max:2000',
            'channel' => 'required|in:WhatsApp,Email,Tatap muka',
            'lines' => 'required|array|min:1|max:20',
            'lines.*.item_id' => 'required|distinct|exists:barang,id',
            'lines.*.quantity' => 'required|numeric|decimal:0,3|min:0.001|max:10000000',
            'lines.*.unit_price' => 'required|integer|min:1|max:100000000',
        ]);

        $note = trim((string) ($d['reason'] ?? ''));
        if (empty($d['supply_override']) && mb_strlen($note) >= 10) {
            $d['supply_override'] = $note;
        }
        if ($note === '') {
            $recItem = ! empty($d['recommendation_item_id']) ? Item::find($d['recommendation_item_id']) : null;
            $plan = $recItem ? MaterialPurchasePlan::forItems(collect([$recItem]))->get($recItem->id) : null;
            $d['reason'] = ($plan['shortage'] ?? 0) > 0
                ? 'Kekurangan bahan untuk kebutuhan produksi'
                : ($plan ? 'Proyeksi stok bahan di bawah minimum' : 'Pembelian persediaan bahan baku');
        }
        $id = (new Warehouse($r->user()))->purchase($d, $d['operation_token']);

        return redirect()->route('purchases.show', $id)->with('success', 'Permintaan barang tersimpan dan masuk antrean pemeriksaan.');
    }

    public function purchase(PurchaseOrder $purchase)
    {
        Gate::authorize('purchase.read', $purchase);
        $purchase->load(['supplier', 'lines.item', 'lines.receipts.receiver', 'workOrder']);
        $relatedWorks = collect();
        if (! $purchase->workOrder) {
            $matIds = $purchase->lines->pluck('item_id')->filter()->values();
            if ($matIds->isNotEmpty()) {
                $relatedWorks = \App\Models\MaterialRequirement::with('workOrder')
                    ->whereIn('item_id', $matIds)
                    ->awaitingIssue()
                    ->get()
                    ->pluck('workOrder')
                    ->filter()
                    ->unique('id')
                    ->sortBy('due_date')
                    ->values();
            }
        }
        $events = AuditEvent::with('user')->where('subject_type', 'purchase')->where('subject_id', $purchase->id)->latest()->get();

        return view('warehouse.purchase-show', compact('purchase', 'relatedWorks', 'events'));
    }

    public function purchaseAction(Request $r, PurchaseOrder $purchase, string $action)
    {
        Gate::authorize('purchase.read', $purchase);
        $service = new Warehouse($r->user());
        if ($action === 'review') {
            Gate::authorize('purchase.approve');
            $d = $r->validate(['operation_token' => 'required|uuid', 'decision' => 'required|in:accept,reject', 'reason' => 'required|string|min:5|max:2000']);
            $service->reviewPurchase($purchase, $d['decision'] === 'accept', $d['reason'], $d['operation_token']);
        } elseif ($action === 'contact') {
            Gate::authorize('purchase.communicate');
            $d = $r->validate(['operation_token' => 'required|uuid', 'intent' => 'required|in:note,dispatch',
                'channel' => 'nullable|in:WhatsApp,Email,Telepon,Tatap muka', 'contact' => 'nullable|string|max:150',
                'notes' => 'nullable|required_if:intent,note|string|min:5|max:2000']);
            $service->contactSupplier($purchase, $d, $d['intent'] === 'dispatch', $d['operation_token']);
        } elseif ($action === 'close') {
            Gate::authorize('warehouse.manage');
            $d = $r->validate(['operation_token' => 'required|uuid', 'reason' => 'required|string|min:5|max:2000']);
            $service->closePurchase($purchase, $d['reason'], $r->operation_token);
        } else {
            abort(404);
        }

        return back()->with('success', 'Status PO diperbarui.');
    }

    public function receivePurchase(Request $r, PurchaseLine $line)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'accepted' => 'required|numeric|decimal:0,3|min:0|max:10000000',
            'rejected' => 'required|numeric|decimal:0,3|min:0|max:10000000', 'reference' => 'nullable|string|max:150', 'notes' => 'nullable|string|max:2000',
            'rejection_reason' => [Rule::requiredIf((float) $r->input('rejected') > 0), 'nullable', 'string', 'min:5', 'max:2000'],
            'proof' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120', 'use_sample_proof' => 'nullable|boolean']);
        RequiredProof::check($r, 'proof', 'Lampirkan surat jalan atau bukti terima dari supplier.');
        if ($r->boolean('use_sample_proof')) {
            if (! SampleHandoverProof::enabled()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['proof' => 'Contoh bukti hanya tersedia pada mode demo/testing.']);
            }
            $proof = 'supplier-receipts/'.\Illuminate\Support\Str::uuid().'.png';
            Storage::disk('local')->put($proof, SampleHandoverProof::forPurchaseReceipt($line, (float) $d['accepted'], (float) $d['rejected'], $r->user()->name));
        } else {
            $proof = $r->file('proof')->store('supplier-receipts', 'local');
            if (! $proof) {
                return back()->withInput()->withErrors(['proof' => 'Bukti penerimaan gagal disimpan. Coba unggah kembali.']);
            }
        }
        try {
            (new Warehouse($r->user()))->receivePurchase($line, $d + ['proof_path' => $proof], $d['operation_token']);
        } finally {
            if ($proof && ! PurchaseReceipt::where('proof_path', $proof)->exists()) {
                Storage::disk('local')->delete($proof);
            }
        }

        return back()->with('success', 'Penerimaan tersimpan. Hanya bahan lolos yang menambah stok.');
    }

    public function samplePurchaseProof(Request $r, PurchaseLine $line)
    {
        Gate::authorize('warehouse.execute');
        abort_unless(SampleHandoverProof::enabled(), 403);
        $png = SampleHandoverProof::forPurchaseReceipt($line, max(0, $r->float('accepted')), max(0, $r->float('rejected')), $r->user()->name);

        return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store']);
    }

    public function receiptProof(Request $r, PurchaseReceipt $receipt)
    {
        Gate::authorize('purchase.read', $receipt->purchaseLine->purchaseOrder);
        abort_unless($receipt->proof_path && Storage::disk('local')->exists($receipt->proof_path), 404);

        $name = $receipt->number.'.'.pathinfo($receipt->proof_path, PATHINFO_EXTENSION);

        return $r->boolean('preview')
            ? Storage::disk('local')->response($receipt->proof_path, $name, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'])
            : Storage::disk('local')->download($receipt->proof_path, $name);
    }

    public function supplierReturn(Request $r, PurchaseReceipt $receipt)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'quantity' => 'required|numeric|decimal:0,3|min:0.001|max:10000000', 'reason' => 'required|string|min:5|max:2000']);
        (new Warehouse($r->user()))->returnSupplier($receipt, $d['quantity'], $d['reason'], $d['operation_token']);

        return back()->with('success', 'Retur supplier tercatat. Kewajiban penggantian tetap terbuka.');
    }
}

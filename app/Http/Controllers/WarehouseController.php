<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\Item;
use App\Models\MaterialAddition;
use App\Models\MaterialRequirement;
use App\Models\Order;
use App\Models\PurchaseLine;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReceipt;
use App\Models\ShipmentLine;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Models\WorkOrder;
use App\Services\Warehouse;
use App\Services\MaterialHandover;
use App\Services\WorkHandover;
use App\Support\MaterialPurchasePlan;
use App\Support\MaterialAvailability;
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
        $filters = $r->validate(['q' => 'nullable|string|max:100', 'kind' => 'nullable|in:product,material,custom',
            'filter' => 'nullable|in:attention,empty,low,minimum,safe']);
        $condition = $filters['filter'] ?? null;
        $items = Item::query()->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$term.'%')->orWhere('code', 'like', '%'.$term.'%')))
            ->when($filters['kind'] ?? null, fn ($q, $kind) => $q->where('kind', $kind))
            ->stockCondition($condition)
            ->when($condition === 'attention', fn ($q) => $q->orderByRaw('CASE WHEN ROUND(stock - reserved, 3) <= 0 THEN 0 ELSE 1 END'))
            ->orderBy('kind')->orderBy('name')->paginate(12)->withQueryString();
        $low = Item::where('kind', 'material')->stockCondition('attention')->count();
        $purchases = MaterialPurchasePlan::forItems($items->getCollection());
        $restocks = StockPlan::forItems($items->getCollection());

        return view('warehouse.inventory', compact('items', 'low', 'restocks', 'purchases'));
    }

    public function item(Item $item)
    {
        Gate::authorize('warehouse.view');
        $movements = $item->movements()->with('creator')->latest()->paginate(15);
        $item->load('supplier');
        $plan = StockPlan::forItems(collect([$item]))->get($item->id);
        $purchasePlan = MaterialPurchasePlan::forItems(collect([$item]))->get($item->id);

        return view('warehouse.item', compact('item', 'movements', 'plan', 'purchasePlan'));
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
        Gate::authorize('warehouse.execute');
        $filters = $request->validate(['group' => 'nullable|in:in,out,returns', 'q' => 'nullable|string|max:100']);
        $group = $filters['group'] ?? 'in';
        $materials = collect();
        $outputs = collect();
        $orders = collect();
        $returns = collect();
        $purchasePlans = collect();
        $materialBalances = collect();
        if ($group === 'in') {
            $outputs = WorkOrder::with(['stages.submissions', 'productionRequest.item'])->where('status', '!=', 'closed')->get()->filter(fn ($w) => $w->final_passed > $w->received);
            $returns = MaterialRequirement::with(['item', 'workOrder'])->whereHas('workOrder', fn ($q) => $q->where('status', '!=', 'closed')->where('received', '>', 0))->get()
                ->filter(fn ($material) => $material->unreconciled > 0);
        } elseif ($group === 'out') {
            $materials = MaterialRequirement::with(['item', 'workOrder', 'additions.stage'])->awaitingIssue()->get();
            $purchasePlans = MaterialPurchasePlan::forItems($materials->pluck('item')->unique('id'));
            $requirements = $materials->groupBy('item_id');
            $materialBalances = $materials->mapWithKeys(fn ($row) => [
                $row->id => MaterialAvailability::balance($row->item, $requirements->get($row->item_id), $row->work_order_id),
            ]);
            $orders = Order::with(['customer', 'lines.reservation', 'payments', 'shipments'])->where('status', 'confirmed')
                ->when($filters['q'] ?? null, fn ($query, $term) => $query->where(fn ($orders) => $orders
                    ->where('number', 'like', '%'.$term.'%')->orWhere('customer_name', 'like', '%'.$term.'%')
                    ->orWhere(fn ($legacy) => $legacy->whereRaw("COALESCE(TRIM(customer_name), '') = ''")
                        ->whereHas('customer', fn ($customer) => $customer->where('name', 'like', '%'.$term.'%')))
                    ->orWhereHas('pickupAuthorizations', fn ($authorization) => $authorization->where('number', $term))))
                ->latest()->get()
                ->sortByDesc(fn ($order) => $order->outstanding === 0 && $order->available_to_ship > 0);
        } else {
            $orders = Order::with(['customer', 'shipments.lines'])->whereHas('shipments')->latest()->paginate(10)->withQueryString();
        }

        return view('warehouse.tasks', compact('group', 'materials', 'outputs', 'orders', 'returns', 'purchasePlans', 'materialBalances'));
    }

    public function issueAddition(Request $r, MaterialAddition $addition)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'quantity' => 'required|numeric|decimal:0,3|min:0.001|max:10000000']);
        if ($addition->requirement->workOrder->two_party_handover) {
            $work = $addition->requirement->workOrder;
            $id = (new WorkHandover($r->user()))->prepare($work, 'addition', $addition->id, (float) $d['quantity'], $d['operation_token']);

            return redirect(route('production.show', $work).'#serah-terima-'.$id);
        }
        if ($addition->requirement->workOrder->requires_material_receipt) {
            $id = (new MaterialHandover($r->user()))->prepare($addition->requirement, (float) $d['quantity'],
                'Persiapan bahan tambahan dari daftar Barang keluar.', $d['operation_token'], $addition);

            return redirect()->route('transfers.show', $id)->with('success', 'Bahan tambahan disiapkan. Catat pengeluaran saat bahan benar-benar keluar.');
        }
        (new Warehouse($r->user()))->issueAddition($addition, $d['quantity'], $d['operation_token']);

        return back()->with('success', 'Penyerahan bahan tambahan tercatat.');
    }

    public function material(Request $r, MaterialRequirement $material, string $action)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'quantity' => 'required|numeric|decimal:0,3|min:0.001|max:10000000', 'notes' => 'nullable|string|max:2000']);
        $service = new Warehouse($r->user());
        if ($action === 'issue') {
            if ($material->workOrder->two_party_handover) {
                $work = $material->workOrder;
                $id = (new WorkHandover($r->user()))->prepare($work, 'initial', $material->id, (float) $d['quantity'], $d['operation_token']);

                return redirect(route('production.show', $work).'#serah-terima-'.$id);
            }
            if ($material->workOrder->requires_material_receipt) {
                $id = (new MaterialHandover($r->user()))->prepare($material, (float) $d['quantity'],
                    $d['notes'] ?? 'Persiapan bahan awal dari daftar Barang keluar.', $d['operation_token']);

                return redirect()->route('transfers.show', $id)->with('success', 'Dokumen persiapan bahan dibuat.');
            }
            $service->issueMaterial($material, $d['quantity'], $d['operation_token']);
        } elseif ($action === 'return') {
            $r->validate(['notes' => 'required|string|min:5|max:2000']);
            $service->returnMaterial($material, $d['quantity'], $d['notes'], $d['operation_token']);
        } else {
            abort(404);
        }

        return back()->with('success', 'Pergerakan bahan dikonfirmasi.');
    }

    public function output(Request $r, WorkOrder $work)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'quantity' => 'required|integer|min:1|max:1000000', 'notes' => 'required|string|min:5|max:2000']);
        (new Warehouse($r->user()))->receiveOutput($work, $d['quantity'], $d['notes'], $d['operation_token']);

        return back()->with('success', 'Hasil produksi diterima. Stok dan alokasi diperbarui.');
    }

    public function ship(Request $r, Order $order)
    {
        $d = $this->shipmentData($r);
        $proof = $r->file('bukti_keluar');
        $path = $proof?->store('warehouse-dispatch', 'local');
        if ($proof && ! $path) {
            throw \Illuminate\Validation\ValidationException::withMessages(['bukti_keluar' => 'Bukti belum tersimpan. Unggah kembali.']);
        }
        try {
            (new Warehouse($r->user()))->ship($order, $d + ['bukti_keluar_path' => $path], $d['operation_token']);
        } finally {
            if ($path && ! Shipment::where('bukti_keluar_path', $path)->exists()) {
                Storage::disk('local')->delete($path);
            }
        }

        return back()->with('success', $order->delivery_method === 'pickup' ? 'Penyerahan dikonfirmasi oleh Gudang. Surat jalan tersedia pada detail pesanan.'
            : 'Pengiriman tercatat. Penjualan akan mencatat penerimaan pelanggan.');
    }

    public function previewShipment(Request $r, Order $order)
    {
        $data = $this->shipmentData($r);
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

    private function shipmentData(Request $r): array
    {
        return $r->validate(['operation_token' => 'required|uuid', 'recipient' => 'nullable|string|max:150', 'pickup_delegate' => 'nullable|boolean',
            'alternate_recipient' => 'nullable|required_if:pickup_delegate,1|string|max:150', 'reference' => 'nullable|string|max:150',
            'nama_kurir' => 'nullable|string|max:150', 'bukti_keluar' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'nama_ekspedisi' => 'nullable|string|max:150', 'notes' => 'nullable|string|max:2000', 'lines' => 'required|array|min:1|max:20', 'lines.*.line_id' => 'required|integer|distinct',
            'lines.*.quantity' => 'required|integer|min:0|max:1000000']);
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
        $purchases = PurchaseOrder::with(['supplier', 'lines.item'])->when($r->filled('q'), fn ($q) => $q->where('number', 'like', '%'.$r->q.'%'))
            ->when($r->user()->cannot('purchase.financial'), fn ($q) => $q->released())
            ->when($r->status === 'requested', fn ($q) => $q->awaitingApproval())
            ->when($r->status !== 'requested' && is_string($r->status) && isset(PurchaseOrder::STATUSES[$r->status]), fn ($q) => $q->where('status', $r->status))
            ->latest()->paginate(10)->withQueryString();

        return view('warehouse.purchases', compact('purchases'));
    }

    public function createPurchase(Request $r)
    {
        Gate::authorize('purchase.request');

        $selected = $r->validate(['item_id' => ['nullable', 'integer', Rule::exists('items', 'id')->where('kind', 'material')],
            'work_order_id' => 'nullable|integer|exists:work_orders,id', 'quantity' => 'nullable|numeric|decimal:0,3|min:0.001|max:10000000',
            'recommendation' => 'nullable|boolean']);
        $materials = Item::where('kind', 'material')->orderBy('name')->get();
        $material = $materials->find($selected['item_id'] ?? 0);
        $recommendation = ! empty($selected['recommendation']) && $material
            ? MaterialPurchasePlan::forItems(collect([$material]))->get($material->id) : null;
        $work = $selected['work_order_id'] ?? ($recommendation['work'] ?? null)?->id;
        $quantity = $recommendation ? ($recommendation['suggested'] ?: null) : ($selected['quantity'] ?? null);
        $reason = $work || ($recommendation['shortage'] ?? 0) > 0
            ? 'Kekurangan bahan untuk SPK'
            : ($recommendation ? 'Proyeksi stok bahan di bawah minimum' : '');

        return view('warehouse.purchase-create', ['suppliers' => Supplier::orderBy('name')->get(), 'materials' => $materials,
            'works' => WorkOrder::where('status', '!=', 'closed')->get(), 'material' => $material,
            'recommendation' => $recommendation, 'work' => $work, 'quantity' => $quantity, 'reason' => $reason]);
    }

    public function storePurchase(Request $r)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'supplier_id' => 'required|exists:suppliers,id', 'work_order_id' => 'nullable|exists:work_orders,id',
            'recommendation_item_id' => 'nullable|integer|exists:items,id', 'supply_override' => 'nullable|string|min:10|max:2000',
            'expected_date' => 'required|date|after_or_equal:today', 'reason' => 'required|string|min:5|max:2000', 'channel' => 'required|in:WhatsApp,Email,Tatap muka',
            'lines' => 'required|array|min:1|max:20', 'lines.*.item_id' => 'required|distinct|exists:items,id',
            'lines.*.quantity' => 'required|numeric|decimal:0,3|min:0.001|max:10000000', 'lines.*.unit_price' => 'required|integer|min:1|max:100000000']);
        $id = (new Warehouse($r->user()))->purchase($d, $d['operation_token']);

        return redirect()->route('purchases.show', $id)->with('success', 'Permintaan barang tersimpan dan masuk antrean pemeriksaan.');
    }

    public function purchase(PurchaseOrder $purchase)
    {
        Gate::authorize('purchase.read', $purchase);
        $purchase->load(['supplier', 'lines.item', 'lines.receipts', 'workOrder']);
        $events = AuditEvent::with('user')->where('subject_type', 'purchase')->where('subject_id', $purchase->id)->latest()->get();

        return view('warehouse.purchase-show', compact('purchase', 'events'));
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
            'proof' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120']);
        $proof = $r->file('proof')?->store('supplier-receipts', 'local');
        if ($r->hasFile('proof') && ! $proof) {
            return back()->withInput()->withErrors(['proof' => 'Bukti penerimaan gagal disimpan. Coba unggah kembali.']);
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

    public function receiptProof(PurchaseReceipt $receipt)
    {
        Gate::authorize('purchase.read', $receipt->purchaseLine->purchaseOrder);
        abort_unless($receipt->proof_path && Storage::disk('local')->exists($receipt->proof_path), 404);

        return Storage::disk('local')->download($receipt->proof_path, $receipt->number.'.'.pathinfo($receipt->proof_path, PATHINFO_EXTENSION));
    }

    public function supplierReturn(Request $r, PurchaseReceipt $receipt)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'quantity' => 'required|numeric|decimal:0,3|min:0.001|max:10000000', 'reason' => 'required|string|min:5|max:2000']);
        (new Warehouse($r->user()))->returnSupplier($receipt, $d['quantity'], $d['reason'], $d['operation_token']);

        return back()->with('success', 'Retur supplier tercatat. Kewajiban penggantian tetap terbuka.');
    }
}

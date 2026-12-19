<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\Item;
use App\Models\MaterialRequirement;
use App\Models\Order;
use App\Models\ProductionRequest;
use App\Models\PurchaseLine;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReceipt;
use App\Models\ShipmentLine;
use App\Models\Supplier;
use App\Models\WorkOrder;
use App\Services\Warehouse;
use App\Support\StockPlan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WarehouseController extends Controller
{
    public function inventory(Request $r)
    {
        Gate::authorize('warehouse.view');
        $items = Item::with('supplier')->when($r->filled('q'), fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$r->q.'%')->orWhere('code', 'like', '%'.$r->q.'%')))
            ->when(in_array($r->kind, ['product', 'material', 'custom']), fn ($q) => $q->where('kind', $r->kind))
            ->when($r->filter === 'low', fn ($q) => $q->whereRaw('stock - reserved < minimum'))
            ->orderBy('kind')->orderBy('name')->paginate(12)->withQueryString();
        $low = Item::where('kind', '!=', 'custom')->whereRaw('stock - reserved < minimum')->count();
        $restocks = ProductionRequest::with('workOrders')->where('type', 'restock')->get()->groupBy('item_id');
        $incoming = PurchaseLine::whereHas('purchaseOrder', fn ($q) => $q->whereIn('status', ['ordered', 'partial']))->get()->groupBy('item_id');

        return view('warehouse.inventory', compact('items', 'low', 'restocks', 'incoming'));
    }

    public function item(Item $item)
    {
        Gate::authorize('warehouse.view');
        $movements = $item->movements()->with('creator')->latest()->paginate(15);
        $plan = StockPlan::for($item);

        return view('warehouse.item', compact('item', 'movements', 'plan'));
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
        } else {
            abort(404);
        }

        return back()->with('success', 'Transaksi persediaan tersimpan.');
    }

    public function tasks(Request $request)
    {
        Gate::authorize('warehouse.execute');
        $group = $request->validate(['group' => 'nullable|in:in,out,returns'])['group'] ?? 'in';
        $materials = collect();
        $outputs = collect();
        $orders = collect();
        $returns = collect();
        if ($group === 'in') {
            $outputs = WorkOrder::with(['stages.submissions', 'productionRequest.item'])->where('status', '!=', 'closed')->get()->filter(fn ($w) => $w->final_passed > $w->received);
            $returns = MaterialRequirement::with(['item', 'workOrder'])->whereHas('workOrder', fn ($q) => $q->where('status', '!=', 'closed')->where('received', '>', 0))->get()
                ->filter(fn ($material) => $material->unreconciled > 0);
        } elseif ($group === 'out') {
            $materials = MaterialRequirement::with(['item', 'workOrder'])->whereColumn('issued', '<', 'quantity')->whereHas('workOrder', fn ($q) => $q->where('status', '!=', 'closed'))->get();
            $orders = Order::with(['lines.reservation', 'payments'])->where('status', 'confirmed')->latest()->get()
                ->sortByDesc(fn ($order) => $order->outstanding === 0 && $order->available_to_ship > 0);
        } else {
            $orders = Order::with('shipments.lines')->whereHas('shipments')->latest()->paginate(10)->withQueryString();
        }

        return view('warehouse.tasks', compact('group', 'materials', 'outputs', 'orders', 'returns'));
    }

    public function material(Request $r, MaterialRequirement $material, string $action)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'quantity' => 'required|numeric|decimal:0,3|min:0.001|max:10000000', 'notes' => 'nullable|string|max:2000']);
        $service = new Warehouse($r->user());
        if ($action === 'issue') {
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
        $d = $r->validate(['operation_token' => 'required|uuid', 'recipient' => 'required|string|max:150', 'reference' => 'nullable|string|max:150',
            'notes' => 'nullable|string|max:2000', 'lines' => 'required|array|min:1|max:20', 'lines.*.line_id' => 'required|integer|distinct',
            'lines.*.quantity' => 'required|integer|min:0|max:1000000']);
        (new Warehouse($r->user()))->ship($order, $d, $d['operation_token']);

        return back()->with('success', 'Penyerahan tercatat. Surat jalan tersedia pada detail pesanan.');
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

        return view('warehouse.purchase-create', ['suppliers' => Supplier::orderBy('name')->get(), 'materials' => Item::where('kind', 'material')->get(),
            'works' => WorkOrder::where('status', '!=', 'closed')->get()]);
    }

    public function storePurchase(Request $r)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'supplier_id' => 'required|exists:suppliers,id', 'work_order_id' => 'nullable|exists:work_orders,id',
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
            'rejected' => 'required|numeric|decimal:0,3|min:0|max:10000000', 'reference' => 'required|string|max:150', 'notes' => 'required|string|min:5|max:2000']);
        (new Warehouse($r->user()))->receivePurchase($line, $d, $d['operation_token']);

        return back()->with('success', 'Penerimaan tersimpan. Hanya bahan lolos yang menambah stok.');
    }

    public function supplierReturn(Request $r, PurchaseReceipt $receipt)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'quantity' => 'required|numeric|decimal:0,3|min:0.001|max:10000000', 'reason' => 'required|string|min:5|max:2000']);
        (new Warehouse($r->user()))->returnSupplier($receipt, $d['quantity'], $d['reason'], $d['operation_token']);

        return back()->with('success', 'Retur supplier tercatat. Kewajiban penggantian tetap terbuka.');
    }
}

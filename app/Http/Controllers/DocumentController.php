<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\PickupAuthorization;
use App\Models\PurchaseOrder;
use App\Models\Shipment;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\Gate;

class DocumentController extends Controller
{
    public function show(string $kind, int $id)
    {
        $document = match ($kind) {
            'quotation','invoice' => $this->sales($kind, $id),
            'purchase' => $this->purchase($id),
            'work' => $this->work($id),
            'delivery' => $this->delivery($id),
            'pickup' => $this->pickup($id),
            default => abort(404),
        };

        return view('documents.show', compact('document', 'kind'));
    }

    private function sales(string $kind, int $id)
    {
        Gate::authorize('sales.private');

        $order = Order::with(['lines.item', 'payments', 'agreements', 'shipments'])->findOrFail($id);
        abort_if($kind === 'invoice' && ! $order->confirmed_at, 403);

        return $order;
    }

    private function purchase(int $id)
    {
        Gate::authorize('purchase.financial');
        $purchase = PurchaseOrder::with(['supplier', 'lines.item'])->findOrFail($id);
        Gate::authorize('purchase.read', $purchase);
        abort_unless($purchase->status === 'supplier' || in_array($purchase->status, PurchaseOrder::RELEASED, true), 403);

        return $purchase;
    }

    private function work(int $id)
    {
        Gate::authorize('production.print');
        $w = WorkOrder::with(['productionRequest.item', 'materials.item', 'operator', 'stages'])->findOrFail($id);
        Gate::authorize('work.read', $w);

        return $w;
    }

    private function delivery(int $id)
    {
        Gate::authorize('sales.fulfillment');

        $shipment = Shipment::with(['order', 'lines.orderLine', 'creator'])->findOrFail($id);
        Gate::authorize('order.read', $shipment->order);

        return $shipment;
    }

    private function pickup(int $id)
    {
        Gate::authorize('sales.fulfillment');

        return PickupAuthorization::with(['order.lines.reservation', 'order.payments', 'creator', 'shipments.lines'])->findOrFail($id);
    }
}

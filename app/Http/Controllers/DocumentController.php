<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\PurchaseOrder;
use App\Models\Shipment;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class DocumentController extends Controller
{
    public function show(string $kind, int $id)
    {
        $extra = [];
        $document = match ($kind) {
            'quotation', 'invoice' => $this->sales($kind, $id),
            'agreement' => $this->agreement($id, $extra),
            'pickup' => $this->pickup($id),
            'purchase' => $this->purchase($id),
            'work' => $this->work($id),
            'delivery' => $this->delivery($id),
            default => abort(404),
        };

        return view('documents.show', compact('document', 'kind') + $extra);
    }

    private function agreement(int $id, array &$extra): Order
    {
        Gate::authorize('sales.private');

        $order = Order::with(['lines.item', 'agreements', 'customer'])->findOrFail($id);
        abort_unless($order->type === 'custom', 404);
        $active = $order->current_agreement;
        $designDataUri = null;
        if ($active && $active->design_path && Storage::exists($active->design_path)) {
            $mime = Storage::mimeType($active->design_path);
            if (in_array($mime, ['image/jpeg', 'image/png'], true)) {
                $designDataUri = 'data:'.$mime.';base64,'.base64_encode(Storage::get($active->design_path));
            }
        }
        $extra = ['activeAgreement' => $active, 'designDataUri' => $designDataUri];

        return $order;
    }

    private function pickup(int $id): Order
    {
        Gate::authorize('sales.fulfillment');

        $order = Order::with(['lines.item', 'lines.reservation', 'shipments', 'pickupAuthorizer'])->findOrFail($id);
        abort_unless($order->delivery_method === 'pickup' && $order->confirmed_at !== null, 403);

        return $order;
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

        return Shipment::with(['order', 'lines.orderLine'])->findOrFail($id);
    }
}

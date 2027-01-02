<?php

namespace App\Http\Controllers;

use App\Models\MaterialDelivery;
use App\Models\MaterialReturn;
use App\Models\MaterialTransfer;
use App\Models\Order;
use App\Models\PurchaseOrder;
use App\Models\Shipment;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\Gate;

class ReferenceController extends Controller
{
    public function show(string $number)
    {
        abort_if(auth()->user()->can('reports.all'), 403);

        if ($order = Order::where('number', $number)->first()) {
            Gate::authorize('order.read', $order);

            return redirect()->route('orders.show', $order);
        }
        if ($work = WorkOrder::where('number', $number)->first()) {
            Gate::authorize('work.read', $work);

            if (auth()->user()->can('production.view')) {
                return redirect()->route('production.show', $work);
            }

            return redirect()->route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan']);
        }
        if ($purchase = PurchaseOrder::where('number', $number)->first()) {
            Gate::authorize('purchase.read', $purchase);

            return redirect()->route('purchases.show', $purchase);
        }
        if ($shipment = Shipment::where('number', $number)->first()) {
            Gate::authorize('sales.fulfillment');
            Gate::authorize('order.read', $shipment->order);

            return redirect()->route('orders.show', $shipment->order_id);
        }
        if ($delivery = MaterialDelivery::where('number', $number)->first()) {
            return redirect()->route(auth()->user()->can('warehouse.view') ? 'warehouse.deliveries.show' : 'transfers.delivery', $delivery);
        }
        if ($transfer = MaterialTransfer::where('number', $number)->first()) {
            return redirect()->route('transfers.show', $transfer);
        }
        if ($return = MaterialReturn::where('number', $number)->first()) {
            return redirect()->route('returns.show', $return);
        }
        abort(404);
    }
}

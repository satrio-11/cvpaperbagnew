<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\PickupAuthorization;
use App\Models\PurchaseOrder;
use App\Models\Shipment;
use App\Models\WorkOrder;
use App\Models\MaterialTransfer;
use App\Models\OutputHandover;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Gate;

class DocumentController extends Controller
{
    public function show(Request $request, string $kind, int $id)
    {
        $document = match ($kind) {
            'quotation','invoice' => $this->sales($kind, $id),
            'purchase' => $this->purchase($id),
            'work' => $this->work($id),
            'delivery' => $this->delivery($id),
            'pickup' => $this->pickup($id),
            'pickup-legacy' => $this->legacyPickup($id),
            'agreement' => $this->agreement($id),
            'transfer' => $this->transfer($id),
            'output' => $this->output($id),
            default => abort(404),
        };

        $designImage = null;
        if ($kind === 'agreement') {
            $path = $document->current_agreement?->design_path ?? $document->draft_design_path
                ?? $document->designDrafts()->where('version', $document->version)->value('path');
            $disk = Storage::disk('local');
            if ($path && $disk->exists($path) && in_array($mime = $disk->mimeType($path), ['image/jpeg', 'image/png'], true)) {
                $designImage = 'data:'.$mime.';base64,'.base64_encode($disk->get($path));
            }
        }
        $template = match ($kind) {
            'pickup-legacy' => 'documents.legacy-pickup',
            'pickup', 'agreement', 'transfer', 'output' => 'documents.operational',
            default => 'documents.show',
        };
        $view = view($template, compact('document', 'kind', 'designImage'));
        if ($request->boolean('pdf')) {
            $pdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans']));
            $pdf->setPaper('A4');
            $pdf->loadHtml($view->render().'<style>.print-controls{display:none}.sheet{margin:0;padding:0;box-shadow:none;min-height:0}.head,.meta,.signatures,.foot{display:block}.signatures>div{display:inline-block;width:45%}table{page-break-inside:auto}tr{page-break-inside:avoid}body{font-family:"DejaVu Sans",sans-serif}</style>', 'UTF-8');
            $pdf->render();

            return response($pdf->output(), 200, ['Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$kind.'-'.$document->id.'.pdf"', 'Cache-Control' => 'private, no-store']);
        }

        return $view;
    }

    private function legacyPickup(int $id): PickupAuthorization
    {
        Gate::authorize('sales.fulfillment');
        $document = PickupAuthorization::with(['order.customer', 'creator'])->findOrFail($id);
        Gate::authorize('order.read', $document->order);

        return $document;
    }

    private function pickup(int $id)
    {
        Gate::authorize('sales.fulfillment');
        $order = Order::with(['lines.item', 'lines.reservation', 'payments'])->findOrFail($id);
        abort_unless($order->delivery_method === 'pickup' && in_array($order->status, ['confirmed', 'completed'], true) && $order->outstanding === 0, 403);
        $authorization = $order->pickupAuthorization();
        abort_unless($authorization || $order->status === 'completed', 404, 'Otorisasi belum diterbitkan.');
        $order->setRelation('printedPickupAuthorization', $authorization);

        return $order;
    }

    private function agreement(int $id)
    {
        Gate::authorize('sales.private');
        $order = Order::with(['lines.item', 'payments', 'agreements'])->findOrFail($id);
        abort_unless($order->type === 'custom' && $order->status !== 'cancelled', 403);

        return $order;
    }

    private function transfer(int $id)
    {
        Gate::authorize('transfers.view');
        $transfer = MaterialTransfer::with(['workOrder.productionRequest.orderLine.order', 'creator', 'issuer',
            'lines.requirement.item', 'lines.addition', 'lines.receipts.receiver'])->findOrFail($id);
        Gate::authorize('work.read', $transfer->workOrder);

        return $transfer;
    }

    private function output(int $id)
    {
        $handover = OutputHandover::with(['workOrder.productionRequest.item', 'creator', 'receipts.receiver'])->findOrFail($id);
        Gate::authorize('work.read', $handover->workOrder);

        return $handover;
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

        return Shipment::with(['order', 'lines.orderLine', 'creator'])->findOrFail($id);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\PurchaseOrder;
use App\Models\Shipment;
use App\Models\WorkOrder;
use App\Models\MaterialDelivery;
use App\Models\MaterialReturn;
use App\Models\MaterialTransfer;
use App\Models\OutputHandover;
use App\Models\QcInspection;
use App\Models\QcSubmission;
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
            'agreement' => $this->agreement($id),
            'transfer' => $this->transfer($id),
            'material-delivery' => $this->materialDelivery($request, $id),
            'return' => $this->materialReturn($id),
            'output' => $this->output($id),
            'qc' => $this->qc($id),
            'qc-submission' => $this->qcSubmission($id),
            default => abort(404),
        };

        $designImage = null;
        if ($kind === 'agreement') {
            $path = $document->current_agreement?->design_path ?? $document->draft_design_path;
            $disk = Storage::disk('local');
            if ($path && $disk->exists($path) && in_array($mime = $disk->mimeType($path), ['image/jpeg', 'image/png'], true)) {
                $designImage = 'data:'.$mime.';base64,'.base64_encode($disk->get($path));
            }
        }
        $view = view(in_array($kind, ['pickup', 'agreement', 'transfer', 'material-delivery', 'return', 'output', 'qc', 'qc-submission']) ? 'documents.operational' : 'documents.show', compact('document', 'kind', 'designImage'));
        if ($request->boolean('pdf')) {
            $pdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans']));
            $pdf->setPaper('A4');
            $pdf->loadHtml($view->render().'<style>.print-controls{display:none}.sheet{margin:0;padding:0;border:0;box-shadow:none;min-height:0}.meta,.signatures,.foot{display:block}.meta>div{display:inline-block;width:48%;vertical-align:top}.signatures>div{display:inline-block;width:45%;vertical-align:top}.foot>span{display:inline-block;width:49%}.foot>span:last-child{text-align:right}.total-row{display:block}.total-row>span,.total-row>strong{display:inline-block;width:49%}.total-row>:last-child{text-align:right}table{page-break-inside:auto}tr{page-break-inside:avoid}body{font-family:"DejaVu Sans",sans-serif;background:#fff}.letterhead-table{display:table;width:100%}.letterhead-table td{display:table-cell;vertical-align:middle}.letterhead-logo-cell{width:68px}.letterhead-doc-cell{width:36%;text-align:right}</style>', 'UTF-8');
            $pdf->render();

            return response($pdf->output(), 200, ['Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$kind.'-'.$document->id.'.pdf"', 'Cache-Control' => 'private, no-store']);
        }

        return $view;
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
        $transfer = MaterialTransfer::with(['workOrder.operator', 'workOrder.productionRequest.item', 'creator', 'issuer', 'lines.requirement.item', 'lines.receipts.receiver', 'lines.resolver'])->findOrFail($id);
        Gate::authorize('work.read', $transfer->workOrder);

        return $transfer;
    }

    private function materialDelivery(Request $request, int $id)
    {
        Gate::authorize('transfers.view');
        $delivery = MaterialDelivery::with([
            'assignee',
            'creator',
            'dispatcher',
            'items.workOrder.operator',
            'items.workOrder.productionRequest.item',
            'items.requirement.item',
            'transfers.workOrder.operator',
            'transfers.workOrder.productionRequest.item',
            'transfers.lines.requirement.item',
            'transfers.lines.receipts.receiver',
        ])->findOrFail($id);
        if ($request->user()->role === 'operator') {
            $allowed = $delivery->items->contains(fn ($r) => (int) ($r->workOrder?->operator_id) === (int) $request->user()->id)
                || $delivery->transfers->contains(fn ($t) => (int) ($t->workOrder?->operator_id) === (int) $request->user()->id);
            abort_unless($allowed, 403);
        }

        return $delivery;
    }

    private function materialReturn(int $id)
    {
        Gate::authorize('transfers.view');
        $materialReturn = MaterialReturn::with(['workOrder.productionRequest.item', 'creator', 'canceller', 'lines.requirement.item', 'lines.receipts.receiver'])->findOrFail($id);
        Gate::authorize('work.read', $materialReturn->workOrder);

        return $materialReturn;
    }

    private function output(int $id)
    {
        $handover = OutputHandover::with(['workOrder.productionRequest.item', 'creator', 'receipts.receiver'])->findOrFail($id);
        Gate::authorize('work.read', $handover->workOrder);

        return $handover;
    }

    private function qcSubmission(int $id)
    {
        Gate::authorize('production.view');
        $submission = QcSubmission::with(['submitter', 'stage.workOrder.productionRequest.item', 'stage.workOrder.operator'])->findOrFail($id);
        abort_unless($submission->stage->requires_qc, 404);
        Gate::authorize('work.read', $submission->stage->workOrder);

        return $submission;
    }

    private function qc(int $id)
    {
        Gate::authorize('production.view');
        $inspection = QcInspection::with([
            'inspector',
            'submission.submitter',
            'submission.stage.workOrder.productionRequest.item',
            'submission.stage.workOrder.operator',
        ])->findOrFail($id);
        Gate::authorize('work.read', $inspection->submission->stage->workOrder);

        return $inspection;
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

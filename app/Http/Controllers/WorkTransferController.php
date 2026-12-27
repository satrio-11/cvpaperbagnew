<?php

namespace App\Http\Controllers;

use App\Models\WorkOrder;
use App\Models\WorkTransfer;
use App\Services\WorkHandover;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WorkTransferController extends Controller
{
    public function send(Request $request, WorkOrder $work)
    {
        Gate::authorize('work.read', $work);
        $data = $request->validate(['operation_token' => 'required|uuid', 'kind' => 'required|in:output,return',
            'material_id' => 'nullable|required_if:kind,return|integer', 'quantity' => 'required|numeric|decimal:0,3|min:0.001|max:10000000']);
        $id = (new WorkHandover($request->user()))->sendFromProduction($work, $data['kind'], $data['material_id'] ?? null, (float) $data['quantity'], $data['operation_token']);

        return $this->backToTransfer($work->id, $id, 'Barang diserahkan oleh Operator. Gudang masih perlu menghitung penerimaan.');
    }

    public function update(Request $request, WorkTransfer $transfer, string $action)
    {
        Gate::authorize('work.read', $transfer->work);
        $token = $request->validate(['operation_token' => 'required|uuid'])['operation_token'];
        $service = new WorkHandover($request->user());
        $message = match ($action) {
            'keluar' => $this->dispatch($service, $transfer, $token),
            'terima' => $this->receive($request, $service, $transfer, $token),
            'selisih' => $this->resolve($request, $service, $transfer, $token),
            'batal' => $this->cancel($request, $service, $transfer, $token),
            default => abort(404),
        };

        return $this->backToTransfer($transfer->work_order_id, $transfer->id, $message);
    }

    public function document(Request $request, WorkTransfer $transfer)
    {
        Gate::authorize('work.read', $transfer->work);
        abort_unless(auth()->user()->canAny(['production.manage', 'production.operate', 'warehouse.execute']), 403);
        $transfer->load(['work.operator', 'work.productionRequest.item', 'work.productionRequest.orderLine.order', 'material.item', 'addition', 'events.actor']);
        $view = view('documents.work-transfer', compact('transfer'));
        if (! $request->boolean('pdf')) {
            return $view;
        }

        $pdf = new Dompdf(new Options(['defaultMediaType' => 'print', 'isRemoteEnabled' => false]));
        $pdf->loadHtml($view->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$transfer->number.'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    private function dispatch(WorkHandover $service, WorkTransfer $transfer, string $token): string
    {
        $service->dispatchMaterial($transfer, $token);

        return 'Pengeluaran fisik tercatat. Operator perlu mengonfirmasi bahan yang tiba.';
    }

    private function receive(Request $request, WorkHandover $service, WorkTransfer $transfer, string $token): string
    {
        $data = $request->validate(['quantity' => 'required|numeric|decimal:0,3|min:0|max:10000000', 'notes' => 'nullable|string|max:2000']);
        $service->receive($transfer, (float) $data['quantity'], $data['notes'] ?? null, $token);

        return 'Hasil hitung penerima tersimpan.';
    }

    private function resolve(Request $request, WorkHandover $service, WorkTransfer $transfer, string $token): string
    {
        $data = $request->validate(['disposition' => 'required|in:returned,lost', 'quantity' => 'required|numeric|decimal:0,3|min:0.001',
            'notes' => 'required|string|min:5|max:2000']);
        $service->resolve($transfer, $data['disposition'], (float) $data['quantity'], $data['notes'], $token);

        return 'Penyelesaian selisih tersimpan dengan referensi pengeluaran asal.';
    }

    private function cancel(Request $request, WorkHandover $service, WorkTransfer $transfer, string $token): string
    {
        $data = $request->validate(['notes' => 'required|string|min:5|max:2000']);
        $service->cancelPreparation($transfer, $data['notes'], $token);

        return 'Persiapan dibatalkan.';
    }

    private function backToTransfer(int $work, int $transfer, string $message)
    {
        return redirect(route('production.show', $work).'#serah-terima-'.$transfer)->with('success', $message);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\MaterialDelivery;
use App\Models\User;
use App\Services\MaterialDeliveryService;
use App\Support\DeliveryFlow;
use App\Support\Format;
use App\Support\RequiredProof;
use App\Support\SampleMaterialProof;
use App\Support\SignatureStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class MaterialDeliveryController extends Controller
{
    private function authorizeDeliveryView(Request $request, MaterialDelivery $delivery): void
    {
        Gate::authorize('transfers.view');
        if ($request->user()->role === 'operator') {
            $delivery->loadMissing(['items.workOrder', 'transfers.workOrder']);
            $allowed = $delivery->items->contains(fn ($row) => (int) ($row->workOrder?->operator_id) === (int) $request->user()->id)
                || $delivery->transfers->contains(fn ($t) => (int) ($t->workOrder?->operator_id) === (int) $request->user()->id);
            abort_unless($allowed, 403);
        }
    }

    public function show(Request $request, MaterialDelivery $delivery)
    {
        $this->authorizeDeliveryView($request, $delivery);
        $isWarehouseContext = $request->routeIs('warehouse.deliveries.*');
        if ($isWarehouseContext) {
            Gate::authorize('warehouse.view');
        }

        $delivery->load([
            'assignee',
            'creator',
            'dispatcher',
            'canceller',
            'items.workOrder.productionRequest.item',
            'items.workOrder.operator',
            'items.requirement.item',
            'items.addition',
            'transfers.workOrder.productionRequest.item',
            'transfers.workOrder.operator',
            'transfers.lines.requirement.item',
            'transfers.lines.receipts.receiver',
            'transfers.lines.resolver',
        ]);

        // Combined physical picking list grouped by item_id (preserving separate units; never summing mixed units).
        $pickingList = $delivery->items
            ->groupBy(fn ($row) => $row->requirement->item_id)
            ->map(function ($rows) {
                $first = $rows->first();
                $item = $first->requirement->item;
                $unit = $item->unit ?: 'pcs';

                return [
                    'item' => $item,
                    'unit' => $unit,
                    'planned_total' => round((float) $rows->sum('planned_quantity'), 3),
                    'dispatched_total' => round((float) $rows->sum(fn ($r) => (float) ($r->dispatched_quantity ?? 0)), 3),
                    'spk_numbers' => $rows->map(fn ($r) => $r->workOrder->number)->unique()->values(),
                ];
            })
            ->sortBy(fn ($row) => $row['item']->name)
            ->values();

        // Breakdown by SPK (scoped to Operator's own SPKs when viewed by an Operator).
        $spkGroups = $delivery->items
            ->groupBy('work_order_id')
            ->filter(fn ($rows) => $request->user()->role !== 'operator' || (int) ($rows->first()->workOrder?->operator_id) === (int) $request->user()->id)
            ->map(function ($rows) use ($delivery) {
                $work = $rows->first()->workOrder;
                $transfer = $delivery->transfers->firstWhere('work_order_id', $work->id);

                return [
                    'work' => $work,
                    'items' => $rows->values(),
                    'transfer' => $transfer,
                ];
            })
            ->values();

        // Operator-specific lines awaiting receipt (only for that operator's SPKs).
        $operatorTransfers = $delivery->transfers->filter(
            fn ($t) => ! $t->cancelled_at && (int) ($t->workOrder?->operator_id) === (int) $request->user()->id
        )->values();
        $operatorPendingLines = $operatorTransfers->flatMap->lines->filter(fn ($l) => $l->remaining > 0)->values();

        $clerks = $isWarehouseContext
            ? User::where('role', 'clerk')->where('active', true)->orderBy('name')->get(['id', 'name'])
            : collect();

        $flowSteps = DeliveryFlow::steps($delivery, $spkGroups);
        $flowViewer = DeliveryFlow::viewer($delivery, $request->user(), $spkGroups, $delivery->dispatched_at && $operatorPendingLines->isNotEmpty());

        return view('warehouse.delivery-show', compact(
            'delivery',
            'isWarehouseContext',
            'pickingList',
            'spkGroups',
            'operatorTransfers',
            'operatorPendingLines',
            'clerks',
            'flowSteps',
            'flowViewer'
        ));
    }

    public function schedule(Request $request)
    {
        Gate::authorize('warehouse.manage');
        $data = $request->validate([
            'operation_token' => 'required|uuid',
            'scheduled_date' => 'required|date',
            'scheduled_time' => 'required|date_format:H:i',
            'assigned_to' => 'required|integer|exists:pengguna,id',
            'work_order_ids' => 'required|array|min:1|max:50',
            'work_order_ids.*' => 'required|integer|exists:spk_produksi,id',
            'allow_partial' => 'nullable|boolean',
            'notes' => 'nullable|string|max:2000',
        ]);

        $id = (new MaterialDeliveryService($request->user()))->schedule([
            'scheduled_date' => $data['scheduled_date'],
            'scheduled_time' => $data['scheduled_time'],
            'assigned_to' => (int) $data['assigned_to'],
            'work_order_ids' => $data['work_order_ids'],
            'allow_partial' => $request->boolean('allow_partial'),
            'notes' => $data['notes'] ?? null,
        ], $data['operation_token']);

        return redirect()
            ->route('warehouse.deliveries.show', $id)
            ->with('success', 'Jadwal pengiriman kolektif bahan berhasil dibuat dan Petugas Gudang telah diberitahu.');
    }

    public function reschedule(Request $request, MaterialDelivery $delivery)
    {
        Gate::authorize('warehouse.manage');
        $data = $request->validate([
            'operation_token' => 'required|uuid',
            'scheduled_date' => 'required|date',
            'scheduled_time' => 'required|date_format:H:i',
            'assigned_to' => 'required|integer|exists:pengguna,id',
            'notes' => 'nullable|string|max:2000',
        ]);

        $id = (new MaterialDeliveryService($request->user()))->reschedule($delivery, [
            'scheduled_date' => $data['scheduled_date'],
            'scheduled_time' => $data['scheduled_time'],
            'assigned_to' => (int) $data['assigned_to'],
            'notes' => $data['notes'] ?? null,
        ], $data['operation_token']);

        return redirect()
            ->route('warehouse.deliveries.show', $id)
            ->with('success', 'Jadwal pengiriman kolektif berhasil diperbarui.');
    }

    public function cancel(Request $request, MaterialDelivery $delivery)
    {
        Gate::authorize('warehouse.manage');
        $data = $request->validate([
            'operation_token' => 'required|uuid',
            'reason' => 'required|string|min:5|max:1000',
        ]);

        $id = (new MaterialDeliveryService($request->user()))->cancel($delivery, $data['reason'], $data['operation_token']);

        return redirect()
            ->route('warehouse.deliveries.show', $id)
            ->with('success', 'Jadwal pengiriman kolektif dibatalkan. Komitmen stok pada jadwal ini telah dilepas.');
    }

    public function dispatch(Request $request, MaterialDelivery $delivery)
    {
        Gate::authorize('warehouse.execute');
        $data = $request->validate([
            'operation_token' => 'required|uuid',
            'notes' => 'nullable|string|max:2000',
            'bukti_keluar' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'use_sample_proof' => 'nullable|boolean',
            'signature_data' => 'nullable|string|max:3000000',
            'lines' => 'required|array|min:1|max:200',
            'lines.*.delivery_item_id' => 'required|integer',
            'lines.*.quantity' => 'required|numeric|decimal:0,3|min:0|max:10000000',
        ]);

        $useSample = $request->boolean('use_sample_proof');
        if ($useSample && ! SampleMaterialProof::enabled()) {
            throw ValidationException::withMessages(['bukti_keluar' => 'Contoh bukti hanya tersedia pada mode demo/testing.']);
        }

        RequiredProof::check($request, 'bukti_keluar', 'Lampirkan bukti pengiriman bahan.');
        $proof = $request->file('bukti_keluar');
        $path = null;
        if ($proof) {
            $path = $proof->store('delivery-dispatch', 'local');
            if (! $path) {
                throw ValidationException::withMessages(['bukti_keluar' => 'Bukti pengiriman belum tersimpan. Unggah kembali.']);
            }
        } elseif ($useSample) {
            $path = 'delivery-dispatch/'.\Illuminate\Support\Str::uuid().'.png';
            Storage::disk('local')->put($path, SampleMaterialProof::forMaterialDelivery($delivery, $request->user()->name, $data['lines']));
        }

        $signaturePath = SignatureStorage::storeBase64Png($data['signature_data'] ?? null, 'signatures/delivery-out');

        try {
            $id = (new MaterialDeliveryService($request->user()))->dispatch($delivery, $data['lines'], [
                'notes' => $data['notes'] ?? null,
                'bukti_keluar_path' => $path,
                'ttd_pengirim_path' => $signaturePath,
            ], $data['operation_token']);
        } finally {
            if ($path && ! MaterialDelivery::where('bukti_keluar_path', $path)->exists()) {
                Storage::disk('local')->delete($path);
            }
            if ($signaturePath && ! MaterialDelivery::where('ttd_pengirim_path', $signaturePath)->exists()) {
                Storage::disk('local')->delete($signaturePath);
            }
        }

        return redirect()
            ->route('warehouse.deliveries.show', $id)
            ->with('success', 'Pengiriman kolektif dikonfirmasi keluar Gudang. Surat bahan tiap SPK telah diterbitkan untuk Operator Produksi.');
    }

    /**
     * Khusus mode demo: Kepala Gudang menjalankan langkah kirim milik petugas yang ditugaskan.
     * Transaksi tetap memakai akun petugas dan ditandai sebagai simulasi pada catatan serta jejak audit.
     */
    public function simulateDispatch(Request $request, MaterialDelivery $delivery)
    {
        Gate::authorize('warehouse.manage');
        abort_unless(SampleMaterialProof::enabled(), 403);
        $data = $request->validate(['operation_token' => 'required|uuid']);

        $clerk = $delivery->assignee;
        if (! $clerk?->active || $clerk->role !== 'clerk') {
            throw ValidationException::withMessages(['operation' => 'Tugaskan Petugas Gudang yang aktif sebelum menjalankan simulasi.']);
        }

        $wasPending = ! $delivery->dispatched_at;
        $path = 'delivery-dispatch/'.\Illuminate\Support\Str::uuid().'.png';
        Storage::disk('local')->put($path, SampleMaterialProof::forMaterialDelivery($delivery, $clerk->name, []));

        try {
            $id = (new MaterialDeliveryService($clerk))->dispatch($delivery, [], [
                'notes' => trim(($delivery->notes ? $delivery->notes.' ' : '').'(Simulasi demo oleh '.$request->user()->name.')'),
                'bukti_keluar_path' => $path,
            ], $data['operation_token']);
        } finally {
            if (! MaterialDelivery::where('bukti_keluar_path', $path)->exists()) {
                Storage::disk('local')->delete($path);
            }
        }

        if ($wasPending) {
            AuditEvent::create([
                'subject_type' => 'delivery', 'subject_id' => $id, 'action' => 'Simulasi kirim dijalankan',
                'data' => ['clerk_id' => $clerk->id], 'user_id' => $request->user()->id,
            ]);
        }

        return redirect()
            ->route('warehouse.deliveries.show', $id)
            ->with('success', 'Simulasi kirim berhasil atas nama '.$clerk->name.'. Operator Produksi dapat menerima bahan.');
    }

    public function receive(Request $request, MaterialDelivery $delivery)
    {
        Gate::authorize('production.operate');
        $data = $request->validate([
            'operation_token' => 'required|uuid',
            'notes' => 'nullable|string|max:2000',
            'bukti_terima' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'use_sample_proof' => 'nullable|boolean',
            'signature_data' => 'nullable|string|max:3000000',
            'lines' => 'required|array|min:1|max:200',
            'lines.*.line_id' => 'required|integer',
            'lines.*.quantity' => 'required|numeric|decimal:0,3|min:0|max:10000000',
        ]);

        $useSample = $request->boolean('use_sample_proof');
        if ($useSample && ! SampleMaterialProof::enabled()) {
            throw ValidationException::withMessages(['bukti_terima' => 'Contoh bukti hanya tersedia pada mode demo/testing.']);
        }

        RequiredProof::check($request, 'bukti_terima', 'Lampirkan bukti penerimaan.');
        $proof = $request->file('bukti_terima');
        $path = null;
        if ($proof) {
            $path = $proof->store('stb-receipts', 'local');
            if (! $path) {
                throw ValidationException::withMessages(['bukti_terima' => 'Bukti penerimaan belum tersimpan. Unggah kembali.']);
            }
        } elseif ($useSample) {
            $path = 'stb-receipts/'.\Illuminate\Support\Str::uuid().'.png';
            Storage::disk('local')->put($path, SampleMaterialProof::forMaterialDeliveryReceipt($delivery, $request->user()));
        }

        $signaturePath = SignatureStorage::storeBase64Png($data['signature_data'] ?? null, 'signatures/stb-in');

        try {
            $id = (new MaterialDeliveryService($request->user()))->receiveForOperator($delivery, $data['lines'], [
                'notes' => $data['notes'] ?? null,
                'bukti_terima_path' => $path,
                'ttd_penerima_path' => $signaturePath,
            ], $data['operation_token']);
        } finally {
            if ($path && ! \App\Models\MaterialTransferReceipt::where('bukti_terima_path', $path)->exists()) {
                Storage::disk('local')->delete($path);
            }
            if ($signaturePath && ! \App\Models\MaterialTransferReceipt::where('ttd_penerima_path', $signaturePath)->exists()) {
                Storage::disk('local')->delete($signaturePath);
            }
        }

        return redirect()
            ->route('transfers.delivery', $id)
            ->with('success', 'Penerimaan bahan untuk SPK Anda berhasil dikonfirmasi.');
    }

    public function sampleDispatchProof(Request $request, MaterialDelivery $delivery)
    {
        Gate::authorize('warehouse.execute');
        abort_unless(SampleMaterialProof::enabled(), 403);
        $entries = is_array($request->query('lines')) ? $request->query('lines') : [];
        $png = SampleMaterialProof::forMaterialDelivery($delivery, $request->user()->name, $entries);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="'.SampleMaterialProof::filename('issue', $delivery->number).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function sampleReceiptProof(Request $request, MaterialDelivery $delivery)
    {
        $this->authorizeDeliveryView($request, $delivery);
        abort_unless(SampleMaterialProof::enabled(), 403);
        $png = SampleMaterialProof::forMaterialDeliveryReceipt($delivery, $request->user());

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="'.SampleMaterialProof::filename('receipt', $delivery->number).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}

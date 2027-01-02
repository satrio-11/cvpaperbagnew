<?php

namespace App\Http\Controllers;

use App\Models\Agreement;
use App\Models\AuditEvent;
use App\Models\MaterialRequirement;
use App\Models\MaterialReturn;
use App\Models\MaterialReturnReceipt;
use App\Models\MaterialTransfer;
use App\Models\MaterialTransferLine;
use App\Models\MaterialTransferReceipt;
use App\Models\Order;
use App\Models\WorkOrder;
use App\Services\CatalogImport;
use App\Services\MaterialHandover;
use App\Services\MaterialReturnService;
use App\Support\RequiredProof;
use App\Support\SampleHandoverProof;
use App\Support\SampleMaterialProof;
use App\Support\SignatureStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class WorkflowController extends Controller
{
    public function catalog(CatalogImport $importer)
    {
        Gate::authorize('products.manage');
        $snapshot = $importer->read(base_path('docs/data/taskainmurah-catalog.snapshot.json'));

        return view('master.catalog-import', compact('snapshot'));
    }

    public function import(Request $request, CatalogImport $importer)
    {
        Gate::authorize('products.manage');
        $request->validate(['confirm' => 'accepted']);
        $counts = $importer->apply($importer->read(base_path('docs/data/taskainmurah-catalog.snapshot.json')), $request->user());

        return back()->with('success', $counts['created'].' produk baru, '.$counts['updated'].' referensi diperbarui. Stok dan harga resmi tidak berubah.');
    }

    public function transfers(Request $request)
    {
        Gate::authorize('transfers.view');
        $user = $request->user();
        $deliveries = \App\Models\MaterialDelivery::with([
            'assignee',
            'dispatcher',
            'items.workOrder.productionRequest.item',
            'items.workOrder.operator',
            'transfers.workOrder',
            'transfers.lines.receipts',
        ])
            ->whereNull('cancelled_at')
            ->when($user->role === 'operator', fn ($q) => $q->whereHas('items.workOrder', fn ($w) => $w->where('operator_id', $user->id)))
            ->latest('scheduled_date')
            ->latest('id')
            ->paginate(12);

        // Surat bahan dari jadwal dibuka lewat detail kirimannya; di sini hanya yang dibuat tanpa jadwal.
        $transfers = MaterialTransfer::with(['workOrder.operator', 'lines.requirement.item', 'lines.receipts'])
            ->whereNull('material_delivery_id')
            ->when($user->role === 'operator', fn ($q) => $q->whereHas('workOrder', fn ($w) => $w->where('operator_id', $user->id)))
            ->latest('id')->get();

        return view('warehouse.transfers', compact('transfers', 'deliveries'));
    }

    public function transfer(MaterialTransfer $transfer)
    {
        Gate::authorize('transfers.view');
        Gate::authorize('work.read', $transfer->workOrder);
        $transfer->load(['workOrder.operator', 'creator', 'issuer', 'lines.requirement.item', 'lines.receipts.receiver', 'lines.resolver']);

        return view('warehouse.transfer-show', compact('transfer'));
    }

    public function resolveDiscrepancy(Request $request, MaterialTransferLine $line)
    {
        Gate::authorize('transfers.discrepancy');
        $data = $request->validate([
            'operation_token' => 'required|uuid',
            'quantity' => 'required|numeric|decimal:0,3|min:0.001|max:10000000',
            'disposition' => 'required|in:waste,shortage',
            'reason' => 'required|string|min:5|max:2000',
            'proof' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);
        $proofFile = $request->file('proof');
        $path = $proofFile?->store('discrepancy-proofs', 'local');
        try {
            $id = (new MaterialHandover($request->user()))->resolveDiscrepancy($line, $data + ['proof_path' => $path], $data['operation_token']);
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }

        return redirect()->route('transfers.show', $id)->with('success', 'Selisih transit bahan berhasil diselesaikan tanpa mengubah saldo stok Gudang.');
    }

    public function returns(Request $request)
    {
        Gate::authorize('transfers.view');
        $returns = MaterialReturn::with(['workOrder.operator', 'creator', 'lines.requirement.item', 'lines.receipts'])
            ->when($request->user()->role === 'operator', fn ($q) => $q->whereHas('workOrder', fn ($w) => $w->where('operator_id', $request->user()->id)))
            ->when($request->query('status') === 'pending', fn ($q) => $q->whereNull('cancelled_at')->whereHas('lines', fn ($l) => $l->whereColumn('received', '<', 'quantity')))
            ->latest('id')->paginate(12)->withQueryString();

        return view('warehouse.returns', compact('returns'));
    }

    public function returnShow(MaterialReturn $materialReturn)
    {
        Gate::authorize('transfers.view');
        Gate::authorize('work.read', $materialReturn->workOrder);
        $materialReturn->load(['workOrder.operator', 'creator', 'canceller', 'lines.requirement.item', 'lines.receipts.receiver']);

        return view('warehouse.return-show', compact('materialReturn'));
    }

    public function requestReturn(Request $request, WorkOrder $work)
    {
        abort_unless($request->user()->canAny(['production.manage', 'production.operate']), 403);
        $data = $request->validate([
            'operation_token' => 'required|uuid',
            'notes' => 'nullable|string|max:2000',
            'signature_data' => 'nullable|string|max:3000000',
            'lines' => 'required|array|min:1|max:20',
            'lines.*.material_requirement_id' => 'required|integer|exists:kebutuhan_bahan_spk,id',
            'lines.*.quantity' => 'nullable|numeric|decimal:0,3|min:0|max:10000000',
            'bukti_kirim' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'use_sample_proof' => 'nullable|boolean',
        ]);
        RequiredProof::check($request, 'bukti_kirim', 'Lampirkan bukti pengembalian.');
        $this->ensureSampleAllowed($request, 'bukti_kirim');
        $data['notes'] = trim((string) ($data['notes'] ?? '')) ?: 'Sisa bahan dikembalikan ke Gudang.';
        $signaturePath = SignatureStorage::storeBase64Png($data['signature_data'] ?? null, 'signatures/srb-out');
        try {
            $id = DB::transaction(function () use ($request, $work, $data, $signaturePath) {
                $id = (new MaterialReturnService($request->user()))->requestReturn($work, $data['lines'], $data['notes'], $data['operation_token'], $signaturePath);
                $return = MaterialReturn::findOrFail($id);
                if (! $return->bukti_kirim_path) {
                    $sample = $request->boolean('use_sample_proof');
                    $name = $return->number.'.'.($sample ? 'png' : $request->file('bukti_kirim')->extension());
                    $saved = $sample
                        ? Storage::disk('local')->put('srb-requests/'.$name, SampleHandoverProof::forReturnRequest($work, $this->quantities($data['lines'], 'material_requirement_id'), $data['notes'], $request->user()->name))
                        : $request->file('bukti_kirim')->storeAs('srb-requests', $name, 'local');
                    if (! $saved) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['bukti_kirim' => 'Bukti belum tersimpan. Unggah kembali.']);
                    }
                }

                return $id;
            });
        } finally {
            if ($signaturePath && ! MaterialReturn::where('ttd_pengirim_path', $signaturePath)->exists()) {
                Storage::disk('local')->delete($signaturePath);
            }
        }

        return redirect()->route('returns.show', $id)->with('success', 'Sisa bahan diajukan dan menunggu diambil Petugas Gudang.');
    }

    public function sampleReturnRequestProof(Request $request, WorkOrder $work)
    {
        abort_unless($request->user()->canAny(['production.manage', 'production.operate']), 403);
        Gate::authorize('work.read', $work);
        abort_unless(SampleHandoverProof::enabled(), 403);
        $png = SampleHandoverProof::forReturnRequest($work, $this->quantities((array) $request->query('lines', []), 'material_requirement_id'), (string) $request->query('notes', ''), $request->user()->name);

        return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store']);
    }

    /** @return array<int, float> */
    private function quantities(array $rows, string $key): array
    {
        return collect($rows)->filter(fn ($row) => isset($row[$key]))->mapWithKeys(fn ($row) => [(int) $row[$key] => (float) ($row['quantity'] ?? 0)])->all();
    }

    private function ensureSampleAllowed(Request $request, string $field): void
    {
        if ($request->boolean('use_sample_proof') && ! SampleHandoverProof::enabled()) {
            throw \Illuminate\Validation\ValidationException::withMessages([$field => 'Contoh bukti hanya tersedia pada mode demo/testing.']);
        }
    }

    public function receiveReturn(Request $request, MaterialReturn $materialReturn)
    {
        Gate::authorize('warehouse.execute');
        $data = $request->validate([
            'operation_token' => 'required|uuid',
            'lines' => 'required|array|min:1|max:20',
            'lines.*.line_id' => 'required|integer',
            'lines.*.quantity' => 'required|numeric|decimal:0,3|min:0|max:10000000',
            'notes' => 'nullable|string|max:2000',
            'signature_data' => 'nullable|string|max:3000000',
            'bukti_terima' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'use_sample_proof' => 'nullable|boolean',
        ]);
        RequiredProof::check($request, 'bukti_terima', 'Lampirkan bukti ambil.');
        $this->ensureSampleAllowed($request, 'bukti_terima');
        $data['notes'] = trim((string) ($data['notes'] ?? '')) ?: 'Diterima tanpa catatan.';
        $useSample = $request->boolean('use_sample_proof');
        $signaturePath = SignatureStorage::storeBase64Png($data['signature_data'] ?? null, 'signatures/srb-in');
        if ($useSample) {
            $proofPath = 'srb-receipts/'.\Illuminate\Support\Str::uuid().'.png';
            Storage::disk('local')->put($proofPath, SampleHandoverProof::forReturnReceipt($materialReturn, $this->quantities($data['lines'], 'line_id'), $data['notes'], $request->user()->name));
        } else {
            $proofPath = $request->file('bukti_terima')->store('srb-receipts', 'local');
        }
        try {
            $id = (new MaterialReturnService($request->user()))->receiveAll(
                $materialReturn,
                $data['lines'],
                $data['notes'],
                $data['operation_token'],
                ['ttd_penerima_path' => $signaturePath, 'bukti_terima_path' => $proofPath]
            );
        } finally {
            if ($signaturePath && ! MaterialReturnReceipt::where('ttd_penerima_path', $signaturePath)->exists()) {
                Storage::disk('local')->delete($signaturePath);
            }
            if ($proofPath && ! MaterialReturnReceipt::where('bukti_terima_path', $proofPath)->exists()) {
                Storage::disk('local')->delete($proofPath);
            }
        }

        return redirect()->route('returns.show', $id)->with('success', 'Sisa bahan sudah diambil. Stok bahan baku bertambah.');
    }

    public function sampleReturnProof(Request $request, MaterialReturn $materialReturn)
    {
        Gate::authorize('warehouse.execute');
        abort_unless(SampleHandoverProof::enabled(), 403);
        $png = SampleHandoverProof::forReturnReceipt($materialReturn, $this->quantities((array) $request->query('lines', []), 'line_id'), (string) $request->query('notes', ''), $request->user()->name);

        return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store']);
    }

    public function cancelReturn(Request $request, MaterialReturn $materialReturn)
    {
        abort_unless($request->user()->canAny(['production.manage', 'production.operate']), 403);
        $data = $request->validate(['operation_token' => 'required|uuid', 'reason' => 'required|string|min:5|max:2000']);
        $id = (new MaterialReturnService($request->user()))->cancelReturn($materialReturn, $data['reason'], $data['operation_token']);

        return redirect()->route('returns.show', $id)->with('success', 'Pengajuan pengembalian sisa bahan dibatalkan.');
    }

    public function prepare(Request $request, MaterialRequirement $material)
    {
        $data = $request->validate(['operation_token' => 'required|uuid', 'quantity' => 'required|numeric|decimal:0,3|min:0.001|max:10000000', 'notes' => 'required|string|min:3|max:2000']);
        $id = (new MaterialHandover($request->user()))->prepare($material, $data['quantity'], $data['notes'], $data['operation_token']);

        return redirect()->route('transfers.show', $id)->with('success', 'Dokumen persiapan dibuat. Stok belum berkurang.');
    }

    public function sampleDispatchProof(Request $request, MaterialTransfer $transfer)
    {
        Gate::authorize('warehouse.execute');
        abort_unless(SampleMaterialProof::enabled(), 403);
        $png = SampleMaterialProof::forTransferDispatch($transfer, $request->user()->name);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="'.SampleMaterialProof::filename('issue', $transfer->number).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function sampleReceiptProof(Request $request, MaterialTransfer $transfer)
    {
        Gate::authorize('transfers.view');
        Gate::authorize('work.read', $transfer->workOrder);
        abort_unless(auth()->user()->canAny(['production.manage', 'production.operate']), 403);
        abort_unless(SampleMaterialProof::enabled(), 403);
        $entries = is_array($request->query('lines')) ? $request->query('lines') : null;
        $png = SampleMaterialProof::forTransferReceipt($transfer, $request->user()->name, $entries);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="'.SampleMaterialProof::filename('receipt', $transfer->number).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function dispatch(Request $request, MaterialTransfer $transfer)
    {
        $data = $request->validate([
            'operation_token' => 'required|uuid',
            'signature_data' => 'nullable|string|max:3000000',
            'bukti_keluar' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'use_sample_proof' => 'nullable|boolean',
        ]);
        $useSample = $request->boolean('use_sample_proof');
        if ($useSample && ! SampleMaterialProof::enabled()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['bukti_keluar' => 'Contoh bukti hanya tersedia pada mode demo/testing.']);
        }
        RequiredProof::check($request, 'bukti_keluar', 'Lampirkan bukti pengiriman bahan.');
        $proofFile = $request->file('bukti_keluar');
        $proofPath = null;
        if ($proofFile) {
            $proofPath = $proofFile->store('stb-dispatch', 'local');
            if (! $proofPath) {
                throw \Illuminate\Validation\ValidationException::withMessages(['bukti_keluar' => 'Bukti belum tersimpan. Unggah kembali.']);
            }
        } elseif ($useSample) {
            $proofPath = 'stb-dispatch/'.\Illuminate\Support\Str::uuid().'.png';
            Storage::disk('local')->put($proofPath, SampleMaterialProof::forTransferDispatch($transfer, $request->user()->name));
        }
        $signaturePath = SignatureStorage::storeBase64Png($data['signature_data'] ?? null, 'signatures/stb-out');
        try {
            (new MaterialHandover($request->user()))->dispatch($transfer, $data['operation_token'], $signaturePath, $proofPath);
        } finally {
            if ($signaturePath && ! MaterialTransfer::where('ttd_pengirim_path', $signaturePath)->exists()) {
                Storage::disk('local')->delete($signaturePath);
            }
            if ($proofPath && ! MaterialTransfer::where('bukti_keluar_path', $proofPath)->exists()) {
                Storage::disk('local')->delete($proofPath);
            }
        }

        return back()->with('success', 'Pengeluaran fisik tercatat. Produksi perlu mengonfirmasi jumlah diterima.');
    }

    public function cancel(Request $request, MaterialTransfer $transfer)
    {
        $data = $request->validate(['operation_token' => 'required|uuid', 'reason' => 'required|string|min:5|max:2000']);
        (new MaterialHandover($request->user()))->cancel($transfer, $data['reason'], $data['operation_token']);

        return back()->with('success', 'Persiapan dibatalkan. Dokumen dan alasan tetap di riwayat; stok tidak berubah.');
    }

    public function receive(Request $request, MaterialTransferLine $line)
    {
        $data = $request->validate([
            'operation_token' => 'required|uuid',
            'quantity' => 'required|numeric|decimal:0,3|min:0.001|max:10000000',
            'notes' => 'nullable|string|max:2000',
            'signature_data' => 'nullable|string|max:3000000',
            'bukti_terima' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'use_sample_proof' => 'nullable|boolean',
        ]);
        $useSample = $request->boolean('use_sample_proof');
        if ($useSample && ! SampleMaterialProof::enabled()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['bukti_terima' => 'Contoh bukti hanya tersedia pada mode demo/testing.']);
        }
        RequiredProof::check($request, 'bukti_terima', 'Lampirkan bukti penerimaan.');
        $data['notes'] = trim((string) ($data['notes'] ?? '')) ?: 'Diterima tanpa catatan.';
        $signaturePath = SignatureStorage::storeBase64Png($data['signature_data'] ?? null, 'signatures/stb-in');
        $proofPath = $request->file('bukti_terima')?->store('stb-receipts', 'local');
        if (! $proofPath && $useSample) {
            $line->loadMissing('transfer');
            $proofPath = 'stb-receipts/'.\Illuminate\Support\Str::uuid().'.png';
            Storage::disk('local')->put($proofPath, SampleMaterialProof::forTransferReceipt(
                $line->transfer,
                $request->user()->name,
                [['line_id' => $line->id, 'quantity' => (float) $data['quantity']]]
            ));
        }
        try {
            $id = (new MaterialHandover($request->user()))->receive(
                $line,
                $data['quantity'],
                $data['notes'],
                $data['operation_token'],
                ['ttd_penerima_path' => $signaturePath, 'bukti_terima_path' => $proofPath]
            );
        } finally {
            if ($signaturePath && ! MaterialTransferReceipt::where('ttd_penerima_path', $signaturePath)->exists()) {
                Storage::disk('local')->delete($signaturePath);
            }
            if ($proofPath && ! MaterialTransferReceipt::where('bukti_terima_path', $proofPath)->exists()) {
                Storage::disk('local')->delete($proofPath);
            }
        }

        return redirect()->route('transfers.show', $id)->with('success', 'Penerimaan fisik dicatat atas akun Anda. Saldo Gudang tidak dikurangi lagi.');
    }

    public function receiveAll(Request $request, MaterialTransfer $transfer)
    {
        $data = $request->validate([
            'operation_token' => 'required|uuid',
            'notes' => 'nullable|string|max:2000',
            'lines' => 'required|array|min:1|max:30',
            'lines.*.line_id' => 'required|integer|distinct',
            'lines.*.quantity' => 'nullable|numeric|decimal:0,3|min:0|max:10000000',
            'signature_data' => 'nullable|string|max:3000000',
            'bukti_terima' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'use_sample_proof' => 'nullable|boolean',
        ]);
        $useSample = $request->boolean('use_sample_proof');
        if ($useSample && ! SampleMaterialProof::enabled()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['bukti_terima' => 'Contoh bukti hanya tersedia pada mode demo/testing.']);
        }
        RequiredProof::check($request, 'bukti_terima', 'Lampirkan bukti penerimaan.');
        $data['notes'] = trim((string) ($data['notes'] ?? '')) ?: 'Diterima tanpa catatan.';
        $signaturePath = SignatureStorage::storeBase64Png($data['signature_data'] ?? null, 'signatures/stb-in');
        $proofPath = $request->file('bukti_terima')?->store('stb-receipts', 'local');
        if (! $proofPath && $useSample) {
            $proofPath = 'stb-receipts/'.\Illuminate\Support\Str::uuid().'.png';
            Storage::disk('local')->put($proofPath, SampleMaterialProof::forTransferReceipt(
                $transfer,
                $request->user()->name,
                $data['lines']
            ));
        }
        try {
            $id = (new MaterialHandover($request->user()))->receiveAll(
                $transfer,
                $data['lines'],
                $data['notes'],
                $data['operation_token'],
                ['ttd_penerima_path' => $signaturePath, 'bukti_terima_path' => $proofPath]
            );
        } finally {
            if ($signaturePath && ! MaterialTransferReceipt::where('ttd_penerima_path', $signaturePath)->exists()) {
                Storage::disk('local')->delete($signaturePath);
            }
            if ($proofPath && ! MaterialTransferReceipt::where('bukti_terima_path', $proofPath)->exists()) {
                Storage::disk('local')->delete($proofPath);
            }
        }

        return redirect()->route('transfers.show', $id)->with('success', 'Penerimaan fisik bahan dicatat atas akun Anda. Saldo Gudang tidak dikurangi lagi.');
    }

    public function design(Request $request, Order $order)
    {
        Gate::authorize('sales.manage');
        $request->validate(['design' => 'required|file|mimes:jpg,jpeg,png,pdf|max:10240', 'version' => 'required|integer|min:1']);
        $path = $request->file('design')->store('draft-designs', 'local');
        abort_unless($path, 500, 'Desain belum berhasil disimpan.');
        try {
            $previous = DB::transaction(function () use ($request, $order, $path) {
                $order = Order::lockForUpdate()->findOrFail($order->id);
                abort_unless($order->type === 'custom' && $order->status === 'draft' && ! $order->current_agreement && $order->version === (int) $request->version, 422);
                $old = $order->draft_design_path;
                $order->update(['draft_design_path' => $path]);
                AuditEvent::create(['subject_type' => 'order', 'subject_id' => $order->id, 'action' => 'Desain draf diunggah',
                    'user_id' => $request->user()->id, 'data' => ['version' => $order->version]]);

                return $old;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }
        if ($previous && ! Agreement::where('design_path', $previous)->exists() && ! Order::where('draft_design_path', $previous)->exists()) {
            Storage::disk('local')->delete($previous);
        }

        return back()->with('success', 'Desain draf tersimpan. Cetak kesepakatan untuk persetujuan pelanggan.');
    }
}

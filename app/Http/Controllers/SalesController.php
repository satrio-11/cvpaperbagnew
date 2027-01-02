<?php

namespace App\Http\Controllers;

use App\Models\Agreement;
use App\Models\AuditEvent;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Shipment;
use App\Services\Sales;
use App\Support\CatalogReferenceSpec;
use App\Support\DesignReferenceSamples;
use App\Support\Format;
use App\Support\MaterialCatalog;
use App\Support\MaterialRecommendation;
use App\Support\OrderPricing;
use App\Support\SampleAgreementProof;
use App\Support\SampleDeliveryProof;
use App\Support\SamplePaymentProof;
use App\Support\ShippingTerms;
use App\Support\SignatureStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SalesController extends Controller
{
    public function index(Request $r)
    {
        Gate::authorize('sales.view');
        $r->validate(['q' => 'nullable|string|max:100']);
        $pembayaran = $r->input('pembayaran');
        $tindakLanjut = $r->input('tindak_lanjut');

        $query = Order::with(['lines.reservation', 'lines.item', 'payments', 'agreements', 'shipments', 'lines.productionRequest.workOrders'])
            ->when($r->filled('q'), fn ($q) => $q->where(fn ($q) => $q->where('number', 'like', '%'.$r->q.'%')->orWhere('title', 'like', '%'.$r->q.'%')))
            ->when(in_array($r->type, ['ready', 'custom']), fn ($q) => $q->where('type', $r->type))
            ->when(in_array($r->status, ['draft', 'confirmed', 'completed', 'cancelled']), fn ($q) => $q->where('status', $r->status))
            ->when($r->penerimaan === 'menunggu', fn ($q) => $q->where('status', 'confirmed')->whereHas('pendingReceipts'))
            ->when($r->sort === 'due',
                fn ($q) => $q->orderByRaw('due_date IS NULL ASC, due_date ASC'),
                fn ($q) => $q->orderBy('id', $r->sort === 'oldest' ? 'asc' : 'desc')
            );

        if (in_array($pembayaran, ['belum_bayar', 'dp', 'belum_lunas', 'lunas'], true) || in_array($tindakLanjut, ['sepakat', 'produksi', 'siap_serah'], true)) {
            $filtered = $query->get()->filter(function (Order $o) use ($pembayaran, $tindakLanjut) {
                if ($pembayaran === 'belum_bayar' && ($o->status === 'cancelled' || $o->paid > 0)) {
                    return false;
                }
                if ($pembayaran === 'dp' && ($o->status === 'cancelled' || $o->paid <= 0 || $o->outstanding <= 0)) {
                    return false;
                }
                if ($pembayaran === 'belum_lunas' && ($o->status === 'cancelled' || $o->outstanding <= 0)) {
                    return false;
                }
                if ($pembayaran === 'lunas' && ($o->status === 'cancelled' || $o->outstanding > 0 || $o->total <= 0)) {
                    return false;
                }
                if ($tindakLanjut === 'sepakat' && ! ($o->type === 'custom' && $o->status === 'draft' && ! $o->current_agreement)) {
                    return false;
                }
                if ($tindakLanjut === 'produksi' && ! ($o->type === 'custom' && $o->status === 'confirmed' && $o->available_to_ship <= 0 && $o->lines->sum('delivered') < $o->lines->sum('quantity'))) {
                    return false;
                }
                if ($tindakLanjut === 'siap_serah' && ! ($o->status === 'confirmed' && $o->outstanding === 0 && $o->available_to_ship > 0)) {
                    return false;
                }

                return true;
            })->values();

            $page = max(1, (int) $r->input('page', 1));
            $perPage = 10;
            $orders = new \Illuminate\Pagination\LengthAwarePaginator(
                $filtered->forPage($page, $perPage)->values(),
                $filtered->count(),
                $perPage,
                $page,
                ['path' => $r->url(), 'query' => $r->query()]
            );
        } else {
            $orders = $query->paginate(10)->withQueryString();
        }

        return view('sales.index', compact('orders'));
    }

    public function sampleReceiptProof(Request $request, Shipment $shipment)
    {
        Gate::authorize('sales.manage');
        abort_unless(SampleDeliveryProof::enabled(), 403);

        $shipment->load(['order', 'lines.orderLine', 'creator']);
        $receiver = trim((string) $request->query('receiver', $shipment->recipient)) ?: $shipment->recipient;
        $png = SampleDeliveryProof::forShipmentReceipt($shipment, $receiver);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="'.SampleDeliveryProof::filename('receipt', $shipment->number).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function confirmReceipt(Request $request, Shipment $shipment)
    {
        $companyDelivery = $shipment->order->delivery_method === 'delivery';
        $pickup = $shipment->order->delivery_method === 'pickup';
        Gate::authorize($pickup ? 'sales.ship' : 'sales.manage');
        $requiresProof = ! $pickup && ($companyDelivery || $shipment->requires_receipt);
        $useSample = $request->boolean('use_sample_proof');
        if ($useSample && ! SampleDeliveryProof::enabled()) {
            throw ValidationException::withMessages(['bukti_penerimaan' => 'Contoh bukti hanya tersedia pada mode demo/testing.']);
        }
        $data = $request->validate(['operation_token' => 'required|uuid', 'diterima_oleh' => 'required|string|max:150',
            'tanggal_diterima' => 'required|date_format:Y-m-d|before_or_equal:today|after_or_equal:'.($shipment->waktu_kirim?->toDateString() ?? '1900-01-01'),
            'sumber_konfirmasi' => ['nullable', Rule::in(array_keys(Shipment::confirmationSources($shipment->order->delivery_method)))],
            'bukti_penerimaan' => ($requiresProof && ! $useSample ? 'required' : 'nullable').'|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'use_sample_proof' => 'nullable|boolean',
            'catatan_penerimaan' => 'nullable|string|max:2000',
            'signature_data' => 'nullable|string|max:3000000'], [
                'tanggal_diterima.after_or_equal' => 'Tanggal penerimaan tidak boleh sebelum tanggal kirim.',
                'tanggal_diterima.before_or_equal' => 'Tanggal penerimaan tidak boleh setelah hari ini.',
                'bukti_penerimaan.mimes' => 'Unggah bukti JPG, PNG, atau PDF.',
            ]);
        $file = $request->file('bukti_penerimaan');
        $path = null;
        if ($file) {
            $path = $file->store('customer-receipts', 'local');
            if (! $path) {
                throw ValidationException::withMessages(['bukti_penerimaan' => 'Bukti belum tersimpan. Unggah kembali.']);
            }
        } elseif ($useSample) {
            $shipment->load(['order', 'lines.orderLine', 'creator']);
            $path = 'customer-receipts/'.\Illuminate\Support\Str::uuid().'.png';
            Storage::disk('local')->put($path, SampleDeliveryProof::forShipmentReceipt($shipment, $data['diterima_oleh']));
        }
        $signaturePath = null;
        try {
            $signaturePath = SignatureStorage::storeBase64Png($data['signature_data'] ?? null, 'signatures/sj-in');
            $data['sumber_konfirmasi'] ??= $companyDelivery || $pickup ? 'tanda_tangan' : 'lainnya';
            $id = (new Sales($request->user()))->confirmReceipt(
                $shipment,
                $data + ['bukti_penerimaan_path' => $path, 'ttd_penerima_path' => $signaturePath],
                $data['operation_token']
            );
        } finally {
            if ($path && ! Shipment::where('bukti_penerimaan_path', $path)->exists()) {
                Storage::disk('local')->delete($path);
            }
            if ($signaturePath && ! Shipment::where('ttd_penerima_path', $signaturePath)->exists()) {
                Storage::disk('local')->delete($signaturePath);
            }
        }

        $list = Arr::only((array) $request->query('list'), ['type', 'q', 'status', 'sort', 'penerimaan', 'page']);

        return redirect(route('orders.show', ['order' => $id, 'list' => $list]).'#retur-pelanggan')
            ->with('success', 'Penerimaan pelanggan tercatat.');
    }

    public function receiptProof(Shipment $shipment)
    {
        Gate::authorize($shipment->order->delivery_method === 'pickup' ? 'sales.fulfillment' : 'sales.private');
        $disk = Storage::disk('local');
        $path = $shipment->bukti_penerimaan_path;
        abort_unless($path && $disk->exists($path), 404);

        return $disk->download($path, $shipment->number.'-penerimaan.'.pathinfo($path, PATHINFO_EXTENSION),
            ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function create()
    {
        Gate::authorize('sales.manage');

        $referenceProducts = Item::where('kind', 'product')->where('active', true)->orderBy('name')->get();
        $handleOptions = $referenceProducts->toBase()->map(fn (Item $product) => $product->spesifikasi_bom['handle'] ?? null)
            ->merge(\App\Support\CatalogReferenceSpec::DEFAULT_HANDLES)
            ->merge(Item::where('kind', 'material')->where('active', true)->where('name', 'like', 'Tali %')->pluck('name'))
            ->filter(fn ($handle) => is_string($handle) && trim($handle) !== '')
            ->map(fn (string $handle) => trim($handle))->unique(fn (string $handle) => mb_strtolower($handle))->sort(SORT_NATURAL | SORT_FLAG_CASE);
        $customTariff = OrderPricing::tariff();

        $materialTypeMeta = MaterialCatalog::customTypeMeta();
        $materialGrammages = MaterialCatalog::customGrammages();

        return view('sales.create', ['customers' => Customer::orderBy('name')->get(),
            'products' => Item::where('kind', 'product')->where('active', true)->where('price', '>', 0)
                ->where(fn ($query) => $query->whereNull('catalog_source_id')
                    ->orWhere(fn ($imported) => $imported->whereNotNull('stock_verified_at')->whereNotNull('price_verified_at')))
                ->orderByRaw('CASE WHEN photo_path IS NULL THEN 1 ELSE 0 END')->orderBy('name')->get(),
            'referenceProducts' => $referenceProducts, 'handleOptions' => $handleOptions,
            'materialGrammages' => $materialGrammages,
            'materialTypeMeta' => $materialTypeMeta,
            'finishings' => \App\Support\CatalogReferenceSpec::DEFAULT_FINISHINGS,
            'customTariff' => $customTariff, 'customPriceMinimum' => OrderPricing::minimum($customTariff),
            'shippingPolicy' => ShippingTerms::policy(),
            'designSamplesEnabled' => DesignReferenceSamples::enabled(),
            'designSamples' => DesignReferenceSamples::enabled() ? DesignReferenceSamples::all() : [],
            'capacityMonths' => \App\Support\ProductionQueueSummary::capacityMonths(3)]);
    }

    public function store(Request $r)
    {
        Gate::authorize('sales.manage');
        $rules = ['operation_token' => 'required|uuid', 'type' => 'required|in:ready,custom', 'customer_id' => 'required|exists:pelanggan,id',
            'title' => 'nullable|string|max:150', 'due_date' => 'required|date|after_or_equal:today', 'notes' => 'nullable|string|max:3000']
            + $this->shippingRules();
        $rules += $r->type === 'custom' ? $this->customOrderRules($r)
            : ['lines' => 'required|array|min:1|max:20', 'lines.*.item_id' => 'required|distinct|exists:barang,id', 'lines.*.quantity' => 'required|integer|min:1|max:1000000'];
        $data = $r->validate($rules);

        $storedPaths = [];
        try {
            if ($data['type'] === 'custom') {
                $data['specification'] = $this->normalizeCustomSpecification($data['specification']);
                if ($r->input('material_source') === 'master') {
                    $this->assertRegisteredMaterial($data['specification']);
                }
                [$data['design_reference_files'], $storedPaths] = $this->storeDesignReferences($r, $data);
            }
            $id = (new Sales($r->user()))->create($data, $data['operation_token']);
        } catch (\Throwable $e) {
            foreach ($storedPaths as $path) {
                Storage::delete($path);
            }
            throw $e;
        }

        $message = $data['type'] === 'ready'
            ? 'Draf tersimpan. Setelah dana diterima dan stok cukup, pilih Catat pembayaran & sahkan untuk meneruskan pesanan ke Barang keluar.'
            : 'Pesanan tersimpan. Lanjutkan melalui panel tindakan di bawah.';

        return redirect()->route('orders.show', $id)->with('success', $message);
    }

    public function show(Order $order)
    {
        Gate::authorize('order.read', $order);
        if (auth()->user()->can('production.manage') && ! auth()->user()->can('sales.private')) {
            $order->load([
                'referenceProduct',
                'lines.item',
                'lines.productionRequest.workOrders.stages.submissions',
                'lines.productionRequest.workOrders.materials.transferLines.receipts',
                'lines.productionRequest.workOrders.outputHandovers.receipts',
                'agreements',
                'revisions',
            ]);
            $need = $order->lines->map->productionRequest->filter()->first();
            if ($need) {
                return app(ProductionController::class)->renderNeed($need, $order);
            }
        }
        $order->load([
            'referenceProduct',
            'lines.item',
            'lines.reservation',
            'lines.productionRequest.workOrders.stages.submissions',
            'lines.productionRequest.workOrders.materialTransfers.lines.receipts',
            'lines.productionRequest.workOrders.outputHandovers.receipts',
            'lines.productionRequest.workOrders.materials.transferLines.receipts',
            'lines.productionRequest.workOrders.materials.additions',
            'agreements',
            'payments.creator',
            'payments.verifier',
            'shipments.creator',
            'shipments.lines.orderLine',
            'revisions',
        ]);
        $events = AuditEvent::with('user')->where('subject_type', 'order')->where('subject_id', $order->id)->latest()->get();

        $queueSummary = $order->type === 'custom' && $order->status !== 'completed' && $order->status !== 'cancelled'
            ? \App\Support\ProductionQueueSummary::current()
            : null;

        return view('sales.show', ['order' => $order, 'events' => $events,
            'queueSummary' => $queueSummary,
            'materialGrammages' => $order->type === 'custom' ? MaterialCatalog::customGrammages() : [],
            'materialTypeMeta' => $order->type === 'custom' ? MaterialCatalog::customTypeMeta() : [],
            'shippingPolicy' => Gate::allows('sales.manage') ? ShippingTerms::policy() : []]);
    }

    public function action(Request $r, Order $order, string $action)
    {
        Gate::authorize('sales.manage');
        $r->validate(['operation_token' => 'required|uuid']);
        $service = new Sales($r->user());
        $token = $r->operation_token;
        switch ($action) {
            case 'issue-pickup':
                $service->issuePickupAuthorization($order, $token);

                return back()->with('success', 'Otorisasi pengambilan tersedia untuk dicetak.');
            case 'confirm':
                $service->confirm($order, $token);
                if ($order->type === 'ready') {
                    return back()->with('success', 'Pesanan disahkan. Gudang dapat mencarinya di Barang keluar.');
                }
                break;
            case 'wait-stock':
                $d = $r->validate(['reason' => 'required|string|min:5|max:2000']);
                $service->waitStock($order, $d['reason'], $token);
                break;
            case 'adjust-ready':
                $d = $r->validate(['reason' => 'required|string|min:5|max:2000', 'lines' => 'required|array|min:1|max:20',
                    'lines.*.line_id' => 'required|integer|distinct', 'lines.*.quantity' => 'required|integer|min:1|max:1000000']);
                $service->adjustReady($order, $d['lines'], $d['reason'], $token);
                break;
            case 'cancel':
                $d = $r->validate(['reason' => 'required|string|min:5|max:2000']);
                $service->cancel($order, $d['reason'], $token);
                break;
            case 'revise-shipping':
                $d = $r->validate($this->shippingRules() + ['disetujui_pelanggan' => 'accepted', 'reason' => 'required|string|min:5|max:2000']);
                $service->reviseShipping($order, $d, $token);

                return back()->with('success', 'Revisi pengiriman dan saldo tagihan telah diperbarui.');
            case 'revise-order':
                $rules = ['reason' => 'required|string|min:5|max:2000', 'notes' => 'nullable|string|max:3000', 'wait_stock' => 'nullable|boolean'];
                if ($order->type === 'ready' && $order->status === 'draft') {
                    $rules += ['lines' => 'required|array|min:1|max:20', 'lines.*.line_id' => 'required|integer|distinct', 'lines.*.quantity' => 'required|integer|min:1|max:1000000'];
                }
                if (in_array($order->status, ['draft', 'confirmed'], true) && $order->shipments->isEmpty()) {
                    $rules += $this->shippingRules() + [
                        'due_date' => 'required|date|after_or_equal:today',
                        'disetujui_pelanggan' => 'accepted',
                    ];
                }
                $d = $r->validate($rules);
                $service->reviseOrder($order, $d, $token);

                return back()->with('success', 'Revisi pesanan tersimpan.');
            case 'agreement':
                $useSample = $r->boolean('use_sample_proof');
                if ($useSample && ! SampleAgreementProof::enabled()) {
                    throw ValidationException::withMessages(['proof' => 'Contoh bukti hanya tersedia pada mode demo/testing.']);
                }
                $d = $r->validate([
                    'channel' => 'required|in:WhatsApp,Email,Tatap muka',
                    'contact' => 'required|string|max:150',
                    'agreed_at' => 'required|date|before_or_equal:now',
                    'proof' => ($useSample ? 'nullable' : 'required').'|file|mimes:jpg,jpeg,png,pdf|max:5120',
                    'use_sample_proof' => 'nullable|boolean',
                    'use_design_reference' => 'nullable|boolean',
                    'design' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:10240',
                ]);
                try {
                    if ($r->file('proof')) {
                        $d['proof_path'] = $r->file('proof')->store('agreements');
                    } elseif ($useSample) {
                        $order->load(['lines', 'payments']);
                        $d['proof_path'] = 'agreements/'.\Illuminate\Support\Str::uuid().'.png';
                        Storage::put($d['proof_path'], SampleAgreementProof::generatePng($order));
                    }

                    $refDesignPath = null;
                    if ($r->boolean('use_design_reference') && ! $r->file('design')) {
                        $firstRef = $order->designReferences()['files'][0] ?? null;
                        if ($firstRef && Storage::exists($firstRef['path'])) {
                            $ext = pathinfo($firstRef['path'], PATHINFO_EXTENSION) ?: 'png';
                            $copyPath = 'designs/'.\Illuminate\Support\Str::uuid().'.'.$ext;
                            Storage::copy($firstRef['path'], $copyPath);
                            $refDesignPath = $copyPath;
                        }
                    }

                    $d['design_path'] = $r->file('design')?->store('designs') ?? $refDesignPath ?? $order->draft_design_path ?? $d['proof_path'];
                    if (! $d['proof_path'] || ! $d['design_path']) {
                        throw ValidationException::withMessages(['proof' => 'Bukti atau desain belum tersimpan. Unggah kembali.']);
                    }
                    $service->agreement($order, $d, $token);
                } finally {
                    foreach (array_unique(array_filter([$d['proof_path'] ?? null, $d['design_path'] ?? null])) as $path) {
                        if (! Agreement::where('proof_path', $path)->orWhere('design_path', $path)->exists()
                            && ! Order::where('draft_design_path', $path)->exists()) {
                            Storage::delete($path);
                        }
                    }
                }
                $fresh = $order->fresh()->load(['lines.item', 'payments', 'agreements']);
                if ($fresh->status === 'draft' && $fresh->paid >= $fresh->confirmation_amount && $fresh->current_agreement) {
                    $service->confirm($order, (string) \Illuminate\Support\Str::uuid());

                    return back()->with('success', 'Kesepakatan tersimpan dan pesanan otomatis diteruskan ke Produksi.');
                }

                return back()->with('success', 'Kesepakatan tersimpan. Lanjutkan pencatatan DP minimum.');
            case 'revise':
                $d = $r->validate(['reason' => 'required|string|min:5|max:2000', 'specification.material' => 'required|string|max:150',
                    'specification.dimensions' => 'required|string|max:100', 'specification.print' => 'required|string|max:200',
                    'specification.handle' => 'required|string|max:100', 'specification.finishing' => 'required|string|max:200',
                    'specification.grammage' => 'required|integer|min:50|max:600', 'quantity' => 'required|integer|min:1|max:1000000',
                    'unit_price' => 'required|integer|min:1', 'due_date' => 'required|date|after_or_equal:today']);
                if ($r->input('material_source') === 'master') {
                    $this->assertRegisteredMaterial($d['specification']);
                }
                $service->revise($order, $d, $token);

                return back()->with('success', 'Revisi tersimpan. Catat kesepakatan baru dengan pelanggan.');
            case 'payment': return $this->recordPayment($r, $order, $service, $token);
            default: abort(404);
        }

        return back()->with('success', 'Tindakan tersimpan dan riwayat telah diperbarui.');
    }

    private function shippingRules(): array
    {
        return ['delivery_method' => ['required', Rule::in(array_keys(ShippingTerms::ACTIVE_METHODS))], 'address' => 'nullable|string|max:2000',
            'ongkos_kirim' => 'nullable|integer|min:0|max:1000000000'];
    }

    private function customOrderRules(Request $request): array
    {
        $specInput = (array) $request->input('specification', []);
        $hasSplitDims = array_key_exists('length_cm', $specInput) || array_key_exists('width_cm', $specInput) || array_key_exists('height_cm', $specInput);
        $hasSplitPrint = array_key_exists('print_type', $specInput) || array_key_exists('print_color', $specInput);
        $reference = ! empty($request->input('produk_acuan_id'))
            ? Item::whereKey($request->input('produk_acuan_id'))->where('kind', 'product')->first()
            : null;
        $matName = (string) ($specInput['material'] ?? '');
        $matDef = MaterialCatalog::TYPES[$matName] ?? null;
        $materialIsBox = ($matDef['category'] ?? null) === 'packaging' || str_contains(mb_strtolower($matName), 'box');
        $handleRequired = ! $materialIsBox && (! $reference || CatalogReferenceSpec::usesHandle($reference));

        $rules = [
            'quantity' => 'required|integer|min:1|max:1000000',
            'unit_price' => 'required|integer|min:1',
            'produk_acuan_id' => ['nullable', 'integer', Rule::exists('barang', 'id')->where('kind', 'product')->where('active', true)],
            'specification.material' => 'required|string|max:150',
            'specification.grammage' => 'required|integer|min:50|max:600',
            'specification.handle' => ($handleRequired ? 'required' : 'nullable').'|string|max:100',
            'specification.finishing' => 'required|string|max:200',
            'design_notes' => 'nullable|string|max:1000',
            'design_references' => 'nullable|array|max:6',
            'design_references.*' => 'file|mimes:jpg,jpeg,png,pdf|max:5120',
            'sample_references' => 'nullable|array|max:4',
            'sample_references.*' => ['string', Rule::in(DesignReferenceSamples::keys())],
        ];

        $rules += $hasSplitDims
            ? [
                'specification.length_cm' => 'required|numeric|gt:0|max:500',
                'specification.width_cm' => 'required|numeric|gt:0|max:500',
                'specification.height_cm' => 'required|numeric|gt:0|max:500',
            ]
            : ['specification.dimensions' => 'required|string|max:100'];

        $rules += $hasSplitPrint
            ? [
                'specification.print_type' => 'required|string|max:120',
                'specification.print_color' => 'nullable|string|max:80',
            ]
            : ['specification.print' => 'required|string|max:200'];

        return $rules;
    }

    private function normalizeCustomSpecification(array $spec): array
    {
        $dimensions = isset($spec['length_cm'], $spec['width_cm'], $spec['height_cm'])
            ? CatalogReferenceSpec::formatDimensions($spec['length_cm'], $spec['width_cm'], $spec['height_cm'])
            : trim((string) ($spec['dimensions'] ?? ''));

        $print = isset($spec['print_type'])
            ? CatalogReferenceSpec::formatPrint((string) $spec['print_type'], $spec['print_color'] ?? null)
            : trim((string) ($spec['print'] ?? ''));

        $handle = trim((string) ($spec['handle'] ?? '')) ?: 'Tanpa tali';

        return [
            'material' => trim((string) ($spec['material'] ?? '')),
            'grammage' => (int) ($spec['grammage'] ?? 0),
            'dimensions' => $dimensions,
            'print' => $print,
            'handle' => $handle,
            'finishing' => trim((string) ($spec['finishing'] ?? '')),
        ];
    }

    private function assertRegisteredMaterial(array $spec): void
    {
        $material = trim((string) ($spec['material'] ?? ''));
        $grammage = (int) ($spec['grammage'] ?? 0);
        if (! MaterialCatalog::findPrimary($material, $grammage)) {
            throw ValidationException::withMessages([
                'specification.grammage' => 'Kombinasi bahan "'.$material.'" '.$grammage.' gsm belum terdaftar pada master bahan baku. Hubungi Kepala Gudang untuk melengkapi master bahan terlebih dahulu.',
            ]);
        }
    }

    /**
     * @return array{0: array<int, array<string, string>>, 1: array<int, string>}
     */
    private function storeDesignReferences(Request $request, array $data): array
    {
        $uploaded = $request->file('design_references', []);
        $samples = array_values(array_unique(array_filter($data['sample_references'] ?? [])));

        if (! empty($samples) && ! DesignReferenceSamples::enabled()) {
            throw ValidationException::withMessages([
                'sample_references' => 'Contoh referensi hanya tersedia saat mode Expo/demo aktif.',
            ]);
        }

        if (count($uploaded) + count($samples) > 6) {
            throw ValidationException::withMessages([
                'design_references' => 'Maksimal 6 berkas referensi desain per pesanan.',
            ]);
        }

        $files = [];
        $storedPaths = [];

        foreach ($uploaded as $file) {
            $path = $file->store('design-references');
            if (! $path) {
                throw ValidationException::withMessages(['design_references' => 'Berkas referensi belum berhasil disimpan. Coba ulangi.']);
            }
            $storedPaths[] = $path;
            $files[] = [
                'path' => $path,
                'name' => $file->getClientOriginalName(),
                'mime' => $file->getMimeType() ?: 'application/octet-stream',
                'source' => 'upload',
                'label' => $file->getClientOriginalName(),
            ];
        }

        foreach ($samples as $key) {
            $meta = DesignReferenceSamples::find($key);
            $diskPath = DesignReferenceSamples::diskPath($key);
            if (! $meta || ! $diskPath) {
                throw ValidationException::withMessages(['sample_references' => 'Contoh referensi tidak ditemukan.']);
            }
            $path = 'design-references/'.\Illuminate\Support\Str::uuid().'.png';
            Storage::put($path, file_get_contents($diskPath));
            $storedPaths[] = $path;
            $files[] = [
                'path' => $path,
                'name' => $meta['filename'],
                'mime' => $meta['mime'],
                'source' => 'sample',
                'label' => $meta['label'],
            ];
        }

        return [$files, $storedPaths];
    }

    public function sampleAgreementProof(Order $order)
    {
        Gate::authorize('sales.manage');
        abort_unless(SampleAgreementProof::enabled(), 403);
        abort_unless($order->type === 'custom', 404);

        $order->load(['lines', 'payments']);
        $png = SampleAgreementProof::generatePng($order);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="'.SampleAgreementProof::filename($order).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function samplePaymentProof(Request $request, Order $order)
    {
        Gate::authorize('sales.manage');
        abort_unless(SamplePaymentProof::enabled(), 403);

        $order->load('payments');
        $defaultAmount = $order->type === 'custom' && $order->paid < $order->confirmation_amount
            ? max(1, $order->confirmation_amount - $order->paid)
            : max(1, $order->outstanding);
        $data = $request->validate([
            'amount' => 'nullable|integer|min:1|max:100000000000',
            'method' => 'nullable|in:cash,transfer',
        ]);
        $amount = (int) ($data['amount'] ?? $defaultAmount);
        $method = $data['method'] ?? 'transfer';
        $png = SamplePaymentProof::generatePng($order, $amount, $method);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="'.SamplePaymentProof::filename($order, $method).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function recordPayment(Request $r, Order $order, Sales $service, string $token)
    {
        $d = $r->validate([
            'amount' => 'required|integer|min:1|max:100000000000',
            'kind' => 'required|in:receipt,refund',
            'intent' => 'nullable|in:pending,received,confirm_order',
            'confirmation_token' => 'nullable|uuid',
            'method' => 'required|in:cash,transfer',
            'reference' => 'nullable|string|min:3|max:150',
            'use_sample_proof' => 'nullable|boolean',
            'notes' => 'nullable|required_if:kind,refund|string|min:5|max:2000',
            'proof' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);
        $intent = $d['intent'] ?? 'received';
        if ($intent === 'confirm_order' && ($d['kind'] !== 'receipt' || $order->type !== 'ready')) {
            throw ValidationException::withMessages(['operation' => 'Catat dan sahkan hanya tersedia untuk penerimaan Ready Stock.']);
        }
        $useSample = $r->boolean('use_sample_proof');
        if ($useSample && ! SamplePaymentProof::enabled()) {
            throw ValidationException::withMessages(['proof' => 'Contoh bukti pembayaran hanya tersedia pada mode demo/testing.']);
        }
        $proof = $r->file('proof');
        if ($d['kind'] === 'receipt' && ! $proof && ! $useSample) {
            throw ValidationException::withMessages(['proof' => 'Bukti pembayaran wajib dilampirkan.']);
        }

        $d['proof_path'] = null;
        if ($proof) {
            $d['proof_path'] = $proof->store('payments');
            if (! $d['proof_path']) {
                throw ValidationException::withMessages(['proof' => 'Bukti pembayaran belum berhasil disimpan. Coba ulangi.']);
            }
        } elseif ($useSample) {
            $path = 'payments/'.\Illuminate\Support\Str::uuid().'.png';
            Storage::put($path, SamplePaymentProof::generatePng($order, (int) $d['amount'], $d['method']));
            $d['proof_path'] = $path;
        }

        $confirmed = $intent !== 'pending';
        try {
            $service->payment($order, $d, $token, $confirmed);
        } finally {
            if ($d['proof_path'] && ! $order->payments()->where('proof_path', $d['proof_path'])->exists()) {
                Storage::delete($d['proof_path']);
            }
        }

        $fresh = $order->fresh()->load(['lines.item', 'payments', 'agreements']);
        $shouldAutoConfirm = $d['kind'] === 'receipt'
            && $confirmed
            && $fresh->status === 'draft'
            && $fresh->paid >= $fresh->confirmation_amount
            && ($fresh->type === 'custom'
                ? (bool) $fresh->current_agreement
                : $fresh->lines->every(fn ($line) => $line->item->available >= $line->quantity));

        if ($intent === 'confirm_order' || $shouldAutoConfirm) {
            $confirmToken = $d['confirmation_token'] ?? (string) \Illuminate\Support\Str::uuid();
            try {
                $service->confirm($order, $confirmToken);
            } catch (ValidationException $e) {
                return back()->with('success', 'Pembayaran diterima dan tersimpan. Pengesahan perlu ditindaklanjuti.')->withErrors($e->errors());
            }

            return back()->with('success', $fresh->type === 'ready'
                ? 'Pembayaran diterima dan pesanan disahkan. Gudang dapat memproses di Barang keluar.'
                : 'Pembayaran diterima dan pesanan disahkan. Produksi dapat merencanakan SPK.');
        }

        $message = match (true) {
            $d['kind'] === 'refund' => 'Refund tercatat. Saldo pembayaran diperbarui.',
            $intent === 'pending' => 'Bukti tersimpan dan menunggu konfirmasi Penjualan.',
            $fresh->type === 'ready' && $fresh->status === 'draft' && $fresh->paid >= $fresh->confirmation_amount
                => 'Pembayaran tercatat. Stok belum cukup untuk mengesahkan pesanan.',
            $fresh->type === 'custom' && $fresh->status === 'draft' && $fresh->paid >= $fresh->confirmation_amount && ! $fresh->current_agreement
                => 'Pembayaran tercatat. Catat kesepakatan desain untuk melanjutkan ke Produksi.',
            default => 'Pembayaran diterima dan tercatat.',
        };

        return back()->with('success', $message);
    }

    public function verify(Request $r, Payment $payment)
    {
        $d = $r->validate(['operation_token' => 'required|uuid', 'decision' => 'required|in:accept,reject',
            'note' => 'nullable|required_if:decision,reject|string|min:5|max:2000']);
        (new Sales($r->user()))->verify($payment, $d['decision'] === 'accept', $d['operation_token'], $d['note'] ?? null);

        return back()->with('success', $d['decision'] === 'accept' ? 'Konfirmasi pembayaran tersimpan.' : 'Bukti pembayaran ditolak.');
    }

    public function payments(Request $r)
    {
        $d = $r->validate(['status' => 'nullable|in:pending,verified,rejected', 'q' => 'nullable|string|max:100']);
        $payments = Payment::with(['order.payments', 'creator', 'verifier'])
            ->when($d['q'] ?? null, fn ($q, $value) => $q->whereHas('order', fn ($order) => $order->where('number', 'like', '%'.$value.'%')))
            ->when($d['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->latest('id')->paginate(10)->withQueryString();
        $summary = [
            'pending' => Payment::where('status', 'pending')->count(),
            'verified' => Payment::where('status', 'verified')->count(),
            'rejected' => Payment::where('status', 'rejected')->count(),
        ];

        return view('sales.payments', compact('payments', 'summary'));
    }

    public function attachment(Request $request, string $kind, int $id)
    {
        if ($kind === 'payment') {
            abort_unless(Gate::any(['payments.view', 'payments.verify']), 403);
            $path = Payment::findOrFail($id)->proof_path;
        } elseif ($kind === 'draft-design') {
            $order = Order::findOrFail($id);
            Gate::authorize('order.design', $order);
            $path = $order->draft_design_path;
        } elseif ($kind === 'design-reference') {
            $order = Order::findOrFail($id);
            Gate::authorize('order.design', $order);
            $index = (int) $request->query('index', -1);
            $path = $order->designReferences()['files'][$index]['path'] ?? null;
        } elseif ($kind === 'discrepancy') {
            Gate::authorize('transfers.view');
            $line = \App\Models\MaterialTransferLine::with('transfer.workOrder')->findOrFail($id);
            Gate::authorize('work.read', $line->transfer->workOrder);
            $path = $line->discrepancy_proof_path;
        } elseif ($kind === 'shipment-dispatch-sig') {
            Gate::authorize('sales.fulfillment');
            $path = Shipment::findOrFail($id)->ttd_gudang_path;
        } elseif ($kind === 'shipment-dispatch-proof') {
            Gate::authorize('sales.fulfillment');
            $path = Shipment::findOrFail($id)->bukti_keluar_path;
        } elseif ($kind === 'shipment-receipt-sig') {
            Gate::authorize('sales.fulfillment');
            $path = Shipment::findOrFail($id)->ttd_penerima_path;
        } elseif ($kind === 'shipment-receipt-proof') {
            Gate::authorize('sales.fulfillment');
            $path = Shipment::findOrFail($id)->bukti_penerimaan_path;
        } elseif ($kind === 'delivery-dispatch-proof' || $kind === 'delivery-dispatch-sig') {
            Gate::authorize('transfers.view');
            $delivery = \App\Models\MaterialDelivery::with(['items.workOrder', 'transfers.workOrder'])->findOrFail($id);
            if ($request->user()->role === 'operator') {
                $allowed = $delivery->items->contains(fn ($r) => (int) ($r->workOrder?->operator_id) === (int) $request->user()->id)
                    || $delivery->transfers->contains(fn ($t) => (int) ($t->workOrder?->operator_id) === (int) $request->user()->id);
                abort_unless($allowed, 403);
            }
            $path = $kind === 'delivery-dispatch-sig' ? $delivery->ttd_pengirim_path : $delivery->bukti_keluar_path;
        } elseif ($kind === 'transfer-dispatch-proof') {
            Gate::authorize('transfers.view');
            $transfer = \App\Models\MaterialTransfer::with('workOrder')->findOrFail($id);
            Gate::authorize('work.read', $transfer->workOrder);
            $path = $transfer->bukti_keluar_path;
        } elseif ($kind === 'transfer-sender-sig') {
            Gate::authorize('transfers.view');
            $transfer = \App\Models\MaterialTransfer::with('workOrder')->findOrFail($id);
            Gate::authorize('work.read', $transfer->workOrder);
            $path = $transfer->ttd_pengirim_path;
        } elseif ($kind === 'transfer-receipt-sig') {
            Gate::authorize('transfers.view');
            $receipt = \App\Models\MaterialTransferReceipt::with('line.transfer.workOrder')->findOrFail($id);
            Gate::authorize('work.read', $receipt->line->transfer->workOrder);
            $path = $receipt->ttd_penerima_path;
        } elseif ($kind === 'transfer-receipt-proof') {
            Gate::authorize('transfers.view');
            $receipt = \App\Models\MaterialTransferReceipt::with('line.transfer.workOrder')->findOrFail($id);
            Gate::authorize('work.read', $receipt->line->transfer->workOrder);
            $path = $receipt->bukti_terima_path;
        } elseif ($kind === 'handover-sender-sig') {
            $handover = \App\Models\OutputHandover::with('workOrder')->findOrFail($id);
            Gate::authorize('work.read', $handover->workOrder);
            $path = $handover->ttd_pengirim_path;
        } elseif ($kind === 'handover-proof') {
            $handover = \App\Models\OutputHandover::with('workOrder')->findOrFail($id);
            Gate::authorize('work.read', $handover->workOrder);
            $path = $handover->bukti_serah_path;
        } elseif ($kind === 'handover-receipt-sig') {
            $receipt = \App\Models\OutputReceipt::with('handover.workOrder')->findOrFail($id);
            abort_unless($receipt->handover?->workOrder, 404);
            Gate::authorize('work.read', $receipt->handover->workOrder);
            $path = $receipt->ttd_penerima_path;
        } elseif ($kind === 'handover-receipt-proof') {
            $receipt = \App\Models\OutputReceipt::with('handover.workOrder')->findOrFail($id);
            abort_unless($receipt->handover?->workOrder, 404);
            Gate::authorize('work.read', $receipt->handover->workOrder);
            $path = $receipt->bukti_terima_path;
        } elseif ($kind === 'return-sender-sig') {
            Gate::authorize('transfers.view');
            $return = \App\Models\MaterialReturn::with('workOrder')->findOrFail($id);
            Gate::authorize('work.read', $return->workOrder);
            $path = $return->ttd_pengirim_path;
        } elseif ($kind === 'return-request-proof') {
            Gate::authorize('transfers.view');
            $return = \App\Models\MaterialReturn::with('workOrder')->findOrFail($id);
            Gate::authorize('work.read', $return->workOrder);
            $path = $return->bukti_kirim_path;
        } elseif ($kind === 'return-receipt-sig') {
            Gate::authorize('transfers.view');
            $receipt = \App\Models\MaterialReturnReceipt::with('line.materialReturn.workOrder')->findOrFail($id);
            Gate::authorize('work.read', $receipt->line->materialReturn->workOrder);
            $path = $receipt->ttd_penerima_path;
        } elseif ($kind === 'return-receipt-proof') {
            Gate::authorize('transfers.view');
            $receipt = \App\Models\MaterialReturnReceipt::with('line.materialReturn.workOrder')->findOrFail($id);
            Gate::authorize('work.read', $receipt->line->materialReturn->workOrder);
            $path = $receipt->bukti_terima_path;
        } elseif ($kind === 'submission-proof') {
            Gate::authorize('production.view');
            $submission = \App\Models\QcSubmission::with('stage.workOrder')->findOrFail($id);
            Gate::authorize('work.read', $submission->stage->workOrder);
            $path = $submission->bukti_pengajuan_path;
        } elseif ($kind === 'qc-proof') {
            Gate::authorize('production.view');
            $inspection = \App\Models\QcInspection::with('submission.stage.workOrder')->findOrFail($id);
            abort_unless($inspection->submission?->stage?->workOrder, 404);
            Gate::authorize('work.read', $inspection->submission->stage->workOrder);
            $path = $inspection->bukti_qc_path;
        } else {
            $agreement = Agreement::findOrFail($id);
            if ($kind === 'proof') {
                Gate::authorize('sales.private');
                $path = $agreement->proof_path;
            } elseif ($kind === 'design') {
                Gate::authorize('agreement.design', $agreement);
                $path = $agreement->design_path;
            } else {
                abort(404);
            }
        }
        abort_unless($path && Storage::exists($path), 404);

        $previewable = [
            'payment',
            'proof',
            'design',
            'draft-design',
            'design-reference',
            'discrepancy',
            'shipment-dispatch-sig',
            'shipment-dispatch-proof',
            'shipment-receipt-sig',
            'shipment-receipt-proof',
            'delivery-dispatch-proof',
            'delivery-dispatch-sig',
            'transfer-dispatch-proof',
            'transfer-sender-sig',
            'transfer-receipt-sig',
            'transfer-receipt-proof',
            'handover-sender-sig',
            'handover-receipt-sig',
            'handover-receipt-proof',
            'return-sender-sig',
            'return-request-proof',
            'return-receipt-sig',
            'return-receipt-proof',
            'qc-proof',
            'submission-proof',
            'handover-proof',
        ];
        if (in_array($kind, $previewable, true) && $request->boolean('preview')) {
            $mime = Storage::mimeType($path);
            abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true), 404);

            return Storage::response($path, null, ['Content-Type' => $mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
        }

        return Storage::download($path);
    }
}

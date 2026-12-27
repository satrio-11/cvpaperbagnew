<?php

namespace App\Http\Controllers;

use App\Models\Agreement;
use App\Models\AuditEvent;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Shipment;
use App\Models\ScheduleSlot;
use App\Services\Sales;
use App\Support\MaterialRecommendation;
use App\Support\CustomSpecification;
use App\Support\ShippingTerms;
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
        $orders = Order::with(['lines.reservation', 'lines.item', 'payments', 'agreements', 'shipments'])
            ->when($r->filled('q'), fn ($q) => $q->where(fn ($q) => $q->where('number', 'like', '%'.$r->q.'%')->orWhere('title', 'like', '%'.$r->q.'%')))
            ->when(in_array($r->type, ['ready', 'custom']), fn ($q) => $q->where('type', $r->type))
            ->when(in_array($r->status, ['draft', 'confirmed', 'completed', 'cancelled']), fn ($q) => $q->where('status', $r->status))
            ->when($r->penerimaan === 'menunggu', fn ($q) => $q->where('status', 'confirmed')->whereHas('pendingReceipts'))
            ->orderBy(match ($r->sort) {
                'due' => 'due_date',default => 'id'
            }, $r->sort === 'oldest' || $r->sort === 'due' ? 'asc' : 'desc')->paginate(10)->withQueryString();

        return view('sales.index', compact('orders'));
    }

    public function confirmReceipt(Request $request, Shipment $shipment)
    {
        $companyDelivery = $shipment->order->delivery_method === 'delivery';
        $pickup = $shipment->order->delivery_method === 'pickup';
        Gate::authorize($pickup ? 'warehouse.execute' : 'sales.manage');
        $data = $request->validate(['operation_token' => 'required|uuid', 'diterima_oleh' => 'required|string|max:150',
            'tanggal_diterima' => 'required|date_format:Y-m-d|before_or_equal:today|after_or_equal:'.($shipment->waktu_kirim?->toDateString() ?? '1900-01-01'),
            'sumber_konfirmasi' => ['nullable', Rule::in(array_keys(Shipment::confirmationSources($shipment->order->delivery_method)))],
            'bukti_penerimaan' => ($shipment->receipt_evidence_required || (! $pickup && ($companyDelivery || $shipment->requires_receipt))
                ? 'required' : 'nullable').'|file|mimes:jpg,jpeg,png,pdf|max:5120', 'catatan_penerimaan' => 'nullable|string|max:2000'], [
                'tanggal_diterima.after_or_equal' => 'Tanggal penerimaan tidak boleh sebelum tanggal kirim.',
                'tanggal_diterima.before_or_equal' => 'Tanggal penerimaan tidak boleh setelah hari ini.',
                'bukti_penerimaan.mimes' => 'Unggah bukti JPG, PNG, atau PDF.',
            ]);
        $file = $request->file('bukti_penerimaan');
        $path = $file?->store('customer-receipts', 'local');
        if ($file && ! $path) {
            throw ValidationException::withMessages(['bukti_penerimaan' => 'Bukti belum tersimpan. Unggah kembali.']);
        }
        try {
            $data['sumber_konfirmasi'] ??= $companyDelivery || $pickup ? 'tanda_tangan' : 'lainnya';
            $id = (new Sales($request->user()))->confirmReceipt($shipment, $data + ['bukti_penerimaan_path' => $path], $data['operation_token']);
        } finally {
            if ($path && ! Shipment::where('bukti_penerimaan_path', $path)->exists()) {
                Storage::disk('local')->delete($path);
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

        return view('sales.create', ['customers' => Customer::orderBy('name')->get(),
            'products' => Item::where('kind', 'product')->where('active', true)->where('price', '>', 0)
                ->where(fn ($query) => $query->whereNull('catalog_source_id')
                    ->orWhere(fn ($imported) => $imported->whereNotNull('stock_verified_at')->whereNotNull('price_verified_at')))
                ->orderByRaw('CASE WHEN photo_path IS NULL THEN 1 ELSE 0 END')->orderBy('name')->get(),
            'referenceProducts' => Item::where('kind', 'product')->where('active', true)->orderBy('name')->get(),
            'shippingPolicy' => ShippingTerms::policy(), 'specificationVariants' => CustomSpecification::variants()]);
    }

    public function store(Request $r)
    {
        Gate::authorize('sales.manage');
        $rules = ['operation_token' => 'required|uuid', 'type' => 'required|in:ready,custom', 'customer_id' => 'required|exists:customers,id',
            'title' => 'required|string|max:150', 'due_date' => 'required|date|after_or_equal:today', 'notes' => 'nullable|string|max:3000']
            + $this->shippingRules();
        $rules += $r->type === 'custom' ? ['quantity' => 'required|integer|min:1|max:1000000', 'unit_price' => 'required|integer',
            'produk_acuan_id' => ['nullable', 'integer', Rule::exists('items', 'id')->where('kind', 'product')->where('active', true)],
        ] + MaterialRecommendation::specificationRules('specification')
            : ['lines' => 'required|array|min:1|max:20', 'lines.*.item_id' => 'required|distinct|exists:items,id', 'lines.*.quantity' => 'required|integer|min:1|max:1000000'];
        $data = $r->validate($rules);
        if ($data['type'] === 'custom') {
            $data['specification'] = CustomSpecification::snapshot($data['specification'], (int) ($data['produk_acuan_id'] ?? 0) ?: null);
        }
        $id = (new Sales($r->user()))->create($data, $data['operation_token']);

        $message = $data['type'] === 'ready'
            ? 'Draf tersimpan. Setelah dana diterima dan stok cukup, pilih Catat pembayaran & sahkan untuk meneruskan pesanan ke Barang keluar.'
            : 'Pesanan tersimpan. Lanjutkan melalui panel tindakan di bawah.';

        return redirect()->route('orders.show', $id)->with('success', $message);
    }

    public function show(Order $order)
    {
        Gate::authorize('order.read', $order);
        $order->load(['referenceProduct', 'lines.item', 'lines.reservation', 'lines.productionRequest.workOrders.stages.submissions', 'agreements', 'payments.creator', 'payments.verifier', 'shipments.lines.orderLine', 'revisions']);
        $events = AuditEvent::with('user')->where('subject_type', 'order')->where('subject_id', $order->id)->latest()->get();

        return view('sales.show', ['order' => $order, 'events' => $events,
            'shippingPolicy' => Gate::allows('sales.manage') ? ShippingTerms::policy() : [],
            'schedule' => $order->type === 'custom' ? ScheduleSlot::confirmedFor($order) : null,
            'readyProducts' => Gate::allows('sales.manage') && $order->can_convert_to_ready
                ? Item::where('kind', 'product')->where('active', true)->where('price', '>', 0)->orderBy('name')->get()->filter->sale_verified
                : collect(),
            'specificationVariants' => $order->type === 'custom' && Gate::allows('sales.manage') ? CustomSpecification::variants() : collect()]);
    }

    public function action(Request $r, Order $order, string $action)
    {
        Gate::authorize('sales.manage');
        $r->validate(['operation_token' => 'required|uuid']);
        $service = new Sales($r->user());
        $token = $r->operation_token;
        switch ($action) {
            case 'convert-ready':
                $data = $r->validate(['lines' => 'required|array|min:1|max:20', 'lines.*.item_id' => 'required|integer|distinct|exists:items,id',
                    'lines.*.quantity' => 'required|integer|min:1|max:1000000']);
                $service->convertDraftToReady($order, $data['lines'], $token);
                break;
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
            case 'agreement':
                $d = $r->validate(['channel' => 'required|in:WhatsApp,Email,Tatap muka', 'contact' => 'required|string|max:150',
                    'agreed_at' => 'required|date|before_or_equal:now', 'proof' => 'required|file|mimes:jpg,jpeg,png,pdf|max:5120',
                    'design' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:10240']);
                try {
                    $d['proof_path'] = $r->file('proof')->store('agreements');
                    $d['design_path'] = $r->file('design')?->store('designs') ?? $order->draft_design_path ?? $d['proof_path'];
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
                } break;
            case 'revise':
            case 'request-revision':
                $d = $r->validate(['reason' => 'required|string|min:5|max:2000', 'specification.material' => 'required|string|max:150',
                    'specification.dimensions' => 'required|string|max:100', 'specification.print' => 'required|string|max:200',
                    'specification.handle' => 'required|string|max:100', 'specification.finishing' => 'required|string|max:200',
                    'specification.grammage' => 'required|integer|min:50|max:600', 'quantity' => 'required|integer|min:1|max:1000000',
                    'unit_price' => 'required|integer', 'due_date' => 'required|date|after_or_equal:today']);
                $d['specification'] = CustomSpecification::snapshot($d['specification'], $order->produk_acuan_id, $order->specification);
                if ($action === 'revise') {
                    $service->revise($order, $d, $token);
                } else {
                    $service->requestRevision($order, $d, $token);
                } break;
            case 'payment': return $this->recordPayment($r, $order, $service, $token);
            default: abort(404);
        }

        return back()->with('success', 'Tindakan tersimpan dan riwayat telah diperbarui.');
    }

    private function shippingRules(): array
    {
        return ['delivery_method' => ['required', Rule::in(array_keys(ShippingTerms::METHODS))], 'address' => 'nullable|string|max:2000',
            'ongkos_kirim' => 'nullable|integer|min:0|max:1000000000', 'bayar_ekspedisi_langsung' => 'nullable|boolean'];
    }

    private function recordPayment(Request $r, Order $order, Sales $service, string $token)
    {
        $d = $r->validate(['amount' => 'required|integer|min:1|max:100000000000', 'kind' => 'required|in:receipt,refund',
            'intent' => 'required|in:pending,received,confirm_order', 'confirmation_token' => 'nullable|required_if:intent,confirm_order|uuid',
            'method' => 'required|in:cash,transfer', 'reference' => 'required|string|min:3|max:150',
            'notes' => 'nullable|required_if:kind,refund|string|min:5|max:2000', 'proof' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120']);
        if ($d['intent'] === 'confirm_order' && ($d['kind'] !== 'receipt' || $order->type !== 'ready')) {
            throw ValidationException::withMessages(['operation' => 'Catat dan sahkan hanya tersedia untuk penerimaan Ready Stock.']);
        }

        $proof = $r->file('proof');
        $d['proof_path'] = $proof?->store('payments');
        if ($proof && ! $d['proof_path']) {
            throw ValidationException::withMessages(['proof' => 'Bukti pembayaran belum berhasil disimpan. Coba ulangi.']);
        }
        try {
            $service->payment($order, $d, $token, $d['intent'] !== 'pending');
        } finally {
            if ($d['proof_path'] && ! $order->payments()->where('proof_path', $d['proof_path'])->exists()) {
                Storage::delete($d['proof_path']);
            }
        }

        if ($d['intent'] === 'confirm_order') {
            try {
                $service->confirm($order, $d['confirmation_token']);
            } catch (ValidationException $e) {
                return back()->with('success', 'Pembayaran diterima dan tersimpan. Pengesahan perlu ditindaklanjuti.')->withErrors($e->errors());
            }

            return back()->with('success', 'Pembayaran diterima dan pesanan disahkan. Gudang dapat mencarinya di Barang keluar.');
        }

        $message = match (true) {
            $d['kind'] === 'refund' => 'Refund tercatat. Saldo pembayaran diperbarui.',
            $d['intent'] === 'pending' => 'Bukti tersimpan dan menunggu konfirmasi Penjualan.',
            $order->type === 'ready' && $order->fresh()->can_confirm => 'Pembayaran diterima. Pilih Sahkan pesanan untuk meneruskannya ke Barang keluar.',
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

        return view('sales.payments', compact('payments'));
    }

    public function attachment(Request $request, string $kind, int $id)
    {
        if ($kind === 'payment') {
            Gate::authorize('payments.view');
            $path = Payment::findOrFail($id)->proof_path;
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

        if ($kind === 'design' && $request->boolean('preview')) {
            $mime = Storage::mimeType($path);
            abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true), 404);

            return Storage::response($path, null, ['Content-Type' => $mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
        }

        return Storage::download($path);
    }
}

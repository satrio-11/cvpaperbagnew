<?php

namespace App\Http\Controllers;

use App\Models\Agreement;
use App\Models\AuditEvent;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Sales;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SalesController extends Controller
{
    public function index(Request $r)
    {
        Gate::authorize('sales.view');
        $orders = Order::with(['lines.reservation', 'lines.item', 'payments', 'agreements'])
            ->when($r->filled('q'), fn ($q) => $q->where(fn ($q) => $q->where('number', 'like', '%'.$r->q.'%')->orWhere('title', 'like', '%'.$r->q.'%')))
            ->when(in_array($r->type, ['ready', 'custom']), fn ($q) => $q->where('type', $r->type))
            ->when(in_array($r->status, ['draft', 'confirmed', 'completed', 'cancelled']), fn ($q) => $q->where('status', $r->status))
            ->orderBy(match ($r->sort) {
                'due' => 'due_date',default => 'id'
            }, $r->sort === 'oldest' || $r->sort === 'due' ? 'asc' : 'desc')->paginate(10)->withQueryString();

        return view('sales.index', compact('orders'));
    }

    public function create()
    {
        Gate::authorize('sales.manage');

        return view('sales.create', ['customers' => Customer::orderBy('name')->get(), 'products' => Item::where('kind', 'product')->where('active', true)->where('price', '>', 0)->get()]);
    }

    public function store(Request $r)
    {
        Gate::authorize('sales.manage');
        $rules = ['operation_token' => 'required|uuid', 'type' => 'required|in:ready,custom', 'customer_id' => 'required|exists:customers,id',
            'title' => 'required|string|max:150', 'address' => 'nullable|string|max:2000', 'delivery_method' => 'required|in:pickup,delivery',
            'due_date' => 'required|date|after_or_equal:today', 'notes' => 'nullable|string|max:3000'];
        $rules += $r->type === 'custom' ? ['quantity' => 'required|integer|min:1|max:1000000', 'unit_price' => 'required|integer|min:1|max:100000000',
            'specification.material' => 'required|string|max:150', 'specification.dimensions' => 'required|string|max:100',
            'specification.print' => 'required|string|max:200', 'specification.handle' => 'required|string|max:100',
            'specification.finishing' => 'required|string|max:200', 'specification.grammage' => 'required|integer|min:50|max:600']
            : ['lines' => 'required|array|min:1|max:20', 'lines.*.item_id' => 'required|distinct|exists:items,id', 'lines.*.quantity' => 'required|integer|min:1|max:1000000'];
        $data = $r->validate($rules);
        $id = (new Sales($r->user()))->create($data, $data['operation_token']);

        $message = $data['type'] === 'ready'
            ? 'Draf tersimpan. Setelah dana diterima dan stok cukup, pilih Catat pembayaran & sahkan untuk meneruskan pesanan ke Barang keluar.'
            : 'Pesanan tersimpan. Lanjutkan melalui panel tindakan di bawah.';

        return redirect()->route('orders.show', $id)->with('success', $message);
    }

    public function show(Order $order)
    {
        Gate::authorize('order.read', $order);
        $order->load(['lines.item', 'lines.reservation', 'lines.productionRequest.workOrders.stages.submissions', 'agreements', 'payments.creator', 'payments.verifier', 'shipments.lines.orderLine', 'revisions']);
        $events = AuditEvent::with('user')->where('subject_type', 'order')->where('subject_id', $order->id)->latest()->get();

        return view('sales.show', compact('order', 'events'));
    }

    public function action(Request $r, Order $order, string $action)
    {
        Gate::authorize('sales.manage');
        $r->validate(['operation_token' => 'required|uuid']);
        $service = new Sales($r->user());
        $token = $r->operation_token;
        switch ($action) {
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
            case 'agreement':
                $d = $r->validate(['channel' => 'required|in:WhatsApp,Email,Tatap muka', 'contact' => 'required|string|max:150',
                    'agreed_at' => 'required|date|before_or_equal:now', 'proof' => 'required|file|mimes:jpg,jpeg,png,pdf|max:5120',
                    'design' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:10240']);
                $d['proof_path'] = $r->file('proof')->store('agreements');
                $d['design_path'] = $r->file('design')?->store('designs') ?? $d['proof_path'];
                try {
                    $service->agreement($order, $d, $token);
                } catch (\Throwable $e) {
                    Storage::delete([$d['proof_path'], $d['design_path']]);
                    throw $e;
                } break;
            case 'revise':
            case 'request-revision':
                $d = $r->validate(['reason' => 'required|string|min:5|max:2000', 'specification.material' => 'required|string|max:150',
                    'specification.dimensions' => 'required|string|max:100', 'specification.print' => 'required|string|max:200',
                    'specification.handle' => 'required|string|max:100', 'specification.finishing' => 'required|string|max:200',
                    'specification.grammage' => 'required|integer|min:50|max:600', 'quantity' => 'required|integer|min:1|max:1000000',
                    'unit_price' => 'required|integer|min:1|max:100000000', 'due_date' => 'required|date|after_or_equal:today']);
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

    public function attachment(string $kind, int $id)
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

        return Storage::download($path);
    }
}

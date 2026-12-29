<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\Item;
use App\Models\PriceProposal;
use App\Services\Pricing;
use App\Support\Settings;
use App\Support\ShippingTerms;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PricingController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['proposal' => 'nullable|integer|min:1']);
        $products = Item::where('kind', 'product')->orderBy('name')->get();
        $history = PriceProposal::with(['item', 'author', 'reviewer'])->withExists('followUp')
            ->when(isset($data['proposal']), fn ($query) => $query->whereKey($data['proposal']))
            ->orderByRaw("CASE WHEN status = 'pending' AND NOT EXISTS (SELECT 1 FROM price_proposals AS follow_up WHERE follow_up.source_proposal_id = price_proposals.id) THEN 0 ELSE 1 END")
            ->latest('id')->paginate(12)->withQueryString();
        $policies = AuditEvent::with('user')->where('subject_type', 'pricing_policy')->latest('id')->paginate(8, pageName: 'policy_page')->withQueryString();
        $deposit = Settings::get('deposit_percent', 50);
        $discount = Settings::get('discount_percent', 5);

        $shipping = ShippingTerms::policy();
        $shippingHistory = AuditEvent::with('user')->where('subject_type', 'shipping_policy')->latest('id')->limit(5)->get();

        return view('pricing', compact('products', 'history', 'policies', 'deposit', 'discount', 'shipping', 'shippingHistory'));
    }

    public function store(Request $request)
    {
        $data = $request->validate(['operation_token' => 'required|uuid',
            'item_id' => ['required', Rule::when($request->input('item_id') !== 'custom', ['integer', Rule::exists('items', 'id')->where('kind', 'product')])],
            'price' => 'required|integer|min:1|max:100000000', 'reason' => 'required|string|min:5|max:2000']);
        $itemId = $data['item_id'] === 'custom' ? null : (int) $data['item_id'];
        (new Pricing($request->user()))->propose($itemId, $data['price'], $data['reason'], $data['operation_token']);

        return redirect()->route('pricing.index')->with('success', 'Pengajuan harga dikirim ke Pimpinan.');
    }

    public function decide(Request $request, PriceProposal $proposal)
    {
        $data = $request->validate([
            'operation_token' => 'required|uuid',
            'decision' => 'required|in:approve,reject',
            'decision_note' => 'required_if:decision,reject|nullable|string|max:2000',
        ]);
        $approved = $data['decision'] === 'approve';
        (new Pricing($request->user()))->decide($proposal, $approved, $data['decision_note'] ?? null, $data['operation_token']);

        return redirect()->route('pricing.index', ['proposal' => $proposal->id])
            ->with('success', $approved ? 'Pengajuan disetujui. Harga baru berlaku untuk transaksi baru.' : 'Pengajuan harga ditolak.');
    }

    public function policy(Request $request)
    {
        $data = $request->validate(['operation_token' => 'required|uuid', 'deposit_percent' => 'required|integer|min:1|max:100',
            'discount_percent' => 'required|integer|min:0|max:50', 'reason' => 'required|string|min:5|max:2000']);
        (new Pricing($request->user()))->paymentPolicy($data['deposit_percent'], $data['discount_percent'], $data['reason'], $data['operation_token']);

        return back()->with('success', 'Kebijakan pembayaran diperbarui untuk transaksi baru.');
    }

    public function shippingPolicy(Request $request)
    {
        $data = $request->validate(['operation_token' => 'required|uuid', 'antar_aktif' => 'required|boolean',
            'ekspedisi_aktif' => 'required|boolean', 'minimum_antar' => 'required|integer|min:0|max:1000000000',
            'gratis_ongkir' => 'required|boolean', 'minimum_belanja_gratis' => 'required|integer|min:0|max:1000000000000',
            'boleh_bayar_langsung' => 'required|boolean', 'reason' => 'required|string|min:5|max:2000']);
        $policy = [];
        foreach (ShippingTerms::DEFAULTS as $key => $default) {
            $policy[$key] = is_bool($default) ? (bool) $data[$key] : (int) $data[$key];
        }
        (new Pricing($request->user()))->shippingPolicy($policy, $data['reason'], $data['operation_token']);

        return back()->with('success', 'Kebijakan pengiriman berlaku untuk kesepakatan berikutnya.');
    }
}

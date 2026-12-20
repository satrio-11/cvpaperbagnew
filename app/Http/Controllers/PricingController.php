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
        $data = $request->validate(['source' => 'nullable|integer']);
        $products = Item::where('kind', 'product')->orderBy('name')->get();
        $history = PriceProposal::with(['item', 'author', 'reviewer'])->withExists('followUp')->latest('id')->paginate(12)->withQueryString();
        $source = isset($data['source']) ? PriceProposal::where('status', 'pending')->whereDoesntHave('followUp')->findOrFail($data['source']) : null;
        $policies = AuditEvent::with('user')->where('subject_type', 'pricing_policy')->latest('id')->paginate(8, pageName: 'policy_page')->withQueryString();
        $deposit = Settings::get('deposit_percent', 50);
        $discount = Settings::get('discount_percent', 5);

        $shipping = ShippingTerms::policy();
        $shippingHistory = AuditEvent::with('user')->where('subject_type', 'shipping_policy')->latest('id')->limit(5)->get();

        return view('pricing', compact('products', 'history', 'source', 'policies', 'deposit', 'discount', 'shipping', 'shippingHistory'));
    }

    public function store(Request $request)
    {
        $data = $request->validate(['operation_token' => 'required|uuid',
            'item_id' => ['nullable', 'integer', Rule::exists('items', 'id')->where('kind', 'product')],
            'source_id' => 'nullable|integer|exists:price_proposals,id',
            'price' => 'required|integer|min:1|max:100000000', 'reason' => 'required|string|min:5|max:2000']);
        (new Pricing($request->user()))->change($data['item_id'] ?? null, $data['price'], $data['reason'], $data['source_id'] ?? null, $data['operation_token']);

        return redirect()->route('pricing.index')->with('success', 'Harga diperbarui untuk transaksi baru.');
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

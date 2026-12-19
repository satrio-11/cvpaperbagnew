<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\PriceProposal;
use App\Services\Pricing;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PriceProposalController extends Controller
{
    public function index()
    {
        $proposals = PriceProposal::with(['item', 'author', 'reviewer'])->orderByDesc('id')->paginate(10);
        $products = auth()->user()->can('price-proposals.create') ? Item::where('kind', 'product')->orderBy('name')->get() : collect();

        return view('price-proposals', compact('proposals', 'products'));
    }

    public function store(Request $request)
    {
        $data = $request->validate(['operation_token' => 'required|uuid',
            'item_id' => ['nullable', 'integer', Rule::exists('items', 'id')->where('kind', 'product')],
            'price' => 'required|integer|min:1|max:100000000', 'reason' => 'required|string|min:5|max:2000']);
        (new Pricing($request->user()))->propose($data['item_id'] ?? null, $data['price'], $data['reason'], $data['operation_token']);

        return back()->with('success', 'Usulan harga dikirim ke Pimpinan.');
    }

    public function decide(Request $request, PriceProposal $proposal)
    {
        $data = $request->validate(['operation_token' => 'required|uuid',
            'decision' => 'required|in:accept,reject', 'note' => 'required|string|min:5|max:2000']);
        (new Pricing($request->user()))->decide($proposal, $data['decision'] === 'accept', $data['note'], $data['operation_token']);

        return back()->with('success', 'Keputusan harga tersimpan.');
    }
}


@extends('layouts.app')
@section('title','Supplier')
@section('content')
<div class="page-heading"><div>
<h1>Supplier</h1><p>Pembelian bahan ke supplier sampai barangnya tiba.</p>
</div>
@can('purchase.request')<div class="heading-actions">@can('warehouse.manage')<a class="btn btn-outline" href="{{ route('master.index','suppliers') }}">Daftar supplier</a>@endcan<a class="btn btn-primary" href="{{ route('purchases.create') }}"><x-icon name="plus"/>Beli bahan</a></div>
@endcan</div><section class="panel">
<x-filter-bar :action="route('purchases.index')" :reset="request()->anyFilled(['q','status']) ? route('purchases.index') : null" :count="$purchases->total().' PO'" label="Filter pembelian">
<x-search-input label="Cari nomor PO" :value="request('q')"/>
<select name="status" aria-label="Status pembelian"><option value="">Semua status</option>
@foreach(App\Models\PurchaseOrder::STATUSES as $v=>$label)
@continue(in_array($v,['approval','verified'],true) || (auth()->user()->cannot('purchase.financial') && !in_array($v,App\Models\PurchaseOrder::RELEASED,true)))
<option value="{{ $v }}" 
@selected(request('status')===$v)>{{ $label }}</option>
@endforeach</select>
</x-filter-bar>
<div class="table-wrap"><table class="wh-compact-table"><thead><tr><th>Dokumen</th><th>Supplier</th><th>Perkiraan tiba</th>
@can('purchase.financial')
<th class="text-right">Nilai PO</th>
@endcan
<th>Status</th><th class="text-right">Aksi</th></tr></thead><tbody>
@forelse($purchases as $po)
@php
    $poRemaining = $po->lines->sum(fn ($l) => max(0, (float) $l->quantity - (float) $l->accepted));
    $poDueAlert = App\Support\DeadlineAlert::forDate($po->expected_date, ! in_array($po->status, App\Models\PurchaseOrder::OPEN_SENT, true) || $poRemaining <= 0, 'Tiba');
    $poProdDue = $po->workOrder?->scheduleSlot?->material_due_date ?? $po->workOrder?->start_date;
    $poLateForProd = $poProdDue && $po->expected_date->gt($poProdDue) && in_array($po->status, App\Models\PurchaseOrder::OPEN_SENT, true);
@endphp
<tr><td><a class="document-link" href="{{ route('purchases.show',['purchase'=>$po,'list'=>request()->only(['q','status','page'])]) }}">{{ $po->number }}</a><span class="subtext">{{ $po->lines->count() }} jenis bahan</span></td><td>{{ $po->supplier->name }}</td><td>{{ $po->expected_date->translatedFormat('d M Y') }}@if($poDueAlert)<span class="subtext"><x-badge :value="$poDueAlert['text']" :tone="$poDueAlert['tone']"/></span>@endif @if($poProdDue)<span class="subtext @if($poLateForProd) text-red @endif">Tenggat bahan: {{ $poProdDue->translatedFormat('d M Y') }} · {{ $po->workOrder->number }}</span>@endif</td>
@can('purchase.financial')
<td class="text-right"><strong>{{ App\Support\Format::money($po->total) }}</strong></td>
@endcan
<td><x-badge :value="$po->label"/></td><td class="text-right"><a class="btn btn-outline btn-sm" href="{{ route('purchases.show',['purchase'=>$po,'list'=>request()->only(['q','status','page'])]) }}" aria-label="Lihat PO {{ $po->number }}">Lihat</a></td></tr>
@empty<tr><td colspan="{{ auth()->user()->can('purchase.financial') ? 6 : 5 }}"><x-empty title="Belum ada PO yang sesuai" description="Coba ubah kata kunci atau filter status." icon="truck"/></td></tr>
@endforelse</tbody></table></div>{{ $purchases->links() }}</section>
@endsection

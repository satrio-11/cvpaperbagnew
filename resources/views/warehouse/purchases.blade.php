
@extends('layouts.app')
@section('title','Pengadaan')
@section('content')
<div class="page-heading"><div>
<h1>Pengadaan bahan</h1><p>Pantau permintaan barang, keputusan, pengiriman PO, dan penerimaan dari supplier.</p>
</div>
@can('purchase.request')<div class="heading-actions">@can('warehouse.manage')<a class="btn btn-outline" href="{{ route('master.index','suppliers') }}">Supplier</a>@endcan<a class="btn btn-primary" href="{{ route('purchases.create') }}"><x-icon name="plus"/>Ajukan barang</a></div>
@endcan</div><section class="panel"><div class="toolbar"><form class="filters"><div class="search-input"><x-icon name="search"/><input name="q" value="{{ request('q') }}" placeholder="Cari nomor PO" aria-label="Cari PO"></div><select name="status" aria-label="Status pengadaan"><option value="">Semua status</option>
@foreach(App\Models\PurchaseOrder::STATUSES as $v=>$label)
@continue(in_array($v,['approval','verified'],true) || (auth()->user()->cannot('purchase.financial') && !in_array($v,App\Models\PurchaseOrder::RELEASED,true)))
<option value="{{ $v }}" 
@selected(request('status')===$v)>{{ $label }}</option>
@endforeach</select><button class="btn btn-outline btn-sm">Terapkan</button></form><small class="muted">{{ $purchases->total() }} PO</small></div><div class="table-wrap"><table><thead><tr><th>Dokumen</th><th>Supplier</th><th>Perkiraan tiba</th>
@can('purchase.financial')
<th>Nilai PO</th>
@endcan
<th>Status</th><th></th></tr></thead><tbody>
@forelse($purchases as $po)<tr><td><a class="document-link" href="{{ route('purchases.show',$po) }}">{{ $po->number }}</a><span class="subtext">{{ $po->lines->count() }} jenis bahan</span></td><td>{{ $po->supplier->name }}</td><td>{{ $po->expected_date->translatedFormat('d M Y') }}</td>
@can('purchase.financial')
<td><strong>{{ App\Support\Format::money($po->total) }}</strong></td>
@endcan
<td><x-badge :value="$po->label"/></td><td><a class="icon-button" href="{{ route('purchases.show',$po) }}" aria-label="Buka PO"><x-icon name="chevron"/></a></td></tr>
@empty<tr><td colspan="6"><x-empty title="Belum ada PO yang sesuai" description="Coba ubah kata kunci atau filter status." icon="truck"/></td></tr>
@endforelse</tbody></table></div>{{ $purchases->links() }}</section>
@endsection

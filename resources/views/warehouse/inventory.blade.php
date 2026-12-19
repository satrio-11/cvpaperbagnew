
@extends('layouts.app')
@section('title','Persediaan')
@section('content')
<div class="page-heading"><div><h1>Persediaan</h1><p>Satu sumber stok. Bedakan fisik, dialokasikan, dan tersedia.</p></div>
@can('warehouse.manage')<div class="heading-actions"><a class="btn btn-outline" href="{{ route('master.index','items') }}">Master bahan</a><a class="btn btn-primary" href="{{ route('purchases.create') }}"><x-icon name="plus"/>Buat pengadaan</a></div>
@endcan</div>
@if($low)<a class="alert alert-info" href="{{ route('inventory.index',['filter'=>'low']) }}"><x-icon name="box"/><span>{{ $low }} item berada di bawah stok minimum. Periksa pasokan terbuka sebelum memesan.</span><x-icon name="arrow"/></a>
@endif
<section class="panel"><nav class="tabs">
@foreach([''=>'Semua item','product'=>'Ready Stock','material'=>'Bahan baku','custom'=>'Hasil Custom'] as $v=>$label)<a class="tab {{ request('kind','')===$v ? 'active' : '' }}" href="{{ route('inventory.index',array_filter(['kind'=>$v])) }}">{{ $label }}</a>
@endforeach</nav><div class="toolbar"><form class="filters"><input type="hidden" name="kind" value="{{ request('kind') }}"><div class="search-input"><x-icon name="search"/><input name="q" value="{{ request('q') }}" placeholder="Cari item atau kode" aria-label="Cari item"></div><select name="filter" aria-label="Filter persediaan"><option value="">Semua kondisi stok</option><option value="low" 
@selected(request('filter')==='low')>Di bawah minimum</option></select><button class="btn btn-outline btn-sm">Terapkan</button></form><small class="muted">{{ $items->total() }} item</small></div><div class="table-wrap"><table><thead><tr><th>Item</th><th>Jenis</th><th>Fisik layak</th><th>Dialokasikan</th><th>Tersedia</th><th>Min. / target</th><th>Pasokan terbuka</th><th></th></tr></thead><tbody>
@forelse($items as $item)
@php($planned=($restocks->get($item->id) ?? collect())->sum(fn($r)=>max(0,$r->quantity-$r->workOrders->sum('received'))))
@php($onOrder=($incoming->get($item->id) ?? collect())->sum(fn($l)=>max(0,$l->quantity-$l->accepted)))
<tr><td><a class="document-link" href="{{ route('inventory.show',$item) }}">{{ $item->name }}</a><span class="subtext">{{ $item->code }} · {{ $item->location }}</span></td><td><span class="type-label">{{ ['product'=>'Ready Stock','material'=>'Bahan baku','custom'=>'Custom'][$item->kind] }}</span></td><td>{{ App\Support\Format::qty($item->stock) }} {{ $item->unit }}</td><td>{{ App\Support\Format::qty($item->reserved) }}</td><td><strong class="{{ $item->available < $item->minimum ? 'text-red' : '' }}">{{ App\Support\Format::qty($item->available) }}</strong></td><td>{{ App\Support\Format::qty($item->minimum) }} / {{ App\Support\Format::qty($item->target) }}</td><td>{{ App\Support\Format::qty($planned+$onOrder) }} {{ $item->unit }}</td><td><a href="{{ route('inventory.show',$item) }}" class="btn btn-outline btn-sm">Kartu stok</a>
@can('warehouse.manage')
@if($item->kind==='product' && $item->available < $item->minimum)<details class="accordion" style="margin-top:8px"><summary>Minta restock</summary><form method="post" action="{{ route('inventory.action',[$item,'restock']) }}" class="accordion-content"><x-token/><x-field label="Jumlah (pcs)" name="quantity" type="number" min="1" :value="max(1,$item->target-$item->available-$planned)" :required="true"/><x-field label="Alasan" name="reason" value="Pengisian stok minimum" :required="true"/><button class="btn btn-primary btn-sm" style="margin-top:10px">Buat kebutuhan</button></form></details>
@endif
@endcan</td></tr>
@empty<tr><td colspan="8"><x-empty title="Belum ada item yang sesuai" description="Master item dan transaksi stok akan muncul di sini." icon="box"/></td></tr>
@endforelse</tbody></table></div>{{ $items->links() }}</section>
@endsection

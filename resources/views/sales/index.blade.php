
@extends('layouts.app')
@section('title','Pesanan')
@section('content')
<div class="page-heading"><div><h1>Pesanan</h1><p>Dari kesepakatan pelanggan sampai barang diserahkan.</p></div>
@can('sales.manage')<a class="btn btn-primary" href="{{ route('orders.create') }}"><x-icon name="plus"/>Buat pesanan</a>
@endcan</div>
<section class="panel"><nav class="tabs"><a class="tab {{ !request('type') ? 'active' : '' }}" href="{{ route('orders.index') }}">Semua pesanan</a><a class="tab {{ request('type')==='ready' ? 'active' : '' }}" href="{{ route('orders.index',['type'=>'ready']) }}">Ready Stock</a><a class="tab {{ request('type')==='custom' ? 'active' : '' }}" href="{{ route('orders.index',['type'=>'custom']) }}">Custom</a></nav><div class="toolbar"><form class="filters"><input type="hidden" name="type" value="{{ request('type') }}"><div class="search-input"><x-icon name="search"/><input name="q" value="{{ request('q') }}" placeholder="Cari nomor atau nama pesanan" aria-label="Cari pesanan"></div><select name="status" aria-label="Filter status"><option value="">Semua status</option>
@foreach(['draft'=>'Draf / menunggu','confirmed'=>'Berjalan','completed'=>'Selesai','cancelled'=>'Dibatalkan'] as $v=>$label)<option value="{{ $v }}" 
@selected(request('status')===$v)>{{ $label }}</option>
@endforeach</select><select name="sort" aria-label="Urutan pesanan"><option value="newest">Terbaru</option><option value="oldest" 
@selected(request('sort')==='oldest')>Terlama</option><option value="due" 
@selected(request('sort')==='due')>Target terdekat</option></select><button class="btn btn-outline btn-sm"><x-icon name="filter"/>Terapkan</button></form><span class="muted"><small>{{ $orders->total() }} pesanan</small></span></div>
<div class="table-wrap"><table><thead><tr><th>Pesanan</th>
@can('sales.private')<th>Pelanggan</th>
@endcan<th>Jenis</th><th>Target selesai</th>
@can('sales.private')<th>Total / sisa</th>
@endcan<th>Status</th><th></th></tr></thead><tbody>
@forelse($orders as $order)<tr><td><a class="document-link" href="{{ route('orders.show',$order) }}">{{ $order->number }}</a><span class="subtext">{{ Str::limit($order->title,32) }}</span></td>
@can('sales.private')<td>{{ $order->customer_name }}</td>
@endcan<td><span class="type-label">{{ $order->type==='custom' ? 'Custom' : 'Ready Stock' }}</span></td><td>{{ $order->due_date->translatedFormat('d M Y') }}</td>
@can('sales.private')<td class="money-stack"><strong>{{ App\Support\Format::money($order->total) }}</strong><small>Sisa {{ App\Support\Format::money($order->outstanding) }}</small></td>
@endcan<td><x-badge :value="$order->label"/></td><td><a class="icon-button" href="{{ route('orders.show',$order) }}" aria-label="Buka pesanan"><x-icon name="chevron"/></a></td></tr>
@empty<tr><td colspan="7"><x-empty title="Tidak ada pesanan yang sesuai" description="Buat pesanan baru atau ubah filter pencarian."/></td></tr>
@endforelse</tbody></table></div>{{ $orders->links() }}</section>
@endsection

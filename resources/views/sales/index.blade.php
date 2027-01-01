
@extends('layouts.app')
@section('title','Pesanan')
@section('content')
<div class="page-heading"><div><h1>Pesanan</h1><p>Dari kesepakatan pelanggan sampai barang diserahkan.</p></div>
@can('sales.manage')<a class="btn btn-primary" href="{{ route('orders.create') }}"><x-icon name="plus"/>Buat pesanan</a>
@endcan</div>
<section class="panel">
<nav class="tabs" aria-label="Jenis pesanan">
    @foreach([''=>'Semua pesanan','ready'=>'Ready Stock','custom'=>'Custom'] as $type => $label)
        <a class="tab {{ request('type','') === $type ? 'active' : '' }}"
            @if(request('type','') === $type) aria-current="page" @endif
            href="{{ route('orders.index',array_filter(['type'=>$type] + request()->only(['q','status','pembayaran','tindak_lanjut','sort','penerimaan']))) }}">{{ $label }}</a>
    @endforeach
</nav>
<x-filter-bar :action="route('orders.index')" :reset="request()->anyFilled(['q','status','pembayaran','tindak_lanjut','penerimaan']) || request('sort','newest') !== 'newest' ? route('orders.index',['type'=>request('type')]) : null" :count="$orders->total().' pesanan'" label="Filter pesanan">
<input type="hidden" name="type" value="{{ request('type') }}">
@if(request()->filled('tindak_lanjut'))<input type="hidden" name="tindak_lanjut" value="{{ request('tindak_lanjut') }}">@endif
<x-search-input label="Cari pesanan" placeholder="Cari nomor atau nama" :value="request('q')"/>
<select name="status" aria-label="Status pesanan"><option value="">Semua status</option>
@foreach(['draft'=>'Draf / menunggu','confirmed'=>'Berjalan','completed'=>'Selesai','cancelled'=>'Dibatalkan'] as $v=>$label)<option value="{{ $v }}" 
@selected(request('status')===$v)>{{ $label }}</option>
@endforeach</select>
@can('sales.private')
<select name="pembayaran" aria-label="Status pembayaran">
    <option value="">Semua pembayaran</option>
    @foreach(['belum_bayar'=>'Belum dibayar','dp'=>'Dibayar sebagian','belum_lunas'=>'Belum lunas','lunas'=>'Lunas'] as $v=>$label)
        <option value="{{ $v }}" @selected(request('pembayaran')===$v)>{{ $label }}</option>
    @endforeach
</select>
@endcan
<select name="sort" aria-label="Urutan pesanan"><option value="newest">Terbaru</option><option value="oldest" 
@selected(request('sort')==='oldest')>Terlama</option><option value="due" 
@selected(request('sort')==='due')>Target terdekat</option></select>
@can('sales.manage')
<select name="penerimaan" aria-label="Konfirmasi penerimaan">
    <option value="">Semua pengiriman</option>
    <option value="menunggu" @selected(request('penerimaan') === 'menunggu')>Menunggu penerimaan</option>
</select>
@endcan
</x-filter-bar>
<div class="table-wrap" tabindex="0" aria-label="Daftar pesanan"><table class="sales-order-table @can('sales.private') has-finance @endcan"><thead><tr><th>Pesanan</th>
@can('sales.private')<th>Pelanggan</th>
@endcan<th>Tenggat / rencana</th>
@can('sales.private')<th class="text-right">Total</th>
@endcan<th>Status</th><th class="text-right">Aksi</th></tr></thead><tbody>
@forelse($orders as $order)
@php
    $restockEst = $order->waiting_stock ? $order->restockEstimate() : null;
    $effectiveDue = $order->effectiveDueDate();
    $displayDate = $restockEst ? $restockEst['date'] : $effectiveDue;
    $dueAlert = $order->waiting_stock ? null : App\Support\DeadlineAlert::forDate($effectiveDue, in_array($order->status, ['completed', 'cancelled'], true), $order->type === 'custom' ? ($order->confirmedProductionSlot() ? 'Jadwal' : 'Estimasi') : 'Rencana');
@endphp
<tr><td><a class="document-link" href="{{ route('orders.show',['order'=>$order,'list'=>request()->only(['type','q','status','sort','penerimaan','page'])]) }}">{{ $order->number }}</a><span class="subtext">{{ $order->type==='custom' ? 'Custom' : 'Ready Stock' }} · {{ $order->title }}</span></td>
@can('sales.private')<td>{{ $order->customer_name }}</td>
@endcan<td>
@if($restockEst)
    Est. {{ $restockEst['date']->translatedFormat('d M Y') }}<span class="subtext"><x-badge value="Jadwal restock" tone="yellow"/></span>
@elseif($order->waiting_stock && ! $order->due_date)
    <span class="subtext">Menunggu jadwal produksi</span>
@elseif($displayDate)
    {{ $displayDate->translatedFormat('d M Y') }}@if($dueAlert)<span class="subtext"><x-badge :value="$dueAlert['text']" :tone="$dueAlert['tone']"/></span>@endif
@else
    <span class="subtext">Belum ditentukan</span>
@endif
</td>
@can('sales.private')<td class="money-stack text-right"><strong>{{ App\Support\Format::money($order->total) }}</strong><small>{{ $order->status === 'cancelled' ? 'Dana tersisa '.App\Support\Format::money($order->paid) : ($order->outstanding > 0 ? 'Sisa '.App\Support\Format::money($order->outstanding) : 'Lunas') }}</small></td>
@endcan<td><x-badge :value="$order->label"/></td><td class="text-right"><a class="btn btn-outline btn-sm" href="{{ route('orders.show',['order'=>$order,'list'=>request()->only(['type','q','status','sort','penerimaan','page'])]) }}{{ $order->can_confirm ? '#pengesahan' : '' }}" aria-label="Lihat pesanan {{ $order->number }}">{{ $order->can_confirm ? 'Tinjau' : 'Lihat' }}</a></td></tr>
@empty<tr><td colspan="{{ auth()->user()->can('sales.private') ? 6 : 4 }}"><x-empty title="Tidak ada pesanan yang sesuai" description="Buat pesanan baru atau ubah filter pencarian."/></td></tr>
@endforelse</tbody></table></div>{{ $orders->links() }}</section>
@endsection

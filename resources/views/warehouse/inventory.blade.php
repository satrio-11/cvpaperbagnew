@extends('layouts.app')
@section('title','Persediaan')
@section('content')
<div class="page-heading">
    <div><h1>Persediaan</h1><p>Pantau stok tersedia, batas minimum, dan kebutuhan pengisian kembali.</p></div>
    @can('warehouse.manage')
        <div class="heading-actions"><a class="btn btn-outline" href="{{ route('master.index','items') }}">Master bahan</a><a class="btn btn-primary" href="{{ route('purchases.create') }}"><x-icon name="plus"/>Buat pengadaan</a></div>
    @endcan
</div>
@if($low && !(request('kind') === 'material' && request('filter') === 'attention'))
    <a class="alert alert-info" href="{{ route('inventory.index',['kind'=>'material','filter'=>'attention']) }}">
        <x-icon name="box"/><span>{{ $low }} bahan habis atau di bawah minimum.</span><x-icon name="arrow"/>
    </a>
@endif
<section class="panel">
    <nav class="tabs" aria-label="Jenis persediaan">
        @foreach([''=>'Semua item','product'=>'Ready Stock','material'=>'Bahan baku','custom'=>'Hasil Custom'] as $v=>$label)
            <a class="tab {{ request('kind','') === $v ? 'active' : '' }}" @if(request('kind','') === $v) aria-current="page" @endif href="{{ route('inventory.index',array_filter(['kind'=>$v,'q'=>request('q'),'filter'=>request('filter')])) }}">{{ $label }}</a>
        @endforeach
    </nav>
    <x-filter-bar :action="route('inventory.index')" :reset="request()->anyFilled(['q','filter','category']) ? route('inventory.index',['kind'=>request('kind')]) : null" :count="$items->total().' item'" label="Filter persediaan">
        <input type="hidden" name="kind" value="{{ request('kind') }}">
        <x-search-input label="Cari item atau kode" :value="request('q')"/>
        <select name="category" aria-label="Kategori item">
            <option value="">Semua kategori</option>
            @foreach(App\Models\Item::CATEGORIES as $cat)
                <option value="{{ $cat }}" @selected(request('category') === $cat)>{{ $cat }}</option>
            @endforeach
        </select>
        <select name="filter" aria-label="Kondisi stok">
            <option value="">Semua kondisi stok</option>
            @foreach(['attention'=>'Habis dan stok rendah'] + \App\Models\Item::STOCK_LABELS as $value => $label)
                <option value="{{ $value }}" @selected(request('filter') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </x-filter-bar>
    <div class="table-wrap"><table>
        <thead><tr><th>Item</th><th>Tersedia</th><th>Minimum</th><th>Target</th><th>Status</th><th>Rencana pasokan</th><th class="text-right">Tindakan</th></tr></thead>
        <tbody>
        @forelse($items as $item)
            @php
                $purchase = $purchases->get($item->id);
                $restock = $restocks->get($item->id);
                $attention = in_array($item->stock_state, ['empty','low'], true);
            @endphp
            <tr>
                <td><a class="document-link" href="{{ route('inventory.show',['item'=>$item,'list'=>request()->only(['kind','q','filter','category','page'])]) }}">{{ $item->name }}</a><span class="subtext">{{ $item->code }} · {{ $item->category ?? ['product'=>'Ready Stock','material'=>'Bahan baku','custom'=>'Custom'][$item->kind] }}</span></td>
                <td><strong @class(['text-red'=>$attention])>{{ App\Support\Format::qty($item->available) }} {{ $item->unit }}</strong></td>
                <td>{{ $item->kind === 'custom' ? '—' : App\Support\Format::qty($item->minimum) }}</td>
                <td>{{ $item->kind === 'custom' ? '—' : App\Support\Format::qty($item->target) }}</td>
                <td><x-badge :value="\App\Models\Item::STOCK_LABELS[$item->stock_state]"/>
                    @if(($purchase['shortage'] ?? 0) > 0)<span class="subtext">Kekurangan SPK {{ App\Support\Format::qty($purchase['shortage']) }} {{ $item->unit }}</span>@endif
                </td>
                <td>
                    @if(($purchase['suggested'] ?? 0) > 0)<strong>Beli {{ App\Support\Format::qty($purchase['suggested']) }} {{ $item->unit }}</strong>@endif
                    @if(($purchase['ordered'] ?? 0) > 0)<span class="subtext">PO aktif · {{ App\Support\Format::qty($purchase['ordered']) }} {{ $item->unit }}</span>@endif
                    @if(($purchase['pending'] ?? 0) > 0)<span class="subtext">Pengajuan aktif · {{ App\Support\Format::qty($purchase['pending']) }} {{ $item->unit }}</span>@endif
                    @if(($purchase['deadline_gap'] ?? 0) > 0)<span class="subtext text-red">Pasokan belum cukup pada tenggat SPK</span>@endif
                    @if($restock && $attention && $item->target > 0 && $restock['suggested'] > 0)<strong>Restock {{ $restock['suggested'] }} pcs</strong>@endif
                    @if(($restock['planned'] ?? 0) > 0)<span class="subtext">Restock terencana · {{ $restock['planned'] }} pcs</span>@endif
                    @if($item->kind !== 'custom' && $item->target == 0)<span class="subtext">Atur target stok</span>@endif
                    @if($item->kind === 'custom')<span class="muted">Sesuai pesanan</span>@endif
                </td>
                <td class="text-right">
                    @if(($purchase['suggested'] ?? 0) > 0 && auth()->user()->can('purchase.request'))
                        <a class="btn btn-outline btn-sm" href="{{ route('purchases.create',['item_id'=>$item->id,'recommendation'=>1]) }}">Ajukan pembelian</a>
                    @else
                        <a class="btn btn-outline btn-sm" href="{{ route('inventory.show',['item'=>$item,'list'=>request()->only(['kind','q','filter','page'])]) }}">Kartu stok</a>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="7"><x-empty title="Belum ada item yang sesuai" description="Periksa kata kunci dan filter persediaan." icon="box"/></td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $items->links() }}
</section>
@endsection

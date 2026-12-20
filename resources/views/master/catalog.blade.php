
@extends('layouts.app')
@section('title','Katalog produk')
@section('content')
<div class="page-heading"><h1>Katalog produk</h1>
@can('products.manage')<a class="btn btn-primary" href="{{ route('master.index','products') }}"><x-icon name="edit"/>Kelola produk</a>
@endcan 
@can('sales.manage')<div class="heading-actions">
    <a class="btn btn-outline" href="{{ route('orders.create',['type'=>'custom']) }}"><x-icon name="plus"/>Pesanan Custom</a>
    <a class="btn btn-primary" href="#katalog-pdf"><x-icon name="download"/>Unduh katalog PDF</a>
</div>
@endcan</div>
<section class="panel filter-panel">
    <x-filter-bar :action="route('catalog')" :reset="request()->anyFilled(['q','filter']) ? route('catalog') : null" :count="$items->total().' produk'" label="Filter katalog">
        <x-search-input label="Cari produk" :value="request('q')"/>
        <select name="filter" aria-label="Ketersediaan produk"><option value="">Semua produk</option><option value="available" @selected(request('filter')==='available')>Stok tersedia</option></select>
    </x-filter-bar>
</section>
@can('sales.manage')
    <details class="accordion section-gap" id="katalog-pdf" data-catalog-export>
        <summary>Opsi unduh katalog PDF</summary>
        <div class="accordion-content catalog-export">
            <div class="heading-actions">
                <a class="btn btn-outline" href="{{ route('catalog.pdf',['scope'=>'all']) }}">Semua produk aktif</a>
                <a class="btn btn-outline" href="{{ route('catalog.pdf',['scope'=>'filtered','q'=>request('q'),'filter'=>request('filter')]) }}">Hasil filter</a>
            </div>
            <form method="get" action="{{ route('catalog.pdf') }}" class="catalog-export-selection">
                <input type="hidden" name="scope" value="selected">
                <label for="catalog-ids">Produk tertentu</label>
                <select class="input" id="catalog-ids" name="ids[]" multiple size="5" required>
                    @foreach($choices as $choice)<option value="{{ $choice->id }}">{{ $choice->code }} · {{ $choice->name }}</option>@endforeach
                </select>
                <button class="btn btn-primary"><x-icon name="download"/>Unduh pilihan</button>
            </form>
        </div>
    </details>
@endcan
<div class="catalog-grid">
@forelse($items as $item)<article class="product-card"><div class="product-visual {{ $item->color }}">
@if($item->photo_path)<img class="product-photo" src="{{ route('catalog.photo',$item) }}" alt="{{ $item->name }}" loading="lazy"/>
@else<x-bag :color="$item->color"/><span class="illustration-label">Ilustrasi produk</span>@endif
<x-badge :value="$item->available>0 ? 'Tersedia' : 'Stok habis'"/></div><div class="product-body"><span class="product-code">{{ $item->code }}</span><h3>{{ $item->name }}</h3><p>{{ $item->material }}</p><div class="product-details"><span>{{ $item->dimensions }}</span><span>{{ App\Support\Format::qty($item->available) }} pcs tersedia</span></div><div class="product-bottom">
@can('sales.private')<span class="product-price">{{ $item->price > 0 ? App\Support\Format::money($item->price).' / pcs' : 'Harga belum tersedia' }}</span>
@else<small class="muted">{{ $item->location }}</small>
@endcan 
@can('sales.manage')<a class="btn btn-outline btn-sm" href="{{ route('orders.create',['item_id'=>$item->id]) }}">Pesan <x-icon name="arrow"/></a>
@elseif(auth()->user()->can('warehouse.view'))<a class="btn btn-outline btn-sm" href="{{ route('inventory.show',$item) }}">Lihat stok</a>
@endcan</div>
@can('production.manage')<a class="btn-link" style="margin-top:15px" href="{{ route('bom.edit',$item) }}">Atur BOM standar <x-icon name="arrow"/></a>
@endcan</div></article>
@empty<section class="panel full-width"><x-empty title="Produk tidak ditemukan" description="Coba ubah kata kunci atau filter stok." icon="bag"/></section>
@endforelse</div>{{ $items->links() }}
@endsection

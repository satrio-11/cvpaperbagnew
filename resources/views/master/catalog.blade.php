
@extends('layouts.app')
@section('title','Katalog produk')
@section('content')
<div class="page-heading">
    <div>
        <h1>Katalog produk</h1>
        <p class="catalog-source">{{ config('app.demo_mode') ? 'Stok dan harga simulasi · Katalog internal' : 'Daftar produk siap pesan, spesifikasi, dan status verifikasi stok.' }}</p>
    </div>
    <div class="heading-actions">
        @can('products.write')
            <a class="btn btn-outline" href="{{ route('master.index','products') }}"><x-icon name="box"/>Kelola produk</a>
            <a class="btn btn-primary" href="{{ route('master.create',['products','return'=>'catalog']) }}"><x-icon name="plus"/>Tambah produk</a>
        @endcan
        @can('sales.manage')
            <a class="btn btn-outline" href="{{ route('orders.create',['type'=>'custom']) }}"><x-icon name="plus"/>Pesanan Custom</a>
            <a class="btn btn-outline" href="#katalog-pdf" data-dialog-open="katalog-pdf"><x-icon name="download"/>Unduh katalog PDF</a>
        @endcan
    </div>
</div>
<section class="panel filter-panel">
    <x-filter-bar :action="route('catalog')" :reset="request()->anyFilled(['q','filter','category']) ? route('catalog') : null" :count="$items->total().' produk'" label="Filter katalog">
        <x-search-input label="Cari produk atau kode" :value="request('q')"/>
        <select name="category" aria-label="Kategori produk">
            <option value="">Semua kategori</option>
            @foreach(App\Models\Item::CATALOG_GROUPS as $key => $group)
                <option value="{{ $key }}" @selected(request('category') === $key)>{{ $group['label'] }}</option>
            @endforeach
        </select>
        <select name="filter" aria-label="Ketersediaan produk"><option value="">Semua produk</option><option value="available" @selected(request('filter')==='available')>Stok tersedia</option></select>
    </x-filter-bar>
</section>
@can('sales.manage')
    <dialog class="form-dialog" id="katalog-pdf" data-catalog-export data-app-dialog aria-labelledby="catalog-pdf-title">
        <div class="form-dialog-header">
            <h2 id="catalog-pdf-title">Unduh katalog PDF</h2>
            <button type="button" class="icon-button" data-dialog-close aria-label="Tutup"><x-icon name="close"/></button>
        </div>
        <div class="form-dialog-body catalog-export">
            <div class="heading-actions">
                <a class="btn btn-outline" href="{{ route('catalog.pdf',['scope'=>'all']) }}">Semua produk aktif</a>
                <a class="btn btn-outline" href="{{ route('catalog.pdf',['scope'=>'filtered','q'=>request('q'),'filter'=>request('filter'),'category'=>request('category')]) }}">Hasil filter</a>
            </div>
            <form method="get" action="{{ route('catalog.pdf') }}" class="catalog-export-selection">
                <input type="hidden" name="scope" value="selected">
                <label for="catalog-search">Centang satu atau beberapa produk</label>
                <input class="input" type="search" id="catalog-search" placeholder="Cari kode atau nama produk" aria-controls="catalog-ids">
                <div id="catalog-ids" role="group" aria-label="Produk tertentu">
                    @foreach($choices as $choice)
                        <label class="catalog-choice">
                            <input type="checkbox" name="ids[]" value="{{ $choice->id }}">
                            <span>{{ $choice->code }} · {{ $choice->name }}</span>
                        </label>
                    @endforeach
                    <p class="muted" hidden>Tidak ada produk yang cocok.</p>
                </div>
                <div class="heading-actions">
                    <button type="submit" class="btn btn-primary"><x-icon name="download"/>Unduh pilihan</button>
                    <output aria-live="polite">0 dipilih</output>
                    <button type="reset" class="btn btn-outline">Hapus pilihan</button>
                </div>
            </form>
        </div>
    </dialog>
@endcan
<div class="catalog-grid">
@forelse($items as $item)
    <article class="product-card">
        <div class="product-visual catalog-visual">
            <x-catalog-image :item="$item"/>
        </div>
        <div class="product-body catalog-product-body">
            <div class="catalog-card-meta">
                <span class="type-label">{{ $item->catalog_group ?: 'Produk standar' }}</span>
                <span class="product-code">{{ $item->code }}</span>
            </div>
            <h2>{{ $item->name }}</h2>
            @if($item->material || $item->dimensions)
                <p>{{ collect([$item->material, $item->dimensions])->filter()->implode(' · ') }}</p>
            @endif
            <div class="catalog-stock">
                <x-badge
                    :value="$item->catalog_source_id && !$item->stock_verified_at ? 'Stok belum diverifikasi' : ($item->available > 0 ? App\Support\Format::qty($item->available).' '.$item->unit.' tersedia' : 'Stok habis')"
                    :tone="$item->catalog_source_id && !$item->stock_verified_at ? 'yellow' : ($item->available > 0 ? 'green' : 'red')"/>
            </div>
            <div class="product-bottom">
                <div>
                    @can('sales.private')
                        @if($item->price > 0)
                            <span class="product-price">{{ App\Support\Format::money($item->price) }} <small>/ {{ $item->unit }}</small></span>
                        @elseif($item->catalog_price)
                            <small class="muted">Rujukan {{ App\Support\Format::money($item->catalog_price) }}</small>
                        @else
                            <small class="muted">Harga belum tersedia</small>
                        @endif
                    @else
                        @if($item->location)<small class="muted">{{ $item->location }}</small>@endif
                    @endcan
                </div>
                <div class="catalog-card-actions">
                    @can('products.write')
                        <a class="btn btn-outline btn-sm" href="{{ route('master.edit',['products',$item->id,'return'=>'catalog']) }}"><x-icon name="edit"/>Ubah</a>
                    @endcan
                    @can('sales.manage')
                        @if($item->sale_verified && $item->price > 0)
                            <a class="btn btn-primary btn-sm" href="{{ route('orders.create',['item_id'=>$item->id]) }}">Pesan <x-icon name="arrow"/></a>
                        @else
                            <small class="muted">Perlu verifikasi</small>
                        @endif
                    @elseif(auth()->user()->can('warehouse.view'))
                        <a class="btn btn-outline btn-sm" href="{{ route('inventory.show',$item) }}">Lihat stok</a>
                    @endcan
                </div>
            </div>
            @can('production.manage')<div class="catalog-bom-row"><a class="btn-link" href="{{ route('bom.edit',$item) }}">Atur BOM standar <x-icon name="arrow"/></a></div>@endcan
        </div>
    </article>
@empty<section class="panel full-width"><x-empty title="Produk tidak ditemukan" description="Coba ubah kata kunci atau filter stok." icon="bag"/></section>
@endforelse</div>{{ $items->links() }}
@endsection

@extends('layouts.app')
@section('title','Katalog produk')
@section('content')
<div class="page-heading">
    <div><h1>Katalog produk</h1><p>Tas kertas, box kemasan, dan tas kain spunbond siap pesan maupun acuan Custom.</p></div>
    @can('products.manage')<a class="btn btn-primary" href="{{ route('master.index','products') }}"><x-icon name="edit"/>Kelola produk</a>@endcan
    @can('sales.manage')<div class="heading-actions">
        <a class="btn btn-outline" href="{{ route('orders.create',['type'=>'custom']) }}"><x-icon name="plus"/>Pesanan Custom</a>
        <a class="btn btn-primary" href="#katalog-pdf"><x-icon name="download"/>Unduh katalog PDF</a>
    </div>@endcan
</div>

<section class="panel filter-panel">
    <nav class="tabs" aria-label="Kategori katalog">
        <a class="tab {{ !request('category') ? 'active' : '' }}" href="{{ route('catalog',array_filter(['q'=>request('q'),'filter'=>request('filter'),'sort'=>request('sort')])) }}">Semua <span class="count-pill">{{ $categoryCounts->sum() }}</span></a>
        @foreach(App\Models\Item::CATEGORIES as $cat)
            <a class="tab {{ request('category') === $cat ? 'active' : '' }}" href="{{ route('catalog',array_filter(['category'=>$cat,'q'=>request('q'),'filter'=>request('filter'),'sort'=>request('sort')])) }}">{{ $cat }} <span class="count-pill">{{ $categoryCounts->get($cat, 0) }}</span></a>
        @endforeach
    </nav>
    <x-filter-bar :action="route('catalog')" :reset="request()->anyFilled(['q','filter','category','sort']) ? route('catalog') : null" :count="$items->total().' produk'" label="Filter katalog">
        @if(request('category'))<input type="hidden" name="category" value="{{ request('category') }}">@endif
        <x-search-input label="Cari nama atau kode produk" placeholder="Cari nama atau kode..." :value="request('q')"/>
        <select name="filter" aria-label="Ketersediaan produk">
            <option value="">Semua stok</option>
            <option value="available" @selected(request('filter')==='available')>Stok tersedia</option>
        </select>
        <select name="sort" aria-label="Urutkan katalog">
            <option value="name_asc" @selected(request('sort','name_asc')==='name_asc')>Nama A–Z</option>
            <option value="price_asc" @selected(request('sort')==='price_asc')>Harga Termurah</option>
            <option value="price_desc" @selected(request('sort')==='price_desc')>Harga Termahal</option>
            <option value="stock_desc" @selected(request('sort')==='stock_desc')>Stok Terbanyak</option>
        </select>
    </x-filter-bar>
</section>

@can('sales.manage')
    <details class="accordion section-gap" id="katalog-pdf" data-catalog-export>
        <summary>Opsi unduh katalog PDF</summary>
        <div class="accordion-content catalog-export">
            <div class="heading-actions">
                <a class="btn btn-outline" href="{{ route('catalog.pdf',['scope'=>'all']) }}">Semua produk aktif</a>
                <a class="btn btn-outline" href="{{ route('catalog.pdf',array_filter(['scope'=>'filtered','q'=>request('q'),'filter'=>request('filter'),'category'=>request('category'),'sort'=>request('sort')])) }}">Hasil filter saat ini</a>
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
@forelse($items as $item)
    <article class="product-card">
        <div class="product-visual {{ $item->color }}">
            @if($item->photo_path)
                <img class="product-photo" src="{{ route('catalog.photo',$item) }}" alt="{{ $item->name }}" loading="lazy"/>
            @else
                <x-bag :color="$item->color" :category="$item->category ?? 'Tas Kertas'"/>
                <span class="illustration-label">{{ $item->category ?? 'Ilustrasi produk' }}</span>
            @endif
            <x-badge :value="$item->available>0 ? 'Tersedia' : 'Stok habis'"/>
        </div>
        <div class="product-body">
            <span class="product-code">{{ $item->code }} · {{ $item->category ?? 'Tas Kertas' }}</span>
            <h3>{{ $item->name }}</h3>
            <p>{{ $item->material ?: 'Spesifikasi standar' }}</p>
            <div class="product-details">
                <span>{{ $item->dimensions ?: 'Ukuran kustom' }}</span>
                @if($item->weight_kg)<span>{{ App\Support\Format::qty($item->weight_kg) }} kg</span>@endif
                <span>{{ App\Support\Format::qty($item->available) }} pcs</span>
            </div>
            <div class="product-bottom">
                @can('sales.private')
                    <span class="product-price">{{ $item->price > 0 ? App\Support\Format::money($item->price).' / pcs' : 'Harga belum tersedia' }}</span>
                @else
                    <small class="muted">{{ $item->location }}</small>
                @endcan
                @can('sales.manage')
                    <a class="btn btn-outline btn-sm" href="{{ route('orders.create',['item_id'=>$item->id]) }}">Pesan <x-icon name="arrow"/></a>
                @elseif(auth()->user()->can('warehouse.view'))
                    <a class="btn btn-outline btn-sm" href="{{ route('inventory.show',$item) }}">Lihat stok</a>
                @endcan
            </div>
            @can('production.manage')
                <a class="btn-link" style="margin-top:15px" href="{{ route('bom.edit',$item) }}">Atur BOM standar <x-icon name="arrow"/></a>
            @endcan
        </div>
    </article>
@empty
    <section class="panel full-width"><x-empty title="Produk tidak ditemukan" description="Coba ubah kata kunci, kategori, atau filter stok." icon="bag"/></section>
@endforelse
</div>
{{ $items->links() }}
@endsection

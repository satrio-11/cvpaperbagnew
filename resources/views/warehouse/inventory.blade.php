@extends('layouts.app')
@section('title','Persediaan')
@section('content')
@php
    $kindLabels = ['product' => 'Ready Stock', 'material' => 'Bahan baku'];
    $baseQuery = array_filter(['kind' => request('kind'), 'q' => request('q'), 'filter' => request('filter'), 'view' => $viewMode]);
@endphp
<div class="page-heading">
    <div><h1>Persediaan</h1><p>Pantau stok tersedia, batas minimum, dan kebutuhan pengisian kembali.</p></div>
    @can('warehouse.manage')
        <div class="heading-actions">
            <a class="btn btn-outline" href="{{ route('master.index','items') }}"><x-icon name="box"/>Master bahan</a>
            <a class="btn btn-primary" href="{{ route('purchases.create') }}"><x-icon name="plus"/>Beli bahan</a>
        </div>
    @endcan
</div>

@if($low)
    <section class="next-action-bar is-ready">
        <div class="next-action-copy">
            <span class="stat-icon tone-yellow"><x-icon name="box"/></span>
            <div>
                <strong>{{ $low }} bahan habis atau di bawah minimum</strong>
                <p>{{ $toBuy > 0 ? ($toBuy < $low ? $toBuy.' bahan belum diajukan pembeliannya.' : 'Beli sekaligus sampai target stoknya.') : 'Tidak ada pembelian baru yang perlu diajukan.' }}</p>
            </div>
        </div>
        <div class="next-action-buttons">
            @unless(request('kind') === 'material' && request('filter') === 'attention')
                <a class="btn btn-outline" href="{{ route('inventory.index', ['kind' => 'material', 'filter' => 'attention', 'view' => $viewMode]) }}">Lihat bahan</a>
            @endunless
            @can('purchase.request')
                @if($toBuy > 0)
                    <a class="btn btn-primary" href="{{ route('purchases.create', ['restock' => 1]) }}">Beli semua</a>
                @endif
            @endcan
        </div>
    </section>
@endif

<section class="panel filter-panel {{ $low ? 'section-gap' : '' }}">
    <div class="inv-tabs-row">
        <nav class="tabs" aria-label="Jenis persediaan">
            @foreach(['' => 'Semua item', 'product' => 'Ready Stock', 'material' => 'Bahan baku'] as $v => $label)
                <a class="tab {{ request('kind', '') === $v ? 'active' : '' }}" @if(request('kind', '') === $v) aria-current="page" @endif href="{{ route('inventory.index', array_filter(['kind' => $v, 'q' => request('q'), 'filter' => request('filter'), 'view' => $viewMode])) }}">{{ $label }}</a>
            @endforeach
        </nav>
        <div class="inv-view-toggle" role="group" aria-label="Mode tampilan persediaan">
            <a class="inv-view-btn {{ $viewMode === 'grid' ? 'active' : '' }}" href="{{ route('inventory.index', array_merge($baseQuery, ['view' => 'grid'])) }}" aria-pressed="{{ $viewMode === 'grid' ? 'true' : 'false' }}"><x-icon name="grid"/>Kartu</a>
            <a class="inv-view-btn {{ $viewMode === 'table' ? 'active' : '' }}" href="{{ route('inventory.index', array_merge($baseQuery, ['view' => 'table'])) }}" aria-pressed="{{ $viewMode === 'table' ? 'true' : 'false' }}"><x-icon name="clipboard"/>Tabel</a>
        </div>
    </div>
    <x-filter-bar :action="route('inventory.index')" :reset="request()->anyFilled(['q', 'filter']) ? route('inventory.index', array_filter(['kind' => request('kind'), 'view' => $viewMode])) : null" :count="$items->total().' item'" label="Filter persediaan">
        <input type="hidden" name="kind" value="{{ request('kind') }}">
        <input type="hidden" name="view" value="{{ $viewMode }}">
        <x-search-input label="Cari item atau kode" :value="request('q')"/>
        <select name="filter" aria-label="Kondisi stok">
            <option value="">Semua kondisi stok</option>
            @foreach(['attention' => 'Habis dan stok rendah'] + \App\Models\Item::STOCK_LABELS as $value => $label)
                <option value="{{ $value }}" @selected(request('filter') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </x-filter-bar>

    @if($viewMode === 'table')
        <div class="table-wrap"><table class="wh-compact-table">
            <thead><tr><th>Item</th><th>Tersedia</th><th>Minimum</th><th>Target</th><th>Status</th><th>Rencana pasokan</th><th class="text-right">Aksi</th></tr></thead>
            <tbody>
            @forelse($items as $item)
                @php
                    $purchase = $purchases->get($item->id);
                    $restock = $restocks->get($item->id);
                    $attention = in_array($item->stock_state, ['empty', 'low'], true);
                    $detailUrl = route('inventory.show', ['item' => $item, 'list' => request()->only(['kind', 'q', 'filter', 'page', 'view'])]);
                @endphp
                <tr>
                    <td><a class="document-link" href="{{ $detailUrl }}">{{ $item->name }}</a><span class="subtext">{{ $item->code }} · {{ $kindLabels[$item->kind] ?? $item->kind }}</span></td>
                    <td class="tabular-nums"><strong @class(['text-red' => $attention])>{{ App\Support\Format::qty($item->available) }} {{ $item->unit }}</strong></td>
                    <td class="tabular-nums">{{ $item->minimum == 0 ? '—' : App\Support\Format::qty($item->minimum) }}</td>
                    <td class="tabular-nums">{{ $item->target == 0 ? '—' : App\Support\Format::qty($item->target) }}</td>
                    <td><x-badge :value="\App\Models\Item::STOCK_LABELS[$item->stock_state]"/>
                        @if(($purchase['shortage'] ?? 0) > 0)<span class="subtext">Kurang SPK {{ App\Support\Format::qty($purchase['shortage']) }} {{ $item->unit }}</span>@endif
                    </td>
                    <td>
                        @if(($purchase['suggested'] ?? 0) > 0)<strong>Beli {{ App\Support\Format::qty($purchase['suggested']) }} {{ $item->unit }}</strong>@endif
                        @if(($purchase['ordered'] ?? 0) > 0)<span class="subtext">PO aktif · {{ App\Support\Format::qty($purchase['ordered']) }} {{ $item->unit }}</span>@endif
                        @if(($purchase['pending'] ?? 0) > 0)<span class="subtext">Pengajuan aktif · {{ App\Support\Format::qty($purchase['pending']) }} {{ $item->unit }}</span>@endif
                        @if(($purchase['deadline_gap'] ?? 0) > 0)<span class="subtext text-red">Lewat tenggat SPK</span>@endif
                        @if($restock && $attention && $item->target > 0 && $restock['suggested'] > 0)<strong>Restock {{ $restock['suggested'] }} pcs</strong>@endif
                        @if(($restock['planned'] ?? 0) > 0)<span class="subtext">Restock · {{ $restock['planned'] }} pcs</span>@endif
                    </td>
                    <td class="text-right">
                        @if(($purchase['suggested'] ?? 0) > 0 && auth()->user()->can('purchase.request'))
                            <a class="btn btn-primary btn-sm" href="{{ route('purchases.create', ['item_id' => $item->id, 'recommendation' => 1]) }}">Ajukan beli</a>
                        @else
                            <a class="btn btn-outline btn-sm" href="{{ $detailUrl }}">Kartu stok</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-empty title="Belum ada item yang sesuai" description="Periksa kata kunci dan filter persediaan." icon="box"/></td></tr>
            @endforelse
            </tbody>
        </table></div>
        {{ $items->links() }}
    @endif
</section>

@if($viewMode === 'grid')
    <div class="catalog-grid inv-catalog-grid">
        @forelse($items as $item)
            @php
                $purchase = $purchases->get($item->id);
                $restock = $restocks->get($item->id);
                $attention = in_array($item->stock_state, ['empty', 'low'], true);
                $detailUrl = route('inventory.show', ['item' => $item, 'list' => request()->only(['kind', 'q', 'filter', 'page', 'view'])]);
                $metaSpec = collect([$item->material, $item->dimensions])->filter()->implode(' · ');
                $planHints = [];
                if (($purchase['shortage'] ?? 0) > 0) {
                    $planHints[] = 'Kurang SPK '.App\Support\Format::qty($purchase['shortage']).' '.$item->unit;
                }
                if (($purchase['ordered'] ?? 0) > 0) {
                    $planHints[] = 'PO aktif '.App\Support\Format::qty($purchase['ordered']).' '.$item->unit;
                } elseif (($purchase['pending'] ?? 0) > 0) {
                    $planHints[] = 'Pengajuan aktif '.App\Support\Format::qty($purchase['pending']).' '.$item->unit;
                }
                if ($restock && $attention && $item->target > 0 && $restock['suggested'] > 0) {
                    $planHints[] = 'Restock '.$restock['suggested'].' pcs';
                } elseif (($restock['planned'] ?? 0) > 0) {
                    $planHints[] = 'Restock terencana '.$restock['planned'].' pcs';
                }
            @endphp
            <article class="product-card inv-card">
                <a href="{{ $detailUrl }}" class="product-visual catalog-visual" aria-label="Buka kartu stok {{ $item->name }}">
                    <x-catalog-image :item="$item"/>
                </a>
                <div class="product-body catalog-product-body">
                    <div class="catalog-card-meta">
                        <span class="type-label">{{ $kindLabels[$item->kind] ?? $item->kind }}</span>
                        <span class="product-code">{{ $item->code }}</span>
                    </div>
                    <h2><a href="{{ $detailUrl }}" class="inv-card-title">{{ $item->name }}</a></h2>
                    @if($metaSpec)
                        <p>{{ $metaSpec }}</p>
                    @endif
                    <div class="catalog-stock">
                        <x-badge :value="\App\Models\Item::STOCK_LABELS[$item->stock_state]"/>
                        @if($item->reserved > 0)
                            <span class="inv-reserved-note">Alokasi {{ App\Support\Format::qty($item->reserved) }}</span>
                        @endif
                    </div>
                    <div class="inv-card-stats">
                        <div>
                            <span>Tersedia</span>
                            <strong @class(['text-red' => $attention])>{{ App\Support\Format::qty($item->available) }} {{ $item->unit }}</strong>
                        </div>
                        <div>
                            <span>Min.</span>
                            <strong>{{ $item->minimum == 0 ? '—' : App\Support\Format::qty($item->minimum) }}</strong>
                        </div>
                        <div>
                            <span>Target</span>
                            <strong>{{ $item->target == 0 ? '—' : App\Support\Format::qty($item->target) }}</strong>
                        </div>
                    </div>
                    @if(! empty($planHints))
                        <p class="inv-card-hint @if(($purchase['deadline_gap'] ?? 0) > 0) text-red @endif">{{ implode(' · ', $planHints) }}</p>
                    @elseif($item->kind === 'custom')
                        <p class="inv-card-hint">Sesuai pesanan</p>
                    @endif
                    <div class="product-bottom inv-card-footer">
                        <div class="catalog-card-actions inv-card-actions">
                            <a class="btn btn-outline btn-sm" href="{{ $detailUrl }}">Kartu stok</a>
                            @if(($purchase['suggested'] ?? 0) > 0 && auth()->user()->can('purchase.request'))
                                <a class="btn btn-primary btn-sm" href="{{ route('purchases.create', ['item_id' => $item->id, 'recommendation' => 1]) }}">Beli {{ App\Support\Format::qty($purchase['suggested']) }}</a>
                            @endif
                        </div>
                    </div>
                </div>
            </article>
        @empty
            <section class="panel full-width"><x-empty title="Belum ada item yang sesuai" description="Periksa kata kunci dan filter persediaan." icon="box"/></section>
        @endforelse
    </div>
    {{ $items->links() }}
@endif
@endsection

@props(['item', 'decorative' => false])

@if($item->photo_path)
    <img class="product-photo" src="{{ route('catalog.photo', $item) }}" alt="{{ $decorative ? '' : $item->name }}" loading="lazy" decoding="async">
@else
    @php
        $fallbackFile = $item->kind === 'material'
            ? (\App\Support\MaterialCatalog::groupOf($item).'.jpg')
            : 'produk-umum.jpg';
        $fallbackPath = 'assets/materials/'.$fallbackFile;
        $hasFallback = file_exists(public_path($fallbackPath));
    @endphp
    @if($hasFallback)
        <img class="product-photo catalog-illustration" src="{{ asset($fallbackPath) }}" alt="{{ $decorative ? '' : 'Ilustrasi '.$item->name }}" loading="lazy" decoding="async">
        <span class="catalog-illus-badge" aria-hidden="true">Ilustrasi</span>
    @else
        <span class="catalog-no-photo">
            <x-icon name="image"/>
            <small>Foto belum tersedia</small>
        </span>
    @endif
@endif

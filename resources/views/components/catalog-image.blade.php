@props(['item', 'decorative' => false])

@if($item->photo_path)
    <img class="product-photo" src="{{ route('catalog.photo', $item) }}" alt="{{ $decorative ? '' : $item->name }}" loading="lazy" decoding="async">
@else
    <span class="catalog-no-photo">
        <x-icon name="image"/>
        <small>Foto belum tersedia</small>
    </span>
@endif

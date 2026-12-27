<dialog class="form-dialog product-picker" data-product-picker aria-labelledby="product-picker-title">
    <div class="form-dialog-header">
        <h2 id="product-picker-title">Pilih produk katalog</h2>
        <form method="dialog">
            <button class="icon-button" aria-label="Tutup pemilih produk"><x-icon name="close"/></button>
        </form>
    </div>
    <div class="form-dialog-body">
        <x-search-input label="Cari nama, kategori, atau kode produk" data-picker-search autofocus autocomplete="off"/>
        <p data-picker-empty hidden>Produk tidak ditemukan.</p>
        <div class="product-picker-grid">
            @foreach($products as $product)
                <button class="product-picker-option" type="button" data-picker-product="{{ $product->id }}"
                    data-search="{{ implode(' ', [$product->name, $product->code, $product->catalog_group, $product->catalog_metadata['name'] ?? '']) }}">
                    <span class="picker-photo"><x-catalog-image :item="$product" decorative/></span>
                    <strong>{{ $product->name }}</strong>
                    <small>{{ App\Support\Format::money($product->price) }} · {{ App\Support\Format::qty($product->available) }} pcs</small>
                </button>
            @endforeach
        </div>
    </div>
</dialog>

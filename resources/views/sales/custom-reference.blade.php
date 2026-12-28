<div class="full-width">
    <x-field label="Produk katalog acuan (opsional)" name="produk_acuan_id">
        <select id="produk_acuan_id" name="produk_acuan_id" data-select-search="Cari produk acuan" data-catalog-reference>
            <option value="">Spesifikasi baru</option>
            @foreach($referenceProducts as $product)
                @php($ref = \App\Support\CatalogReferenceSpec::forItem($product))
                <option value="{{ $product->id }}" @selected(old('produk_acuan_id',request('produk_acuan_id')) == $product->id)
                    data-product-name="{{ $product->name }}"
                    data-spec-source="{{ $ref['source'] }}"
                    data-specification="{{ json_encode($ref['specification'], JSON_UNESCAPED_UNICODE) }}">
                    {{ $product->name }} · {{ $product->code }}
                </option>
            @endforeach
        </select>
    </x-field>
    <p class="subtext" data-reference-hint hidden></p>
    <button type="button" class="btn btn-outline btn-sm section-gap" data-copy-specification hidden>Salin ulang spesifikasi acuan</button>
</div>

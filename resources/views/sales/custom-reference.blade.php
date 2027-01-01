<div class="full-width">
    <x-field label="Produk katalog acuan (opsional)" name="produk_acuan_id">
        <select id="produk_acuan_id" name="produk_acuan_id" data-catalog-reference>
            <option value="" data-uses-handle="1" data-category="paperbag">Spesifikasi baru</option>
            @foreach($referenceProducts as $product)
                @php($ref = \App\Support\CatalogReferenceSpec::forItem($product))
                <option value="{{ $product->id }}" @selected(old('produk_acuan_id', request('produk_acuan_id')) == $product->id)
                    data-product-name="{{ $product->name }}"
                    data-spec-source="{{ $ref['source'] }}"
                    data-category="{{ $ref['category'] }}"
                    data-uses-handle="{{ $ref['uses_handle'] ? '1' : '0' }}"
                    data-specification="{{ json_encode($ref['fields'], JSON_UNESCAPED_UNICODE) }}">
                    {{ $product->name }} · {{ $product->code }}
                </option>
            @endforeach
        </select>
    </x-field>
</div>

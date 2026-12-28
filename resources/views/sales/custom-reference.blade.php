<div class="full-width">
    <x-field label="Produk katalog acuan (opsional)" name="produk_acuan_id">
        <select id="produk_acuan_id" name="produk_acuan_id" data-select-search="Cari produk acuan" data-catalog-reference>
            <option value="">Spesifikasi baru</option>
            @foreach($referenceProducts as $product)
                @php
                    $specification = array_replace(array_filter($product->only(['material', 'dimensions'])),
                        array_filter(\Illuminate\Support\Arr::only($product->spesifikasi_bom ?? [], array_keys(\App\Support\MaterialRecommendation::FIELDS))));
                @endphp
                <option value="{{ $product->id }}" @selected(old('produk_acuan_id',request('produk_acuan_id')) == $product->id)
                    data-product-name="{{ $product->name }}" data-specification="{{ json_encode($specification) }}">
                    {{ $product->name }} · {{ $product->code }}
                </option>
            @endforeach
        </select>
    </x-field>
    <button type="button" class="btn btn-outline btn-sm section-gap" data-copy-specification hidden>Salin spesifikasi acuan</button>
</div>

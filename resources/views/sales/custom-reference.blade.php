<div class="full-width">
    <x-field label="Produk katalog acuan (opsional)" name="produk_acuan_id">
        <select id="produk_acuan_id" name="produk_acuan_id" data-select-search="Cari produk acuan" data-catalog-reference>
            <option value="">Spesifikasi baru</option>
            @foreach($referenceProducts as $product)
                <option value="{{ $product->id }}" @selected(old('produk_acuan_id',request('produk_acuan_id')) == $product->id)
                    data-specification="{{ json_encode(App\Support\CustomSpecification::values($product->spesifikasi_bom ?? array_filter($product->only(['material','dimensions']))) + ['print' => $product->spesifikasi_bom['print'] ?? null]) }}">
                    {{ $product->name }} · {{ $product->code }}
                </option>
            @endforeach
        </select>
    </x-field>
    <button type="button" class="btn btn-outline btn-sm section-gap" data-copy-specification hidden>Salin spesifikasi acuan</button>
</div>

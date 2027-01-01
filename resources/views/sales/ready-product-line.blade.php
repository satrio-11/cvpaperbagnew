<div class="line-row ready-product-line" data-line>
    <div class="ready-product-select-col">
        <x-field label="Produk katalog" name="lines[{{ $index }}][item_id]" :required="true">
            <select name="lines[{{ $index }}][item_id]" id="lines[{{ $index }}][item_id]" data-ready-product required>
                <option value="">Pilih produk</option>
                @foreach($products as $product)
                    <option value="{{ $product->id }}" data-price="{{ $product->price }}" data-stock="{{ $product->available }}"
                        data-photo="{{ $product->photo_path ? route('catalog.photo', $product) : '' }}"
                        @selected(($line['item_id'] ?? null) == $product->id)>{{ $product->name }}</option>
                @endforeach
            </select>
        </x-field>
    </div>
    <div class="ready-product-qty-col">
        <x-field label="Jumlah (pcs)" name="lines[{{ $index }}][quantity]" type="number" :value="$line['quantity'] ?? 1" min="1" max="1000000" :required="true" data-quantity/>
    </div>
    <button type="button" class="icon-button ready-product-remove" data-remove-line aria-label="Hapus produk" title="Hapus produk"><x-icon name="close"/></button>
    <div class="ready-product-preview">
        <img data-selected-product-photo alt="" hidden width="52" height="52">
        <div class="ready-product-preview-meta">
            <button class="btn btn-outline btn-sm" type="button" data-open-product-picker><x-icon name="image"/>Pilih lewat foto</button>
            <small data-stock-hint aria-live="polite"></small>
        </div>
    </div>
</div>

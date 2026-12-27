@php
    $current = $currentSpec ?? [];
    $selected = App\Support\CustomSpecification::values(old('specification', $current));
    $previous = App\Support\CustomSpecification::values($current);
    $variantValues = $specificationVariants->pluck('values')->all();
    if ($current) {
        $variantValues[] = $previous;
    }
@endphp
<div class="form-grid full-width" data-custom-specification data-variants="{{ json_encode($variantValues) }}">
    @if($specificationVariants->isEmpty())
        <p class="inline-note full-width">Spesifikasi aktif belum tersedia. Hubungi Kepala Produksi untuk melengkapi standar bahan.</p>
    @endif
    @foreach(App\Support\CustomSpecification::OPTIONS as $key)
        @php
            $label = App\Support\MaterialRecommendation::FIELDS[$key][0];
            $options = $specificationVariants->mapWithKeys(fn ($variant) => [$variant['values'][$key] => $key === 'dimensions' ? $variant['values'][$key] : $variant['labels'][$key]])->sort(SORT_NATURAL | SORT_FLAG_CASE);
            if (filled($previous[$key]) && ! $options->has($previous[$key])) {
                $options->put($previous[$key], $current[$key].' (data tersimpan)');
            }
        @endphp
        <x-field :label="$label" :name="'specification['.$key.']'" :required="true">
            <select id="specification-{{ $key }}" name="specification[{{ $key }}]" data-specification-field="{{ $key }}" data-select-search="Cari {{ strtolower($label) }}" required>
                <option value="">Pilih {{ strtolower($label) }}</option>
                @foreach($options as $value => $text)
                    <option value="{{ $value }}" @selected($selected[$key] === (string) $value)>{{ $text }}</option>
                @endforeach
            </select>
        </x-field>
    @endforeach
    <x-field label="Cetakan dan warna" name="specification[print]" :value="$current['print'] ?? null" maxlength="200" :required="true"/>
</div>

@php
    $selected = $materials->firstWhere('id', $row['item_id'] ?? null);
    $rate = $rates->get($selected?->id);
    $perUnitVal = $row['per_unit'] ?? ($rate?->per_unit !== null ? (float) $rate->per_unit : '');
    $reserveVal = $row['cadangan_persen'] ?? ($rate?->cadangan_persen !== null ? (float) $rate->cadangan_persen : '');
@endphp
<tr role="row" data-line @if(isset($row['automatic'])) data-use-standard @endif>
    <td role="cell" class="material-select">
        <x-field label="Bahan baku" name="materials[{{ $i }}][item_id]" :required="true">
            <select name="materials[{{ $i }}][item_id]" id="materials[{{ $i }}][item_id]" required data-plan-item>
                <option value="">Pilih bahan</option>
                @foreach($materials as $material)
                    @php
                        $line = $rates->get($material->id);
                    @endphp
                    <option value="{{ $material->id }}" data-unit="{{ $material->unit }}"
                        data-precision="{{ $material->usesWholeUnits() ? 1 : 1000 }}"
                        data-step="{{ $material->planningStep() }}"
                        @if($line) data-rate="{{ $line->per_unit }}" data-reserve="{{ (float) $line->cadangan_persen }}" data-note="{{ $line->catatan }}" @endif
                        @selected($selected?->id === $material->id)>{{ $material->name }}</option>
                @endforeach
            </select>
        </x-field>
        <small class="subtext" data-plan-note>{{ $rate?->catatan }}</small>
    </td>
    <td role="cell" class="material-unit-cell"><span class="material-mobile-label">Satuan</span><span data-plan-unit>{{ $selected?->unit ?? '—' }}</span></td>
    <td role="cell" class="material-num-cell">
        <x-field label="Pemakaian / pcs" name="materials[{{ $i }}][per_unit]" type="number" min="0.00001" max="10000" step="0.00001"
            :value="$perUnitVal" placeholder="0" data-plan-rate-input/>
    </td>
    <td role="cell" class="material-num-cell">
        <x-field label="Cadangan (%)" name="materials[{{ $i }}][cadangan_persen]" type="number" min="0" max="100" step="0.01"
            :value="$reserveVal" placeholder="0" data-plan-reserve/>
    </td>
    <td role="cell" class="material-num-cell">
        <x-field label="Total kebutuhan" name="materials[{{ $i }}][quantity]" type="number"
            :value="$row['quantity'] ?? null" :min="$selected?->planningStep() ?? 0.001"
            :step="$selected?->planningStep() ?? 0.001" max="10000000" :required="true" data-plan-quantity/>
    </td>
    <td role="cell" class="text-right material-remove-cell"><button type="button" class="icon-button material-line-remove" data-remove-line aria-label="Hapus bahan"><x-icon name="close"/></button></td>
</tr>

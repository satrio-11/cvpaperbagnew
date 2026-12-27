@php
    $selected = $materials->firstWhere('id', $row['item_id'] ?? null);
    $rate = $rates->get($selected?->id);
    $selectedStock = $availability->get($selected?->id);
    $balance = $selectedStock['available'] ?? 0;
    $missing = $selected ? max(0, round((float) ($row['quantity'] ?? 0) - $balance, 3)) : 0;
    $status = $selected ? ($balance <= 0 ? 'Habis' : ($missing > 0 ? 'Kurang' : 'Cukup')) : '—';
    $tone = ['Habis'=>'red','Kurang'=>'yellow','Cukup'=>'green','—'=>'gray'][$status];
@endphp
<tr role="row" data-line @if(isset($row['automatic'])) data-use-standard @endif>
    <td role="cell" class="material-select">
        <x-field label="Bahan baku" name="materials[{{ $i }}][item_id]" :required="true">
            <select name="materials[{{ $i }}][item_id]" id="materials[{{ $i }}][item_id]" required data-plan-item>
                <option value="">Pilih bahan</option>
                @foreach($materials as $material)
                    @php($line = $rates->get($material->id))
                    @php($stock = $availability->get($material->id))
                    <option value="{{ $material->id }}" data-unit="{{ $material->unit }}"
                        data-precision="{{ $material->usesWholeUnits() ? 1 : 1000 }}"
                        data-step="{{ $material->planningStep() }}"
                        data-available="{{ $stock['available'] }}" data-physical="{{ $stock['physical'] }}" data-held="{{ $stock['held'] }}"
                        data-stock-checked="{{ (int) $stock['stock_checked'] }}"
                        @if($line) data-rate="{{ $line->per_unit }}" data-reserve="{{ (float) $line->cadangan_persen }}" data-note="{{ $line->catatan }}" @endif
                        @selected($selected?->id === $material->id)>{{ $material->name }} ({{ $material->unit }})</option>
                @endforeach
            </select>
        </x-field>
        <small class="subtext" data-plan-note>{{ $rate?->catatan }}</small>
    </td>
    <td role="cell" class="text-right"><span class="material-mobile-label">Standar per pcs</span><span data-plan-rate>{{ $rate ? App\Support\Format::qty($rate->per_unit,5).' '.$selected->unit : '—' }}</span></td>
    <td role="cell">
        <x-field label="Cadangan (%)" name="materials[{{ $i }}][cadangan_persen]" type="number" min="0" max="100" step="0.01"
            :value="$row['cadangan_persen'] ?? $rate?->cadangan_persen" data-plan-reserve :disabled="!$rate"/>
    </td>
    <td role="cell">
        <input type="hidden" name="materials[{{ $i }}][seen_available]" value="{{ $selectedStock['available'] ?? '' }}" data-plan-seen>
        <x-field label="Total kebutuhan" name="materials[{{ $i }}][quantity]" type="number"
            :value="$row['quantity'] ?? null" :min="$selected?->planningStep() ?? 0.001"
            :step="$selected?->planningStep() ?? 0.001" max="10000000" :required="true" data-plan-quantity/>
        <small class="subtext" data-plan-adjustment></small>
    </td>
    <td role="cell" class="text-right"><span class="material-mobile-label">Stok tersedia</span><span data-plan-stock>{{ $selected ? App\Support\Format::qty($balance).' '.$selected->unit : '—' }}</span>
        <small class="subtext" data-plan-breakdown>@if($selectedStock)Fisik {{ App\Support\Format::qty($selectedStock['physical']) }} · Terikat {{ App\Support\Format::qty($selectedStock['held']) }}@if(!$selectedStock['stock_checked']) · Opname belum tercatat @endif @endif</small>
    </td>
    <td role="cell" class="text-right"><span class="material-mobile-label">Kekurangan</span><span data-plan-missing>{{ $selected ? App\Support\Format::qty($missing).' '.$selected->unit : '—' }}</span></td>
    <td role="cell"><x-badge :value="$status" :tone="$tone" data-plan-status/></td>
    <td role="cell" class="text-right"><button type="button" class="icon-button" data-remove-line aria-label="Hapus bahan"><x-icon name="close"/></button></td>
</tr>

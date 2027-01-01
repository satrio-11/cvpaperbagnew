<tr class="bom-entry" data-line>
    <td>
        <x-field label="Bahan dan satuan" name="materials[{{ $i }}][material_id]" :required="true">
            <select name="materials[{{ $i }}][material_id]" id="materials[{{ $i }}][material_id]" required data-select-search="Cari bahan">
                <option value="">Pilih bahan</option>
                @foreach($materials as $material)
                    <option value="{{ $material->id }}" @selected(($row['material_id'] ?? null) == $material->id)>{{ $material->name }} ({{ $material->unit }})</option>
                @endforeach
            </select>
        </x-field>
    </td>
    <td>
        <x-field label="Pemakaian per pcs" name="materials[{{ $i }}][per_unit]" type="number" step="0.00001" min="0.00001"
            :value="$row['per_unit'] ?? null" :required="true"/>
    </td>
    <td>
        <x-field label="Cadangan (%)" name="materials[{{ $i }}][cadangan_persen]" type="number" step="0.01" min="0" max="100"
            :value="$row['cadangan_persen'] ?? 0"/>
    </td>
    <td>
        <x-field label="Catatan pemakaian" name="materials[{{ $i }}][catatan]" :value="$row['catatan'] ?? null"
            maxlength="2000" placeholder="Contoh: 4 alas per lembar"/>
    </td>
    <td class="text-right">
        <button type="button" class="icon-button" data-remove-line aria-label="Hapus bahan"><x-icon name="close"/></button>
    </td>
</tr>


@extends('layouts.app')
@section('title','BOM produk')
@section('content')
<a class="back-link" href="{{ route('bom.index') }}"><x-icon name="arrow"/>Kembali ke standar bahan</a><div class="page-heading"><div><h1>{{ $item->name }}</h1><p>{{ $item->code }} · {{ $item->dimensions ?: 'Ukuran belum diisi' }} · {{ $item->material ?: 'Bahan utama belum diisi' }}</p></div></div><form method="post" action="{{ route('bom.save',$item) }}" class="form-panel">
<div class="form-section-heading"><div><h2>Kebutuhan per unit</h2><p>Gunakan satuan yang tercantum pada master bahan. Jumlah ini menjadi acuan perhitungan SPK baru.</p></div></div>
@csrf<div data-repeater><div data-lines>
@foreach(old('materials',$item->bom->isNotEmpty() ? $item->bom->toArray() : [['material_id'=>null,'per_unit'=>null]]) as $i=>$b)<div class="line-row bom-row" data-line><x-field label="Bahan dan satuan" name="materials[{{ $i }}][material_id]"><select name="materials[{{ $i }}][material_id]" id="materials[{{ $i }}][material_id]" required><option value="">Pilih bahan</option>
@foreach($materials as $m)<option value="{{ $m->id }}" 
@selected($b['material_id']==$m->id)>{{ $m->name }} ({{ $m->unit }})</option>
@endforeach</select></x-field><x-field label="Jumlah per unit" name="materials[{{ $i }}][per_unit]" type="number" step="0.00001" min="0.00001" :value="$b['per_unit']" :required="true"/><button type="button" class="icon-button" data-remove-line aria-label="Hapus bahan"><x-icon name="close"/></button></div>
@endforeach</div><button type="button" class="add-row" data-add-line><x-icon name="plus"/>Tambah bahan</button><template><div class="line-row bom-row" data-line><x-field label="Bahan dan satuan" name="materials[0][material_id]"><select name="materials[0][material_id]" id="materials[0][material_id]" required><option value="">Pilih bahan</option>
@foreach($materials as $m)<option value="{{ $m->id }}">{{ $m->name }} ({{ $m->unit }})</option>
@endforeach</select></x-field><x-field label="Jumlah per unit" name="materials[0][per_unit]" type="number" step="0.00001" min="0.00001" :required="true"/><button type="button" class="icon-button" data-remove-line aria-label="Hapus bahan"><x-icon name="close"/></button></div></template></div>
<div class="form-actions"><a class="btn btn-outline" href="{{ route('bom.index') }}">Batal</a><button class="btn btn-primary">Simpan BOM</button></div></form>
@endsection

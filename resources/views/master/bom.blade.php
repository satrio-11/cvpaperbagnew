
@extends('layouts.app')
@section('title','BOM produk')
@section('content')
<a class="back-link" href="{{ route('catalog') }}"><x-icon name="arrow"/>Kembali ke katalog</a><div class="page-heading"><div><h1>Kebutuhan bahan standar</h1><p>{{ $item->name }} · BOM = Bill of Materials, kebutuhan bahan per satu produk.</p></div></div><form method="post" action="{{ route('bom.save',$item) }}" class="form-panel">
@csrf<div data-repeater><div data-lines>
@foreach(old('materials',$item->bom->isNotEmpty() ? $item->bom->toArray() : [['material_id'=>$materials->first()?->id,'per_unit'=>1.04]]) as $i=>$b)<div class="line-row bom-row" data-line><x-field label="Bahan" name="materials[{{ $i }}][material_id]"><select name="materials[{{ $i }}][material_id]">
@foreach($materials as $m)<option value="{{ $m->id }}" 
@selected($b['material_id']==$m->id)>{{ $m->name }} ({{ $m->unit }})</option>
@endforeach</select></x-field><x-field label="Kebutuhan / pcs" name="materials[{{ $i }}][per_unit]" type="number" step="0.00001" min="0.00001" :value="$b['per_unit']" :required="true"/><button type="button" class="icon-button" data-remove-line aria-label="Hapus bahan"><x-icon name="close"/></button></div>
@endforeach</div><button type="button" class="add-row" data-add-line><x-icon name="plus"/>Tambah bahan</button><template><div class="line-row bom-row" data-line><x-field label="Bahan" name="materials[0][material_id]"><select name="materials[0][material_id]">
@foreach($materials as $m)<option value="{{ $m->id }}">{{ $m->name }} ({{ $m->unit }})</option>
@endforeach</select></x-field><x-field label="Kebutuhan / pcs" name="materials[0][per_unit]" type="number" step="0.00001" min="0.00001" value="1" :required="true"/><button type="button" class="icon-button" data-remove-line aria-label="Hapus bahan"><x-icon name="close"/></button></div></template></div><p class="inline-note section-gap">Contoh: 1,04 lembar per pcs sudah termasuk toleransi 4%. SPK mengambil jumlah target × nilai ini; Kepala Produksi dapat menyesuaikan sebelum menerbitkan.</p><div class="form-actions"><button class="btn btn-primary">Simpan BOM standar</button></div></form>
@endsection

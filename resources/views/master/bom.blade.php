@extends('layouts.app')
@section('title','BOM produk')
@section('content')
<a class="back-link" href="{{ route('bom.index') }}"><x-icon name="arrow"/>Kembali ke standar bahan</a>
<div class="page-heading">
    <div><h1>{{ $item->name }}</h1><p>{{ $item->code }} · {{ $item->dimensions ?: 'Ukuran belum diisi' }} · {{ $item->material ?: 'Bahan utama belum diisi' }}</p></div>
</div>
<form method="post" action="{{ route('bom.save',$item) }}" class="form-stack">
    @csrf
    <section class="form-panel">
        <div class="form-section-heading">
            <div><h2>Kebutuhan per unit</h2><p>Gunakan satuan dari master bahan. Untuk kertas, masukkan pemakaian berdasarkan ukuran lembar dan pola potong yang telah diperiksa.</p></div>
        </div>
        <div data-repeater>
            <div data-lines>
                @foreach(old('materials', $item->bom->isNotEmpty() ? $item->bom->toArray() : [[]]) as $i=>$row)
                    @include('master.bom-row')
                @endforeach
            </div>
            <button type="button" class="add-row" data-add-line><x-icon name="plus"/>Tambah bahan</button>
            <template>@include('master.bom-row',['i'=>0,'row'=>[]])</template>
        </div>
    </section>
    <section class="form-panel">
        <div class="form-section-heading"><div><h2>Spesifikasi acuan Custom</h2><p>Isi spesifikasi yang sesuai dengan pemakaian bahan di atas. BOM dapat direkomendasikan jika seluruh spesifikasi cocok dengan pesanan.</p></div></div>
        <label class="checkbox">
            <input type="hidden" name="cocokkan_spesifikasi" value="0">
            <input type="checkbox" name="cocokkan_spesifikasi" value="1" @checked(old('cocokkan_spesifikasi', (bool) $item->spesifikasi_bom))>
            Gunakan untuk pencocokan otomatis pesanan Custom
        </label>
        <div class="form-grid section-gap">
            @foreach(App\Support\MaterialRecommendation::FIELDS as $key => [$label,$limit])
                @if($key === 'grammage')
                    <x-field :label="$label" name="spesifikasi[grammage]" type="number" min="50" max="600" :value="$item->spesifikasi_bom[$key] ?? null"/>
                @else
                    <x-field :label="$label" :name="'spesifikasi['.$key.']'" :maxlength="$limit"
                        :value="$item->spesifikasi_bom[$key] ?? match($key) {'dimensions'=>$item->dimensions, 'material'=>$item->material, default=>null}"/>
                @endif
            @endforeach
            @foreach(['material_item_id' => 'Barang Gudang untuk bahan utama', 'handle_item_id' => 'Barang Gudang untuk tali'] as $key => $label)
                <x-field :label="$label" :name="'spesifikasi['.$key.']'">
                    <select id="spesifikasi-{{ $key }}" name="spesifikasi[{{ $key }}]" data-select-search="Cari barang Gudang">
                        <option value="">Tanpa pemetaan</option>
                        @foreach($materials as $material)
                            <option value="{{ $material->id }}" @selected((int) old('spesifikasi.'.$key, $item->spesifikasi_bom[$key] ?? null) === $material->id)>
                                {{ $material->code }} · {{ $material->name }} ({{ $material->unit }})
                            </option>
                        @endforeach
                    </select>
                </x-field>
            @endforeach
        </div>
        <div class="form-actions"><a class="btn btn-outline" href="{{ route('bom.index') }}">Batal</a><button class="btn btn-primary" data-testid="bom-simpan">Simpan BOM</button></div>
    </section>
</form>
@endsection

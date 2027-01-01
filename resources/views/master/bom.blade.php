@extends('layouts.app')
@section('title','BOM produk')
@section('content')
<a class="back-link" href="{{ route('bom.index') }}"><x-icon name="arrow"/>Kembali ke standar bahan</a>
<div class="page-heading">
    <div>
        <h1>{{ $item->name }}</h1>
        <p>{{ $item->code }} · {{ $item->dimensions ?: 'Ukuran belum diisi' }} · {{ $item->material ?: 'Bahan utama belum diisi' }}</p>
    </div>
</div>
<form method="post" action="{{ route('bom.save', $item) }}" class="form-stack">
    @csrf
    <section class="form-panel">
        <div class="form-section-heading">
            <div>
                <h2>Kebutuhan per unit (BOM)</h2>
                <p>Gunakan satuan dari master bahan. Satuan lembar, buah, dan pcs pada rencana SPK dibulatkan ke atas menjadi bilangan bulat.</p>
            </div>
        </div>
        <div data-repeater>
            <div class="table-wrap material-plan-wrap">
                <table class="work-table bom-table" aria-label="Tabel kebutuhan bahan BOM">
                    <thead>
                        <tr>
                            <th>Bahan &amp; satuan</th>
                            <th>Pemakaian per pcs</th>
                            <th>Cadangan (%)</th>
                            <th>Catatan pemakaian</th>
                            <th class="text-right"><span class="visually-hidden">Aksi</span></th>
                        </tr>
                    </thead>
                    <tbody data-lines>
                        @foreach(old('materials', $item->bom->isNotEmpty() ? $item->bom->toArray() : [[]]) as $i => $row)
                            @include('master.bom-row')
                        @endforeach
                    </tbody>
                </table>
            </div>
            <button type="button" class="add-row" data-add-line><x-icon name="plus"/>Tambah bahan</button>
            <template>@include('master.bom-row', ['i' => 0, 'row' => []])</template>
        </div>
    </section>

    @if($item->kind !== 'bom_template')
    <section class="form-panel">
        <div class="form-section-heading">
            <div>
                <h2>Spesifikasi acuan Custom</h2>
                <p>Isi 6 atribut spesifikasi yang sesuai dengan BOM di atas. SPK Custom otomatis mencocokkan atribut ini.</p>
            </div>
        </div>
        <label class="checkbox">
            <input type="hidden" name="cocokkan_spesifikasi" value="0">
            <input type="checkbox" name="cocokkan_spesifikasi" value="1" @checked(old('cocokkan_spesifikasi', (bool) $item->spesifikasi_bom))>
            Gunakan untuk pencocokan otomatis pesanan Custom
        </label>
        <div class="form-grid section-gap">
            @foreach(App\Support\MaterialRecommendation::FIELDS as $key => [$label, $limit])
                @if($key === 'grammage')
                    <x-field :label="$label" name="spesifikasi[grammage]" type="number" min="50" max="600" :value="$item->spesifikasi_bom[$key] ?? null"/>
                @else
                    <x-field :label="$label" :name="'spesifikasi['.$key.']'" :maxlength="$limit"
                        :value="$item->spesifikasi_bom[$key] ?? match($key) {'dimensions' => $item->dimensions, 'material' => $item->material, default => null}"/>
                @endif
            @endforeach
        </div>
        <div class="form-actions">
            <a class="btn btn-outline" href="{{ route('bom.index') }}">Batal</a>
            <button class="btn btn-primary" data-testid="bom-simpan">Simpan BOM</button>
        </div>
    </section>
    @else
    <section class="form-panel">
        <p class="subtext">Template kategori dipakai otomatis sebagai estimasi awal ketika produk belum memiliki BOM khusus.</p>
        <div class="form-actions">
            <a class="btn btn-outline" href="{{ route('bom.index') }}">Batal</a>
            <button class="btn btn-primary" data-testid="bom-simpan">Simpan BOM kategori</button>
        </div>
    </section>
    @endif
</form>
@endsection

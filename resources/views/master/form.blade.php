
@extends('layouts.app')
@section('title',$label)
@section('content')
<a class="back-link" href="{{ route('master.index',$kind) }}"><x-icon name="arrow"/>Kembali ke {{ strtolower($label) }}</a><div class="page-heading"><div><h1>{{ $row->exists ? 'Ubah':'Tambah' }} {{ strtolower($label) }}</h1><p>Data historis transaksi tetap menggunakan snapshot pada saat dibuat.</p></div></div><form method="post" enctype="multipart/form-data" action="{{ route('master.save',array_filter([$kind,$row->id])) }}">
@csrf<div class="form-layout"><section class="form-panel"><div class="form-grid"><x-field label="Nama" name="name" :value="$row->name" :required="true"/>
@if(in_array($kind,['customers','suppliers']))
    @include('master.contact-fields', ['contact' => $row])
@endif
@if(in_array($kind,['items','products']))<x-field label="Kode unik" name="code" :value="$row->code" :required="true"/>
@if($row->exists)
    <x-field label="Satuan" name="unit_display" :value="$row->unit" disabled/>
@else
<x-field label="Satuan" name="unit"><select name="unit">
@foreach($kind==='products' ? ['pcs'] : ['lembar','kg','gram','meter','liter','pcs','buah'] as $unit)<option value="{{ $unit }}"
@selected(old('unit',$row->unit)===$unit)>{{ $unit }}</option>
@endforeach</select></x-field>
@endif
<x-field label="Bahan / jenis" name="material" :value="$row->material"/><x-field label="Dimensi" name="dimensions" :value="$row->dimensions"/>
<x-field label="Kategori" name="category"><select name="category">
@if($kind === 'products')
    @foreach(App\Models\Item::CATEGORIES as $cat)<option value="{{ $cat }}" @selected(old('category',$row->category ?: 'Tas Kertas')===$cat)>{{ $cat }}</option>@endforeach
@else
    <option value="Bahan Baku" @selected(old('category',$row->category ?: 'Bahan Baku')==='Bahan Baku')>Bahan Baku</option>
@endif</select></x-field>
<x-field label="Berat satuan (kg)" name="weight_kg" type="number" step="0.001" min="0" :value="$row->weight_kg"/>
@if($kind === 'items')
    <x-field label="Biaya standar / HPP (Rp)" name="cost_price" type="number" min="0" :value="$row->cost_price ?? 0"/>
@endif
<x-field label="Warna ilustrasi" name="color"><select name="color">
@foreach(['kraft'=>'Kraft','cream'=>'Krem','navy'=>'Biru tua','white'=>'Putih'] as $v=>$label)<option value="{{ $v }}" 
@selected(old('color',$row->color)===$v)>{{ $label }}</option>
@endforeach</select></x-field>
@if($kind === 'items')
    <x-field label="Stok minimum" name="minimum" type="number" step="0.001" min="0" :value="$row->minimum ?? 0" :required="true"/>
    <x-field label="Target stok" name="target" type="number" step="0.001" min="0" :value="$row->target ?? 0" :required="true"/>
@endif
<x-field label="Lokasi penyimpanan" name="location" :value="$row->location ?? 'Gudang utama'" :required="true"/><x-field label="Supplier utama (opsional)" name="supplier_id"><select name="supplier_id" id="supplier_id" data-select-search="Cari supplier"><option value="">Tidak ditetapkan</option>
@foreach($suppliers as $s)<option value="{{ $s->id }}" 
@selected(old('supplier_id',$row->supplier_id)==$s->id)>{{ $s->name }}</option>
@endforeach</select></x-field>
@if($kind==='products')
<x-field label="Status katalog" name="active"><select name="active" id="active">
    <option value="1" @selected((bool) old('active',$row->active ?? true))>Aktif</option>
    <option value="0" @selected(! (bool) old('active',$row->active ?? true))>Nonaktif</option>
</select></x-field>
<div>
    <x-field label="Foto produk (opsional)" name="photo" type="file" accept=".jpg,.jpeg,.png" data-photo-preview="pratinjau-foto-produk" hint="JPG atau PNG, maksimal 4 MB dan 2400 × 2400 piksel."/>
    <img class="form-photo-preview" id="pratinjau-foto-produk" alt="Pratinjau foto produk"
        @if($row->photo_path) src="{{ route('catalog.photo',$row) }}" @else hidden @endif>
</div>
@if($row->exists)
<p class="inline-note">Harga berlaku {{ App\Support\Format::money($row->price) }} / pcs. Asisten Pimpinan mengelola harga jual.</p>
@else
<p class="inline-note">Asisten Pimpinan mengisi harga awal agar produk dapat dipilih dalam pesanan baru.</p>
@endif
@endif 
@endif
@if($kind==='users')<x-field label="Email" name="email" type="email" :value="$row->email" :required="true"/><x-field label="Peran" name="role"><select name="role">
@foreach(App\Support\Access::ROLES as $key=>$text)<option value="{{ $key }}" 
@selected(old('role',$row->role)===$key)>{{ $text }}</option>
@endforeach</select></x-field><x-field label="Status akun" name="active"><select name="active"><option value="1" 
@selected(old('active',$row->active ?? true))>Aktif</option><option value="0" 
@selected(old('active',$row->active ?? true)==false)>Nonaktif</option></select></x-field><div class="full-width"><x-field label="Kata sandi" name="password" type="password" autocomplete="new-password" :required="!$row->exists" hint="Minimal 10 karakter. Kosongkan saat mengubah jika tidak diganti."/></div>
@endif
</div><div class="form-actions"><a class="btn btn-outline" href="{{ route('master.index',$kind) }}">Kembali</a><button class="btn btn-primary">Simpan data <x-icon name="arrow"/></button></div></section><aside class="form-panel"><span class="stat-icon tone-blue"><x-icon name="file"/></span><h3 class="section-gap">Satu data, banyak proses</h3><p class="muted section-gap"><small>Perubahan master dipakai untuk transaksi berikutnya. Identitas dokumen, harga, dan alamat pada transaksi terdahulu tetap tersimpan.</small></p>
@if(in_array($kind,['items','products']))<p class="inline-note section-gap">Saldo stok diisi melalui transaksi saldo awal / opname di Persediaan setelah master disimpan.</p>
@endif</aside></div></form>
@endsection

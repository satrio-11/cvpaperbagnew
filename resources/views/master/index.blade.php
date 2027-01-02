
@extends('layouts.app')
@section('title',$label)
@section('content')
@php
    $isContact = in_array($kind, ['customers', 'suppliers']);
    $isMaterials = $kind === 'items';
    $hasFilters = request()->filled('q') || ($isMaterials && request()->filled('group'));
@endphp
<div class="page-heading">
    <div>
        <h1>{{ $label }}</h1>
        <p>{{ $kind === 'products' ? 'Kelola master produk standar, foto, dan status tampil di katalog.' : ($isMaterials ? 'Daftar bahan baku terdaftar untuk kebutuhan Custom, BOM, dan pembelian.' : 'Kelola data referensi operasional.') }}</p>
    </div>
    <div class="heading-actions">
        @if($kind === 'products' && auth()->user()->can('catalog.view'))
            <a class="btn btn-outline" href="{{ route('catalog') }}"><x-icon name="box"/>Katalog produk</a>
        @endif
        @if($isContact)
            <button type="button" class="btn btn-primary" data-dialog-open="tambah-kontak" aria-haspopup="dialog"><x-icon name="plus"/>Tambah {{ strtolower($label) }}</button>
        @else
            <a class="btn btn-primary" href="{{ route('master.create',$kind) }}"><x-icon name="plus"/>Tambah {{ strtolower($label) }}</a>
        @endif
    </div>
</div>
@if($isContact)
    <x-dialog id="tambah-kontak" :title="'Tambah '.strtolower($label)">
        <form method="post" action="{{ route('master.save',$kind) }}">
            @csrf
            <input type="hidden" name="_dialog" value="tambah-kontak">
            <div class="form-grid">
                <x-field label="Nama" name="name" :required="true" autofocus maxlength="150"/>
                @include('master.contact-fields', ['contact' => null])
            </div>
            <x-dialog-actions><button type="submit" class="btn btn-primary">Simpan data</button></x-dialog-actions>
        </form>
    </x-dialog>
@endif
<section class="panel">
<x-filter-bar :action="route('master.index',$kind)" :reset="$hasFilters ? route('master.index',$kind) : null" :count="$rows->total().' '.strtolower($label)" label="Filter data master" submit="Cari">
    <x-search-input :label="$isMaterials ? 'Cari nama atau kode' : 'Cari nama'" :value="request('q')"/>
    @if($isMaterials)
        <select name="group" aria-label="Kelompok bahan" onchange="this.form.submit()">
            <option value="">Semua bahan</option>
            @foreach($materialGroups ?? [] as $groupKey => $groupLabel)
                <option value="{{ $groupKey }}" @selected(request('group') === $groupKey)>{{ $groupLabel }}</option>
            @endforeach
        </select>
    @endif
</x-filter-bar>
<div class="table-wrap"><table class="{{ $isMaterials ? 'wh-compact-table' : '' }}"><thead><tr><th>{{ $isMaterials ? 'Nama bahan' : 'Nama' }}</th>
@if($kind==='users')<th>Email</th><th>Peran</th><th>Status</th>
@elseif($isMaterials)<th>Kode</th><th>Jenis</th><th>Gramatur</th><th>Satuan</th>
@elseif($kind==='products')<th>Kode</th><th>Satuan</th><th>Harga resmi</th><th>Status</th><th>Lokasi</th>
@else<th>Kontak</th><th>Alamat</th>
@endif<th class="text-right">Aksi</th></tr></thead><tbody>
@forelse($rows as $row)<tr><td><strong>{{ $row->name }}</strong>
@if($kind === 'products' && ($row->material || $row->dimensions))<span class="subtext">{{ collect([$row->material, $row->dimensions])->filter()->implode(' · ') }}</span>@endif
@if($isMaterials && \App\Support\MaterialCatalog::isLegacyAmbiguous($row))<span class="subtext">Data lama (tidak dipakai untuk Custom baru)</span>@endif
</td>
@if($kind==='users')<td>{{ $row->email }}</td><td>{{ App\Support\Access::ROLES[$row->role] }}</td><td><x-badge :value="$row->active ? 'Aktif':'Nonaktif'" :tone="$row->active ? 'green' : 'gray'"/></td>
@elseif($isMaterials)
    @php
        $matType = \App\Support\MaterialCatalog::typeOf($row);
        $matGsm = \App\Support\MaterialCatalog::grammageOf($row);
    @endphp
    <td class="tabular-nums">{{ $row->code }}</td>
    <td>{{ $matType ?: ($row->material ?: '—') }}</td>
    <td class="tabular-nums">{{ $matGsm ? $matGsm.' gsm' : '—' }}</td>
    <td>{{ $row->unit }}</td>
@elseif($kind==='products')<td>{{ $row->code }}</td><td>{{ $row->unit }}</td><td>{{ $row->price > 0 ? App\Support\Format::money($row->price) : 'Belum ditetapkan' }}</td><td><x-badge :value="$row->active ? 'Aktif':'Nonaktif'" :tone="$row->active ? 'green' : 'gray'"/></td><td>{{ $row->location }}</td>
@else<td>{{ $row->phone ?: '—' }}</td><td>{{ Str::limit($row->address,55) ?: '—' }}</td>
@endif<td class="text-right"><a class="btn btn-outline btn-sm" href="{{ route('master.edit',[$kind,$row->id]) }}"><x-icon name="edit"/>Ubah</a></td></tr>
@empty<tr><td colspan="7"><x-empty title="Belum ada data" description="Tambahkan master agar dapat digunakan pada transaksi baru." icon="users"/></td></tr>
@endforelse</tbody></table></div>{{ $rows->links() }}</section>
@endsection

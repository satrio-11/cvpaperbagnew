
@extends('layouts.app')
@section('title',$label)
@section('content')
@php($isContact = in_array($kind, ['customers', 'suppliers']))
<div class="page-heading">
    <div>
        <h1>{{ $label }}</h1>
        <p>{{ $kind === 'products' ? 'Kelola master produk standar, foto, dan status tampil di katalog.' : 'Kelola data referensi operasional.' }}</p>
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
<x-filter-bar :action="route('master.index',$kind)" :reset="request()->filled('q') ? route('master.index',$kind) : null" :count="$rows->total().' '.strtolower($label)" label="Filter data master" submit="Cari">
    <x-search-input label="Cari nama" :value="request('q')"/>
</x-filter-bar>
<div class="table-wrap"><table><thead><tr><th>Nama</th>
@if($kind==='users')<th>Email</th><th>Peran</th><th>Status</th>
@elseif(in_array($kind,['items','products']))<th>Kode</th><th>Satuan</th>
@if($kind==='products')<th>Harga resmi</th><th>Status</th>
@endif<th>Lokasi</th>
@else<th>Kontak</th><th>Alamat</th>
@endif<th class="text-right">Aksi</th></tr></thead><tbody>
@forelse($rows as $row)<tr><td><strong>{{ $row->name }}</strong>
@if(in_array($kind, ['items', 'products']) && ($row->material || $row->dimensions))<span class="subtext">{{ collect([$row->material, $row->dimensions])->filter()->implode(' · ') }}</span>@endif
</td>
@if($kind==='users')<td>{{ $row->email }}</td><td>{{ App\Support\Access::ROLES[$row->role] }}</td><td><x-badge :value="$row->active ? 'Aktif':'Nonaktif'" :tone="$row->active ? 'green' : 'gray'"/></td>
@elseif(in_array($kind,['items','products']))<td>{{ $row->code }}</td><td>{{ $row->unit }}</td>
@if($kind==='products')<td>{{ $row->price > 0 ? App\Support\Format::money($row->price) : 'Belum ditetapkan' }}</td><td><x-badge :value="$row->active ? 'Aktif':'Nonaktif'" :tone="$row->active ? 'green' : 'gray'"/></td>
@endif<td>{{ $row->location }}</td>
@else<td>{{ $row->phone ?: '—' }}</td><td>{{ Str::limit($row->address,55) ?: '—' }}</td>
@endif<td class="text-right"><a class="btn btn-outline btn-sm" href="{{ route('master.edit',[$kind,$row->id]) }}"><x-icon name="edit"/>Ubah</a></td></tr>
@empty<tr><td colspan="7"><x-empty title="Belum ada data" description="Tambahkan master agar dapat digunakan pada transaksi baru." icon="users"/></td></tr>
@endforelse</tbody></table></div>{{ $rows->links() }}</section>
@endsection

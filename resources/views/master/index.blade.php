
@extends('layouts.app')
@section('title',$label)
@section('content')
@php($isContact = in_array($kind, ['customers', 'suppliers']))
<div class="page-heading"><h1>{{ $label }}</h1>
    @if($isContact)
        <button type="button" class="btn btn-primary" data-dialog-open="tambah-kontak" aria-haspopup="dialog"><x-icon name="plus"/>Tambah {{ strtolower($label) }}</button>
    @else
        <a class="btn btn-primary" href="{{ route('master.create',$kind) }}"><x-icon name="plus"/>Tambah {{ strtolower($label) }}</a>
    @endif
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
<x-filter-bar :action="route('master.index',$kind)" :reset="request()->anyFilled(['q','category']) ? route('master.index',$kind) : null" :count="$rows->total().' '.strtolower($label)" label="Filter data master" submit="Cari">
    <x-search-input :label="in_array($kind,['items','products']) ? 'Cari nama atau kode' : 'Cari nama'" :placeholder="in_array($kind,['items','products']) ? 'Cari nama atau kode...' : 'Cari nama...'" :value="request('q')"/>
    @if($kind === 'products')
        <select name="category" aria-label="Kategori produk">
            <option value="">Semua kategori</option>
            @foreach(App\Models\Item::CATEGORIES as $cat)
                <option value="{{ $cat }}" @selected(request('category') === $cat)>{{ $cat }}</option>
            @endforeach
        </select>
    @endif
</x-filter-bar>
<div class="table-wrap"><table><thead><tr><th>Nama</th>
@if($kind==='users')<th>Email</th><th>Peran</th><th>Status</th>
@elseif(in_array($kind,['items','products']))<th>Kode</th><th>Satuan</th>
@if($kind==='products')<th>Kategori &amp; berat</th><th>Harga resmi</th>
@endif<th>Lokasi</th>
@else<th>Kontak</th><th>Alamat</th>
@endif<th class="text-right">Aksi</th></tr></thead><tbody>
@forelse($rows as $row)<tr><td><strong>{{ $row->name }}</strong></td>
@if($kind==='users')<td>{{ $row->email }}</td><td>{{ App\Support\Access::ROLES[$row->role] }}</td><td><x-badge :value="$row->active ? 'Aktif':'Nonaktif'"/></td>
@elseif(in_array($kind,['items','products']))<td>{{ $row->code }}</td><td>{{ $row->unit }}</td>
@if($kind==='products')<td>{{ $row->category ?? 'Tas Kertas' }} @if($row->weight_kg)<span class="subtext">{{ App\Support\Format::qty($row->weight_kg) }} kg</span>@endif</td><td>{{ App\Support\Format::money($row->price) }}</td>
@endif<td>{{ $row->location }}</td>
@else<td>{{ $row->phone ?: '—' }}</td><td>{{ Str::limit($row->address,55) ?: '—' }}</td>
@endif<td class="text-right"><a class="btn btn-outline btn-sm" href="{{ route('master.edit',[$kind,$row->id]) }}"><x-icon name="edit"/>Ubah</a></td></tr>
@empty<tr><td colspan="7"><x-empty title="Belum ada data" description="Tambahkan master agar dapat digunakan pada transaksi baru." icon="users"/></td></tr>
@endforelse</tbody></table></div>{{ $rows->links() }}</section>
@endsection

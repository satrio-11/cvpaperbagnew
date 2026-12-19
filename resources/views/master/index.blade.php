
@extends('layouts.app')
@section('title',$label)
@section('content')
<div class="page-heading"><div><h1>{{ $label }}</h1><p>Master data digunakan bersama tanpa perlu input ulang di setiap transaksi.</p></div><a class="btn btn-primary" href="{{ route('master.create',$kind) }}"><x-icon name="plus"/>Tambah {{ strtolower($label) }}</a></div><section class="panel"><div class="toolbar"><form class="filters"><div class="search-input"><x-icon name="search"/><input name="q" value="{{ request('q') }}" placeholder="Cari nama..." aria-label="Cari nama"></div><button class="btn btn-outline btn-sm">Cari</button></form><small class="muted">{{ $rows->total() }} data</small></div><div class="table-wrap"><table><thead><tr><th>Nama</th>
@if($kind==='users')<th>Email</th><th>Peran</th><th>Status</th>
@elseif(in_array($kind,['items','products']))<th>Kode</th><th>Satuan</th>
@if($kind==='products')<th>Harga resmi</th>
@endif<th>Lokasi</th>
@else<th>Kontak</th><th>Alamat</th>
@endif<th></th></tr></thead><tbody>
@forelse($rows as $row)<tr><td><strong>{{ $row->name }}</strong></td>
@if($kind==='users')<td>{{ $row->email }}</td><td>{{ App\Support\Access::ROLES[$row->role] }}</td><td><x-badge :value="$row->active ? 'Aktif':'Nonaktif'"/></td>
@elseif(in_array($kind,['items','products']))<td>{{ $row->code }}</td><td>{{ $row->unit }}</td>
@if($kind==='products')<td>{{ App\Support\Format::money($row->price) }}</td>
@endif<td>{{ $row->location }}</td>
@else<td>{{ $row->phone ?: '—' }}</td><td>{{ Str::limit($row->address,55) ?: '—' }}</td>
@endif<td><a class="btn btn-outline btn-sm" href="{{ route('master.edit',[$kind,$row->id]) }}"><x-icon name="edit"/>Ubah</a></td></tr>
@empty<tr><td colspan="6"><x-empty title="Belum ada data" description="Tambahkan master agar dapat digunakan pada transaksi baru." icon="users"/></td></tr>
@endforelse</tbody></table></div>{{ $rows->links() }}</section>
@endsection

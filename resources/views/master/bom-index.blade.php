@extends('layouts.app')
@section('title','Standar bahan')
@section('content')
<div class="page-heading"><div><h1>Standar bahan produksi</h1><p>Kebutuhan bahan per unit yang digunakan untuk menghitung rencana SPK.</p></div></div>
<section class="panel">
    <x-filter-bar :action="route('bom.index')" :reset="request()->filled('q') ? route('bom.index') : null" :count="$items->total().' produk'" label="Filter standar bahan">
        <x-search-input label="Cari nama atau kode produk" :value="request('q')"/>
    </x-filter-bar>
    <div class="table-wrap"><table>
        <thead><tr><th>Produk / kode</th><th>Ukuran</th><th>Bahan utama</th><th>Komponen</th><th>BOM</th><th>Diperbarui</th><th class="text-right">Tindakan</th></tr></thead>
        <tbody>
            @forelse($items as $item)
                <tr>
                    <td><a class="document-link" href="{{ route('bom.edit',$item) }}">{{ $item->name }}</a><span class="subtext">{{ $item->code }}{{ $item->active ? '' : ' · Nonaktif' }}</span></td>
                    <td>{{ $item->dimensions ?: '—' }}</td><td>{{ $item->material ?: '—' }}</td><td>{{ $item->bom_count }}</td>
                    <td><x-badge :value="$item->bom_count ? 'Terisi' : 'Belum disusun'" :tone="$item->bom_count ? 'green' : 'yellow'"/></td>
                    <td>{{ $item->bom_updated_at?->translatedFormat('d M Y') ?? '—' }}</td>
                    <td class="text-right"><a class="btn btn-outline btn-sm" href="{{ route('bom.edit',$item) }}">Atur BOM</a></td>
                </tr>
            @empty
                <tr><td colspan="7"><x-empty title="Tidak ada produk yang sesuai" icon="clipboard"/></td></tr>
            @endforelse
        </tbody>
    </table></div>
    {{ $items->links() }}
</section>
@endsection

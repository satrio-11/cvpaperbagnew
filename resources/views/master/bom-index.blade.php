@extends('layouts.app')
@section('title','Standar bahan')
@section('content')
<div class="page-heading"><div><h1>Standar bahan produksi</h1><p>Kebutuhan bahan per unit untuk rekomendasi otomatis SPK (produk khusus &amp; standar kategori).</p></div></div>
@if($categoryTemplates->isNotEmpty())
<section class="panel section-gap" aria-label="Standar BOM kategori">
    <div class="panel-header">
        <div>
            <h2>Standar BOM kategori</h2>
        </div>
        <span class="count-pill">{{ $categoryTemplates->count() }}</span>
    </div>
    <div class="table-wrap"><table>
        <thead><tr><th>Kategori</th><th>Kode template</th><th>Komponen</th><th>Status</th><th>Diperbarui</th><th class="text-right">Tindakan</th></tr></thead>
        <tbody>
            @foreach($categoryTemplates as $tpl)
                <tr>
                    <td><a class="document-link" href="{{ route('bom.edit', $tpl) }}">{{ $tpl->name }}</a></td>
                    <td class="tabular-nums">{{ $tpl->code }}</td>
                    <td>{{ $tpl->bom_count }} bahan</td>
                    <td><x-badge :value="$tpl->bom_count ? 'Aktif' : 'Belum disusun'" :tone="$tpl->bom_count ? 'green' : 'yellow'"/></td>
                    <td>{{ $tpl->bom_updated_at?->translatedFormat('d M Y') ?? '—' }}</td>
                    <td class="text-right"><a class="btn btn-outline btn-sm" href="{{ route('bom.edit', $tpl) }}">Atur BOM kategori</a></td>
                </tr>
            @endforeach
        </tbody>
    </table></div>
</section>
@endif
<section class="panel">
    <x-filter-bar :action="route('bom.index')" :reset="request()->filled('q') ? route('bom.index') : null" :count="$items->total().' produk'" label="Filter standar bahan">
        <x-search-input label="Cari nama atau kode produk" :value="request('q')"/>
    </x-filter-bar>
    <div class="table-wrap"><table>
        <thead><tr><th>Produk / kode</th><th>Spesifikasi</th><th>Komponen</th><th>Status</th><th class="text-right">Tindakan</th></tr></thead>
        <tbody>
            @forelse($items as $item)
                <tr>
                    <td><a class="document-link" href="{{ route('bom.edit',$item) }}">{{ $item->name }}</a><span class="subtext">{{ $item->code }}{{ $item->active ? '' : ' · Nonaktif' }}</span></td>
                    <td>{{ collect([$item->dimensions, $item->material])->filter()->implode(' · ') ?: '—' }}</td>
                    <td class="tabular-nums">{{ $item->bom_count }}</td>
                    <td><x-badge :value="$item->bom_count ? 'Terisi' : 'Belum disusun'" :tone="$item->bom_count ? 'green' : 'yellow'"/></td>
                    <td class="text-right"><a class="btn btn-outline btn-sm" style="white-space:nowrap" href="{{ route('bom.edit',$item) }}">Atur BOM</a></td>
                </tr>
            @empty
                <tr><td colspan="5"><x-empty title="Tidak ada produk yang sesuai" icon="clipboard"/></td></tr>
            @endforelse
        </tbody>
    </table></div>
    {{ $items->links() }}
</section>
@endsection

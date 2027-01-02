@extends('layouts.app')
@section('title', 'Riwayat pekerjaan')
@section('content')
<div class="page-heading">
    <div>
        <h1>Riwayat pekerjaan</h1>
        <p>{{ $canManage ? 'Pekerjaan semua Operator yang hasilnya sudah diterima Gudang.' : 'Pekerjaan Anda yang hasilnya sudah diterima Gudang.' }}</p>
    </div>
</div>

<section class="panel">
    <x-filter-bar :action="route('production.history')" :reset="$search !== '' ? route('production.history') : null" :count="$works->total().' pekerjaan'" label="Filter riwayat pekerjaan">
        <x-search-input label="Cari nomor SPK atau produk" placeholder="Cari nomor SPK atau produk" :value="$search"/>
    </x-filter-bar>

    <div class="table-wrap">
        <table class="work-table spk-list-table is-history" aria-label="Riwayat pekerjaan produksi">
            <thead>
                <tr>
                    <th>Produk</th>
                    <th>Selesai</th>
                    <th>Hasil</th>
                    <th>Pemakaian bahan</th>
                    <th class="text-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
            @forelse($works as $work)
                @php
                    $receipt = $work->outputHandovers->flatMap->receipts->sortBy('id')->last();
                    $finishedAt = $receipt?->created_at ?? $work->updated_at;
                    $showUrl = route('production.show', ['work' => $work, 'dari' => 'riwayat']);
                @endphp
                <tr>
                    <td>
                        <a class="schedule-product-name" href="{{ $showUrl }}" title="{{ $work->productionRequest->item->name }}">{{ $work->productionRequest->item->name }}</a>
                        <span class="subtext">{{ $work->productionRequest->type === 'custom' ? 'Custom' : 'Restock' }} · {{ $work->number }}</span>
                        @if($canManage)<span class="subtext">Operator: {{ $work->operator?->name ?? '—' }}</span>@endif
                    </td>
                    <td class="tabular-nums">
                        {{ $finishedAt->format('d/m/Y') }}
                        <span class="subtext">{{ $finishedAt->format('H:i') }}</span>
                    </td>
                    <td class="tabular-nums">{{ App\Support\Format::qty($work->received) }} / {{ App\Support\Format::qty($work->quantity) }} pcs</td>
                    <td>
                        @if($work->unrecorded_materials > 0)
                            <x-badge :value="$work->unrecorded_materials.' bahan belum dicatat'" tone="yellow"/>
                        @else
                            <x-badge value="Sudah dicatat" tone="green"/>
                            @if($canManage && $work->status !== 'closed')<span class="subtext">SPK siap ditutup</span>@endif
                        @endif
                    </td>
                    <td class="text-right">
                        <div class="table-actions schedule-row-actions">
                            @if($receipt?->bukti_terima_path)
                                <a class="btn btn-outline btn-sm" href="{{ route('attachments.show', ['handover-receipt-proof', $receipt->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Lihat bukti</a>
                            @endif
                            <a class="btn btn-outline btn-sm" href="{{ $showUrl }}">Buka</a>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5"><x-empty title="Belum ada pekerjaan selesai" description="Pekerjaan masuk ke sini setelah hasilnya diterima Gudang." icon="clock"/></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $works->links() }}
</section>
@endsection

@extends('layouts.app')
@section('title','Riwayat pemeriksaan')
@section('content')
<div class="page-heading">
    <div>
        <h1>Riwayat pemeriksaan QC</h1>
        <p>Rekam hasil pemeriksaan per pengajuan tahap dan perbaikan.</p>
    </div>
    <a class="btn btn-outline" href="{{ route('quality.index') }}">Antrean QC</a>
</div>

<section class="panel">
    <nav class="tabs" aria-label="Filter riwayat QC">
        @foreach(['all' => 'Semua riwayat', 'rework' => 'Menunggu perbaikan', 'scrap' => 'Usulan rusak', 'final_today' => 'Lolos QC final hari ini'] as $key => $label)
            <a class="tab {{ ($filter ?? 'all') === $key ? 'active' : '' }}"
                href="{{ route('quality.index', array_filter(['history' => 1, 'filter' => $key === 'all' ? null : $key, 'q' => $search ?: null])) }}">{{ $label }}</a>
        @endforeach
    </nav>

    <x-filter-bar :action="route('quality.index')" :reset="($filter ?? 'all') !== 'all' || ($search ?? '') !== '' ? route('quality.index', ['history' => 1]) : null" :count="$inspections->total().' pemeriksaan'" label="Filter riwayat QC">
        <input type="hidden" name="history" value="1">
        @if(($filter ?? 'all') !== 'all')<input type="hidden" name="filter" value="{{ $filter }}">@endif
        <x-search-input label="Cari nomor QC, SPK, atau produk" placeholder="Cari nomor QC / SPK / produk" :value="$search ?? ''"/>
    </x-filter-bar>

    <div class="table-wrap">
        <table class="qc-history-table">
            <thead>
                <tr>
                    <th>Produk dan nomor SPK</th>
                    <th>Tahap pemeriksaan</th>
                    <th>Tanggal</th>
                    <th class="text-right">Jumlah diperiksa</th>
                    <th class="text-right">Jumlah lolos</th>
                    <th class="text-right">Jumlah tidak lolos</th>
                    <th class="text-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
            @forelse($inspections as $inspection)
                @php
                    $sub = $inspection->submission;
                    $stage = $sub->stage;
                    $work = $stage->workOrder;
                @endphp
                <tr>
                    <td>
                        <strong>{{ $work->productionRequest?->item?->name ?? 'Produk' }}</strong>
                        <span class="subtext">
                            <a class="document-link" href="{{ route('production.show', $work) }}#tahap-{{ $stage->id }}">{{ $work->number }}</a>
                            · {{ $inspection->document_number }}
                        </span>
                    </td>
                    <td>
                        <strong>{{ $stage->name }}</strong>
                        <span class="subtext">{{ $sub->parent_id ? 'Rework' : 'Pengajuan awal' }}</span>
                    </td>
                    <td class="tabular-nums">
                        <strong>{{ $inspection->created_at->format('d/m/Y') }}</strong>
                        <span class="subtext">{{ $inspection->created_at->format('H:i') }}</span>
                    </td>
                    <td class="text-right tabular-nums"><strong>{{ number_format($inspection->checked_qty, 0, ',', '.') }} pcs</strong></td>
                    <td class="text-right tabular-nums"><x-badge :value="number_format($inspection->passed, 0, ',', '.').' pcs'" tone="green"/></td>
                    <td class="text-right tabular-nums">
                        @if($inspection->failed > 0)
                            <x-badge :value="number_format($inspection->failed, 0, ',', '.').' pcs'" tone="red"/>
                        @else
                            <span class="subtext">0 pcs</span>
                        @endif
                    </td>
                    <td class="text-right">
                        <div class="table-actions">
                            <a class="btn btn-outline btn-sm" href="{{ route('documents.show', ['qc', $inspection->id]) }}" target="_blank" rel="noopener">Detail QC</a>
                            @if($inspection->bukti_qc_path)
                                <a class="btn btn-primary btn-sm" href="{{ route('attachments.show', ['qc-proof', $inspection->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Lihat bukti</a>
                            @else
                                <span class="subtext">Arsip lama</span>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-empty title="Belum ada pemeriksaan" description="Riwayat terisi setelah hasil disimpan oleh Staf QC."/></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $inspections->links() }}
</section>
@endsection

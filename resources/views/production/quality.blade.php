@extends('layouts.app')
@section('title','Pemeriksaan QC')

@section('content')
<div class="page-heading">
    <div>
        <h1>Pemeriksaan mutu</h1>
        <p>QC wajib pada setoran finishing pelipat, setoran finishing penali, dan sebelum packing. Periksa juga pengajuan ulang hasil perbaikan.</p>
    </div>
    <div class="heading-actions">
        <span class="date-pill"><x-icon name="check"/>{{ $queue->total() }} pengajuan menunggu</span>
        <a class="btn btn-outline" href="{{ route('quality.index', ['history' => 1]) }}">Riwayat pemeriksaan</a>
    </div>
</div>
<div class="work-list">
    @forelse($queue as $submission)
        @php($stage = $submission->stage)
        @php($work = $stage->workOrder)
        @php($order = $work->productionRequest->orderLine?->order)
        <section class="form-panel">
            <div class="work-card-top">
                <div>
                    <a class="document-link" href="{{ route('production.show', $work) }}#tahap-{{ $stage->id }}">{{ $work->number }}</a>
                    <h3 class="section-gap">{{ $stage->name }} · {{ $work->productionRequest->item->name }}</h3>
                    <p class="subtext">{{ $submission->parent_id ? 'QC ulang perbaikan #'.$submission->parent_id : 'Pengajuan awal' }} · {{ $work->operator->name }} · {{ $submission->created_at->format('d/m/Y H:i') }}</p>
                </div>
                <x-badge :value="($submission->quantity - $submission->reviewed).' pcs belum diperiksa'" tone="yellow"/>
            </div>
            <div class="inline-note section-gap">
                <strong>Standar mutu</strong><br>{{ $work->quality_standard }}<br>
                <strong>Catatan Operator</strong><br>{{ $submission->notes }}
            </div>
            @if($work->productionRequest->type === 'custom' && ($work->agreement || $order?->draft_design_path))
                <details class="accordion section-gap">
                    <summary>Lihat spesifikasi &amp; pratinjau desain Custom</summary>
                    <div class="accordion-content">
                        @include('production.design-preview', [
                            'agreement' => $work->agreement,
                            'order' => $order,
                            'compact' => true,
                            'title' => 'Acuan desain Custom',
                        ])
                    </div>
                </details>
            @endif
            <div class="section-gap">@include('production.quality-form', ['fromQueue' => true])</div>
        </section>
    @empty
        <section class="panel">
            <x-empty title="Antrean QC kosong" description="Hasil akan masuk setelah Operator memilih Kirim hasil ke QC pada tahap SPK." icon="check"/>
        </section>
    @endforelse
</div>
{{ $queue->links() }}

@if($waiting)
    <section class="panel section-gap">
        <div class="panel-header"><div>
            <h2>Menunggu hasil dari Operator</h2>
            <p>SPK siap dikerjakan dengan tahap yang masih bisa dikirim ke QC.</p>
        </div></div>
        <div class="table-wrap">
            <table class="work-table">
                <thead><tr><th>SPK</th><th>Tahap</th><th>Operator</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach($waiting as $stage)
                        <tr>
                            <td><a class="document-link" href="{{ route('production.show', $stage->workOrder) }}#tahap-{{ $stage->id }}">{{ $stage->workOrder->number }}</a></td>
                            <td>{{ $stage->name }}</td>
                            <td>{{ $stage->workOrder->operator->name }}</td>
                            <td>{{ $stage->started_at ? 'Hasil belum dikirim' : 'Tahap belum dimulai' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif
@endsection

@extends('layouts.app')
@section('title','Pemeriksaan QC')

@section('content')
<div class="page-heading">
    <div>
        <h1>Pemeriksaan QC</h1>
        <p>Antrean hasil produksi yang diajukan Operator sesuai tahapan produk.</p>
    </div>
    <div class="heading-actions">
        <span class="date-pill"><x-icon name="check"/>{{ $queue->total() }} menunggu diperiksa</span>
        <a class="btn btn-outline" href="{{ route('quality.index', ['history' => 1]) }}">Riwayat QC</a>
    </div>
</div>
<div class="work-list">
    @forelse($queue as $submission)
        @php
            $stage = $submission->stage;
            $work = $stage->workOrder;
            $order = $work->productionRequest->orderLine?->order;
        @endphp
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
                <strong>Standar mutu:</strong> {{ $work->quality_standard }}
                @if($submission->notes)
                    <br><strong>Catatan Operator:</strong> {{ $submission->notes }}
                @endif
            </div>
            @if($work->productionRequest->type === 'custom' && ($work->agreement || $order?->draft_design_path))
                <details class="accordion section-gap">
                    <summary>Lihat spesifikasi &amp; desain Custom</summary>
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
            <x-empty title="Antrean QC kosong" description="Hasil produksi muncul otomatis di sini setelah Operator mengajukan pemeriksaan QC." icon="check"/>
        </section>
    @endforelse
</div>
{{ $queue->links() }}
@endsection

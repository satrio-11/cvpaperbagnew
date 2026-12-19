
@extends('layouts.app')
@section('title','Pemeriksaan QC')
@section('content')
<div class="page-heading"><div><h1>Pemeriksaan mutu</h1><p>QC = Quality Control. Periksa hasil berdasarkan tahap, standar, dan jumlah yang diajukan.</p></div><span class="date-pill"><x-icon name="check"/>{{ $queue->total() }} pengajuan menunggu</span></div><div class="work-list">
@forelse($queue as $submission)<section class="form-panel"><div class="work-card-top"><div><a class="document-link" href="{{ route('production.show',$submission->stage->workOrder) }}">{{ $submission->stage->workOrder->number }}</a><h3 style="margin-top:8px">{{ $submission->stage->name }} · {{ $submission->stage->workOrder->productionRequest->item->name }}</h3><p class="subtext">{{ $submission->parent_id ? 'QC ulang perbaikan #'.$submission->parent_id : 'Pengajuan awal' }} · {{ $submission->created_at->format('d/m/Y H:i') }}</p></div><x-badge :value="($submission->quantity - $submission->reviewed).' pcs belum diperiksa'" tone="yellow"/></div><div class="inline-note section-gap"><strong>Standar:</strong> {{ $submission->stage->workOrder->quality_standard }}<br>Catatan operator: {{ $submission->notes }}</div><div class="section-gap">
@include('production.quality-form')</div></section>
@empty<section class="panel"><x-empty title="Antrean QC kosong" description="Pengajuan tahap dan perbaikan dari operator akan muncul di sini." icon="check"/></section>
@endforelse</div>{{ $queue->links() }}
@endsection

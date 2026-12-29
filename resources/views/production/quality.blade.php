@extends('layouts.app')
@section('title','Pemeriksaan QC')

@section('content')
@php
    $totalPendingPcs = (int) $queue->getCollection()->sum(fn ($s) => max(0, (int) $s->quantity - (int) $s->reviewed));
@endphp
<div class="page-heading">
    <div>
        <h1>Pemeriksaan QC</h1>
        <p>Antrean hasil produksi yang benar-benar diajukan Operator sesuai tahapan produk.</p>
    </div>
    <div class="heading-actions">
        <span class="date-pill"><x-icon name="check"/>{{ $queue->total() }} pengajuan · {{ number_format($totalPendingPcs, 0, ',', '.') }} pcs</span>
        <a class="btn btn-outline" href="{{ route('quality.index', ['history' => 1]) }}">Riwayat QC</a>
    </div>
</div>

<section class="panel">
    <div class="panel-header">
        <div>
            <h2>Antrean pemeriksaan aktif</h2>
            <p>Pilih <strong>Periksa</strong> untuk melihat detail mutu, mencetak lembar QC, dan mencatat hasil.</p>
        </div>
        <span class="count-pill">{{ $queue->total() }} pengajuan</span>
    </div>
    @if($queue->isNotEmpty())
        <div class="table-wrap">
            <table class="qc-queue-table">
                <thead>
                    <tr>
                        <th>Produk &amp; SPK</th>
                        <th>Tahap pemeriksaan</th>
                        <th>Operator pengaju</th>
                        <th class="text-right">Sisa belum diperiksa</th>
                        <th class="text-right">Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($queue as $submission)
                        @php
                            $stage = $submission->stage;
                            $work = $stage->workOrder;
                            $remaining = max(0, (int) $submission->quantity - (int) $submission->reviewed);
                            $dialogId = 'inspect-queue-dialog-'.$submission->id;
                        @endphp
                        <tr>
                            <td>
                                <strong>{{ $work->productionRequest->item->name }}</strong>
                                <span class="subtext"><a class="document-link" href="{{ route('production.show', $work) }}#tahap-{{ $stage->id }}">{{ $work->number }}</a> · {{ $work->productionRequest->type === 'custom' ? 'Custom' : 'Restock' }}</span>
                            </td>
                            <td>
                                <strong>{{ $stage->name }}</strong>
                                <span class="subtext">{{ $submission->parent_id ? 'Rework' : 'Pengajuan awal' }} · {{ $submission->created_at->format('d/m H:i') }}</span>
                            </td>
                            <td>{{ $submission->submitter?->name ?? $work->operator?->name ?? '—' }}</td>
                            <td class="text-right tabular-nums">
                                <x-badge :value="$remaining.' pcs belum diperiksa'" tone="yellow"/>
                            </td>
                            <td class="text-right">
                                <button type="button" class="btn btn-primary btn-sm" data-dialog-open="{{ $dialogId }}">Periksa</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $queue->links() }}
    @else
        <div class="panel-body">
            <x-empty title="Antrean QC kosong" description="Hasil produksi muncul otomatis di sini setelah Operator mengajukan pemeriksaan QC." icon="check"/>
        </div>
    @endif
</section>

@foreach($queue as $submission)
    @php
        $stage = $submission->stage;
        $work = $stage->workOrder;
        $order = $work->productionRequest->orderLine?->order;
        $dialogId = 'inspect-queue-dialog-'.$submission->id;
    @endphp
    <x-dialog :id="$dialogId" :title="'Pemeriksaan QC · '.$work->number.' · '.$stage->name" class="dialog-qc">
        <div class="form-stack">
            <details class="accordion">
                <summary>Lihat standar mutu, catatan Operator @if($work->productionRequest->type === 'custom' && ($work->agreement || $order?->draft_design_path)) &amp; desain Custom @endif</summary>
                <div class="accordion-content form-stack">
                    <div class="inline-note">
                        <strong>{{ $work->productionRequest->item->name }}</strong> · {{ $submission->parent_id ? 'QC ulang / Rework' : 'Pengajuan awal' }} · Operator: {{ $submission->submitter?->name ?? $work->operator?->name ?? '—' }}<br>
                        <strong>Standar mutu:</strong> {{ $work->quality_standard }}
                        @if($submission->notes)
                            <br><strong>Catatan Operator:</strong> {{ $submission->notes }}
                        @endif
                    </div>
                    @if($work->productionRequest->type === 'custom' && ($work->agreement || $order?->draft_design_path))
                        @include('production.design-preview', [
                            'agreement' => $work->agreement,
                            'order' => $order,
                            'compact' => true,
                            'title' => 'Acuan desain Custom',
                        ])
                    @endif
                </div>
            </details>
            @include('production.quality-form', ['fromQueue' => true, 'dialogId' => $dialogId])
        </div>
    </x-dialog>
@endforeach
@endsection

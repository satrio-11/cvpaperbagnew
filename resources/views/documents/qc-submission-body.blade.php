@php
    $stage = $document->stage;
    $work = $stage->workOrder;
    $need = $work->productionRequest;
    $operatorName = $document->submitter?->name ?? $work->operator?->name ?? '—';
@endphp
@if(! $document->exists)
    <div class="watermark"><strong>DRAF</strong> · Tanda tangani lembar ini, lalu unggah fotonya saat mengajukan hasil ke QC.</div>
@endif
<div class="meta">
    <div>
        <span class="label">Pekerjaan</span>
        <strong>{{ $need?->item?->name ?? 'Produk' }}</strong>
        <span class="muted">Nomor SPK: {{ $work->number }} · {{ $need?->type === 'custom' ? 'Custom' : 'Restock' }}<br>Tahap: {{ $stage->position }}. {{ $stage->name }}@if($stage->is_final) (QC Final)@endif</span>
    </div>
    <div>
        <span class="label">Pengaju</span>
        <strong>{{ $operatorName }}</strong>
        <span class="muted">Operator Produksi<br>Diajukan: {{ $document->created_at->format('d/m/Y H:i') }} WIB</span>
    </div>
</div>
<table>
    <tbody>
        <tr><th style="width:36%">Jumlah diajukan</th><td><strong>{{ App\Support\Format::qty($document->quantity) }} pcs</strong></td></tr>
        <tr><th>Jenis pengajuan</th><td>{{ $document->parent_id ? 'Hasil perbaikan dari setoran #'.$document->parent_id : 'Hasil baru' }}</td></tr>
        <tr><th>Standar mutu</th><td>{{ $work->quality_standard }}</td></tr>
        <tr><th>Catatan Operator</th><td>{{ $document->notes ?: '—' }}</td></tr>
    </tbody>
</table>
<div class="signatures" style="justify-content:flex-end">
    <div>Operator Produksi<span class="sig-slot"></span><strong>{{ $operatorName }}</strong><span>{{ $document->exists ? $document->created_at->format('d/m/Y H:i').' WIB' : 'Tanda tangan & tanggal' }}</span></div>
</div>

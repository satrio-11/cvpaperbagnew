@php
    $sub = $document->submission;
    $stage = $sub->stage;
    $work = $stage->workOrder;
    $need = $work->productionRequest;
    $operatorName = $sub->submitter?->name ?? $work->operator?->name ?? '—';
    $inspectorName = $document->inspector?->name ?? auth()->user()->name;
    $checkedQty = $document->checked_qty;
    $remainingAfter = $document->remaining_after;
@endphp
@if(! $document->exists)
    <div class="watermark"><strong>PRATINJAU DRAF (BELUM DISIMPAN)</strong> · Lembar ini disiapkan untuk ditandatangani fisik sebelum hasil pemeriksaan disimpan ke sistem.</div>
@endif
<div class="meta">
    <div>
        <span class="label">Identitas Pemeriksaan</span>
        <strong>{{ $need?->item?->name ?? 'Produk' }}</strong>
        <span class="muted">
            Nomor SPK: {{ $work->number }} · {{ $need?->type === 'custom' ? 'Custom' : 'Restock' }}<br>
            Tahap pemeriksaan: {{ $stage->name }}@if($stage->is_final) (QC Final)@endif<br>
            Jenis pengajuan: {{ $sub->parent_id ? 'QC ulang / Rework (dari setoran #'.$sub->parent_id.')' : 'Pemeriksaan awal' }}
        </span>
    </div>
    <div>
        <span class="label">Pelaksana &amp; Waktu</span>
        <strong>Staf QC: {{ $inspectorName }}</strong>
        <span class="muted">
            Operator pengaju: {{ $operatorName }}<br>
            Tanggal pemeriksaan: {{ ($document->created_at ?? now())->format('d/m/Y H:i') }} WIB<br>
            Status dokumen: {{ $document->exists ? 'Tersimpan resmi' : 'Draf pratinjau' }}
        </span>
    </div>
</div>

<h3>Hasil Pemeriksaan</h3>
<table>
    <thead>
        <tr>
            <th>Komponen Pemeriksaan</th>
            <th class="right">Nilai</th>
        </tr>
    </thead>
    <tbody>
        <tr><td>Jumlah diajukan (setoran #{{ $sub->id }})</td><td class="right">{{ App\Support\Format::qty($sub->quantity) }} pcs</td></tr>
        <tr><td>Jumlah diperiksa pada pemeriksaan ini</td><td class="right"><strong>{{ App\Support\Format::qty($checkedQty) }} pcs</strong></td></tr>
        <tr><td>Jumlah lolos</td><td class="right"><strong>{{ App\Support\Format::qty($document->passed) }} pcs</strong></td></tr>
        <tr><td>Jumlah tidak lolos</td><td class="right"><strong>{{ App\Support\Format::qty($document->failed) }} pcs</strong></td></tr>
        @if($remainingAfter !== null && $remainingAfter > 0)
            <tr><td>Sisa belum diperiksa</td><td class="right">{{ App\Support\Format::qty($remainingAfter) }} pcs</td></tr>
        @endif
        <tr><td>Persentase kelulusan (lolos / diperiksa × 100%)</td><td class="right"><strong>{{ $document->pass_rate_label }}</strong></td></tr>
    </tbody>
</table>

<h3>Catatan Pemeriksaan</h3>
<table>
    <tbody>
        <tr><th style="width:36%">Jenis cacat</th><td>{{ $document->failed > 0 ? ($document->defect ?: '—') : 'Tidak ada temuan cacat' }}</td></tr>
        <tr><th>Dugaan penyebab</th><td>{{ $document->failed > 0 ? \App\Support\QcTemplates::causeLabel($document->cause) : '—' }}</td></tr>
        <tr><th>Jumlah perlu diperbaiki (rework)</th><td>{{ App\Support\Format::qty((int) $document->rework_qty) }} pcs</td></tr>
        <tr><th>Instruksi perbaikan</th><td>{{ (int) $document->rework_qty > 0 ? ($document->notes ?: '—') : '—' }}</td></tr>
        <tr><th>Jumlah usulan rusak permanen</th><td>{{ App\Support\Format::qty((int) $document->scrap_proposed_qty) }} pcs</td></tr>
        @if((int) $document->scrap_proposed_qty > 0 && $document->scrap_reason && trim((string) $document->scrap_reason) !== trim((string) $document->defect))
            <tr><th>Alasan usulan rusak permanen</th><td>{{ $document->scrap_reason }}</td></tr>
        @endif
        @if((int) $document->rework_qty === 0 && $document->notes)
            <tr><th>Catatan tambahan</th><td>{{ $document->notes }}</td></tr>
        @endif
    </tbody>
</table>

<div class="note">
    @if(! $document->exists)
        Cetak atau unduh lembar ini untuk ditandatangani Operator pengaju dan Staf QC, lalu unggah hasil pindai/foto bertanda tangan pada kolom <strong>Bukti hasil pemeriksaan</strong> saat menyimpan. Lembar bertanda tangan kosong bukan bukti resmi.
    @elseif($document->bukti_qc_path)
        Pemeriksaan rutin disahkan oleh Staf QC pemeriksa dan bukti pemeriksaan bertanda tangan telah tersimpan dalam arsip sistem. Keputusan rusak permanen tetap memerlukan persetujuan Kepala Produksi.
    @else
        Arsip pemeriksaan QC historis sebelum kewajiban unggah bukti bertanda tangan diterapkan.
    @endif
</div>

<div class="signatures">
    <div>
        Operator Pengaju
        <span class="sig-slot"></span>
        <strong>{{ $operatorName }}</strong>
        <span>{{ $sub->created_at?->format('d/m/Y H:i') }} WIB</span>
    </div>
    <div>
        Staf QC Pemeriksa
        <span class="sig-slot"></span>
        <strong>{{ $inspectorName }}</strong>
        <span>{{ $document->exists ? $document->created_at->format('d/m/Y H:i').' WIB' : 'Tanda tangan & tanggal' }}</span>
    </div>
</div>

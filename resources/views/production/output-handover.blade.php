@php
    $handovers = $work->outputHandovers->loadMissing('receipts', 'creator');
    $submittedTotal = (int) $handovers->sum('quantity');
    $handoverAvailable = max(0, $work->final_passed - max($submittedTotal, $work->received));
@endphp
<section class="panel" id="serah-hasil" data-work-group="group-sth">
    <div class="panel-header">
        <div>
            <h2>Serah Terima Hasil (STH) Produksi → Gudang</h2>
            <p>QC tidak menambah stok. Produksi menerbitkan STH maksimal sejumlah lolos QC final; stok bertambah saat Gudang mencatat penerimaan fisik.</p>
        </div>
        <span class="count-pill">{{ $work->final_passed }} / {{ $work->quantity }} lolos final · {{ $work->received }} diterima</span>
    </div>
    <div class="panel-body">
        <div class="flow-meter" aria-label="Indikator progres serah hasil STH">
            <div class="flow-meter-stats">
                <span>Target SPK: <strong>{{ $work->quantity }} pcs</strong></span>
                <span>Lolos QC final: <strong>{{ $work->final_passed }} pcs</strong></span>
                <span>Diajukan STH: <strong>{{ $submittedTotal }} pcs</strong></span>
                <span>Diterima Gudang: <strong>{{ $work->received }} pcs</strong></span>
            </div>
            <div class="progress-track">
                <div class="progress-fill {{ $work->received >= $work->quantity ? 'complete' : '' }}" style="width:{{ $work->quantity > 0 ? min(100, $work->received / $work->quantity * 100) : 0 }}%"></div>
            </div>
        </div>
    </div>
    <div class="table-wrap">
        <table class="work-table">
            <thead>
                <tr>
                    <th>Nomor STH</th>
                    <th>Diajukan</th>
                    <th>Diterima Gudang</th>
                    <th>Menunggu terima</th>
                    <th>Status &amp; catatan</th>
                    <th class="text-right">Dokumen</th>
                </tr>
            </thead>
            <tbody>
                @forelse($handovers as $handover)
                    @php($accepted = (int) $handover->receipts->sum('quantity'))
                    <tr>
                        <td><a class="document-link" href="{{ route('documents.show', ['output', $handover->id]) }}">{{ $handover->number }}</a><span class="subtext">{{ $handover->created_at->format('d/m/Y H:i') }}</span></td>
                        <td><strong>{{ $handover->quantity }} pcs</strong></td>
                        <td>{{ $accepted }} pcs</td>
                        <td>{{ $handover->remaining }} pcs</td>
                        <td>
                            <x-badge :value="$handover->remaining === 0 ? 'Diterima lengkap' : 'Menunggu Gudang'" :tone="$handover->remaining === 0 ? 'green' : 'yellow'"/>
                            <span class="subtext">{{ $handover->notes }}</span>
                        </td>
                        <td class="text-right">
                            <div class="table-actions">
                                <a class="btn btn-outline btn-sm" href="{{ route('documents.show', ['output', $handover->id]) }}" target="_blank" rel="noopener">Cetak</a>
                                <a class="btn btn-outline btn-sm" href="{{ route('documents.show', ['output', $handover->id, 'pdf' => 1]) }}">PDF</a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty title="Belum ada dokumen STH" description="Terbitkan STH setelah tahap Sebelum packing memiliki unit lolos QC final." icon="clipboard"/></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if(auth()->user()->canAny(['production.manage', 'production.operate']) && $handoverAvailable > 0 && $work->status !== 'closed' && ! $work->isHeld())
        <div class="panel-body">
            <details class="accordion" open>
                <summary>Ajukan STH hasil lolos QC final (tersedia {{ $handoverAvailable }} pcs)</summary>
                <div class="accordion-content evidence-split">
                    <form class="evidence-main form-grid" method="post" action="{{ route('production.output', $work) }}">
                        <x-token/>
                        <x-field label="Jumlah hasil baik diserahkan (pcs)" name="quantity" type="number" min="1" :max="$handoverAvailable" :value="$handoverAvailable" :required="true"/>
                        <x-field label="Kondisi kemasan / lokasi / catatan serah hasil" name="notes" minlength="5" :required="true"/>
                        <div class="full-width">
                            <x-signature-pad name="signature_data" :inputId="'sig-sth-out-'.$work->id" label="Tanda tangan penyerah Produksi" :previewTarget="'preview-sig-sth-out-'.$work->id"/>
                        </div>
                        <div class="full-width">
                            <button class="btn btn-primary">Terbitkan dokumen STH</button>
                        </div>
                    </form>
                    <x-evidence-panel
                        title="Pratinjau &amp; contoh STH"
                        :liveSigId="'preview-sig-sth-out-'.$work->id"
                        sampleKind="sth"
                        :previous="[['label' => 'Alur serah hasil STH', 'empty' => 'Tanda tangan penyerah Produksi akan tampil bagi petugas Gudang saat mencatat penerimaan hasil jadi.']]"
                    />
                </div>
            </details>
        </div>
    @endif
    @can('warehouse.execute')
        @if($work->status !== 'closed' && $work->final_passed > $work->received)
            @php($sthProofId = 'sth-proof-'.$work->id)
            @php($sthSigPreviewId = 'preview-sig-sth-in-'.$work->id)
            @php($latestPendingSth = $handovers->first(fn ($h) => $h->remaining > 0) ?? $handovers->last())
            @php($sthPrev = $latestPendingSth ? [[
                'label' => 'Tanda tangan penyerah Produksi ('.$latestPendingSth->number.')',
                'signer' => $latestPendingSth->creator?->name,
                'time' => $latestPendingSth->created_at->format('d/m/Y H:i'),
                'url' => $latestPendingSth->ttd_pengirim_path ? route('attachments.show', ['handover-sender-sig', $latestPendingSth->id, 'preview' => 1]) : null,
                'downloadUrl' => $latestPendingSth->ttd_pengirim_path ? route('attachments.show', ['handover-sender-sig', $latestPendingSth->id]) : null,
                'isPdf' => false,
                'empty' => 'Penyerah Produksi belum melampirkan tanda tangan digital pada dokumen STH ini.',
            ]] : [[
                'label' => 'Dokumen STH Produksi',
                'empty' => 'Belum ada dokumen STH aktif dengan tanda tangan Produksi.',
            ]])
            <div class="panel-body" id="terima-hasil">
                <details class="accordion" open>
                    <summary>Penerimaan fisik Gudang ({{ $work->final_passed - $work->received }} pcs siap diterima)</summary>
                    <div class="accordion-content evidence-split">
                        <form method="post" class="evidence-main form-grid" action="{{ route('warehouse.output', $work) }}" enctype="multipart/form-data" data-confirm="Konfirmasi penerimaan fisik hasil yang lolos QC final? Stok akan bertambah.">
                            <x-token/>
                            <x-field label="Jumlah diterima fisik (pcs)" name="quantity" type="number" min="1" :max="$work->final_passed - $work->received" :value="$work->final_passed - $work->received" :required="true"/>
                            <x-field label="Hasil pemeriksaan fisik / selisih" name="notes" type="textarea" :required="true"/>
                            <x-field class="full-width" label="Unggah bukti foto / catatan fisik terima (opsional, JPG/PNG/PDF maks 5MB)" name="bukti_terima" :inputId="$sthProofId" type="file" accept=".jpg,.jpeg,.png,.pdf"/>
                            <div class="full-width">
                                <x-signature-pad name="signature_data" :inputId="'sig-sth-in-'.$work->id" label="Tanda tangan penerima Gudang" :previewTarget="$sthSigPreviewId"/>
                            </div>
                            <div class="full-width">
                                <button class="btn btn-primary">Konfirmasi penerimaan Gudang</button>
                            </div>
                        </form>
                        <x-evidence-panel
                            title="Bukti Produksi &amp; pratinjau"
                            :previous="$sthPrev"
                            :liveUploadFor="$sthProofId"
                            :liveSigId="$sthSigPreviewId"
                            sampleKind="sth"
                        />
                    </div>
                </details>
            </div>
        @endif
    @endcan
</section>

@php
    $handovers = $work->outputHandovers->loadMissing('receipts', 'creator');
    $submittedTotal = (int) $handovers->sum('quantity');
    $handoverAvailable = max(0, $work->final_passed - max($submittedTotal, $work->received));
@endphp
<section class="panel" id="serah-hasil">
    <div class="panel-header">
        <div>
            <h2>Serah Terima Hasil (STH) Produksi → Gudang</h2>
            <p>QC tidak menambah stok. Produksi menerbitkan STH maksimal sejumlah lolos QC final; stok bertambah saat Gudang mencatat penerimaan fisik.</p>
        </div>
        <div class="heading-actions">
            <span class="count-pill">{{ $work->final_passed }} / {{ $work->quantity }} lolos final · {{ $work->received }} diterima</span>
            @if(auth()->user()->canAny(['production.manage', 'production.operate']) && $handoverAvailable > 0 && $work->status !== 'closed' && ! $work->isHeld())
                <button type="button" class="btn btn-primary btn-sm" data-dialog-open="dialog-create-sth">Serahkan Hasil Jadi (STH) ({{ $handoverAvailable }} pcs)</button>
            @endif
            @can('warehouse.execute')
                @if($work->status !== 'closed' && $work->final_passed > $work->received)
                    <button type="button" class="btn btn-primary btn-sm" data-dialog-open="dialog-receive-sth">Konfirmasi Penerimaan Gudang ({{ $work->final_passed - $work->received }} pcs)</button>
                @endif
            @endcan
        </div>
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
                    @php
                        $accepted = (int) $handover->receipts->sum('quantity');
                    @endphp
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
</section>

@if(auth()->user()->canAny(['production.manage', 'production.operate']) && $handoverAvailable > 0 && $work->status !== 'closed' && ! $work->isHeld())
    <x-dialog id="dialog-create-sth" title="Serahkan Hasil Jadi ke Gudang (STH)" class="dialog-wide">
        <div class="evidence-split">
            <form class="evidence-main form-stack" method="post" action="{{ route('production.output', $work) }}">
                <x-token/>
                <input type="hidden" name="_dialog" value="dialog-create-sth">
                <div class="form-grid">
                    <x-field label="Jumlah hasil baik diserahkan (pcs)" name="quantity" type="number" min="1" :max="$handoverAvailable" :value="$handoverAvailable" dialog="dialog-create-sth" :required="true"/>
                    <x-field label="Kondisi kemasan / lokasi / catatan serah hasil" name="notes" minlength="5" dialog="dialog-create-sth" :required="true"/>
                </div>
                <x-signature-pad name="signature_data" :inputId="'sig-sth-out-'.$work->id" label="Tanda tangan penyerah Produksi" :previewTarget="'preview-sig-sth-out-'.$work->id"/>
                <x-dialog-actions><button class="btn btn-primary">Terbitkan dokumen STH</button></x-dialog-actions>
            </form>
            <x-evidence-panel
                title="Pratinjau &amp; contoh STH"
                :liveSigId="'preview-sig-sth-out-'.$work->id"
                sampleKind="sth"
                :previous="[['label' => 'Alur serah hasil STH', 'empty' => 'Tanda tangan penyerah Produksi akan tampil bagi petugas Gudang saat mencatat penerimaan hasil jadi.']]"
            />
        </div>
    </x-dialog>
@endif

@can('warehouse.execute')
    @if($work->status !== 'closed' && $work->final_passed > $work->received)
        @php
            $sthProofId = 'sth-proof-'.$work->id;
            $sthSigPreviewId = 'preview-sig-sth-in-'.$work->id;
            $latestPendingSth = $handovers->first(fn ($h) => $h->remaining > 0) ?? $handovers->last();
            $sthPrev = $latestPendingSth ? [[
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
            ]];
        @endphp
        <x-dialog id="dialog-receive-sth" title="Konfirmasi Penerimaan Fisik Hasil (STH)" class="dialog-wide">
            <div id="terima-hasil" class="evidence-split">
                <form method="post" class="evidence-main form-stack" action="{{ route('warehouse.output', $work) }}" enctype="multipart/form-data" data-confirm="Konfirmasi penerimaan fisik hasil yang lolos QC final? Stok akan bertambah.">
                    <x-token/>
                    <input type="hidden" name="_dialog" value="dialog-receive-sth">
                    <div class="form-grid">
                        <x-field label="Jumlah diterima fisik (pcs)" name="quantity" type="number" min="1" :max="$work->final_passed - $work->received" :value="$work->final_passed - $work->received" dialog="dialog-receive-sth" :required="true"/>
                        <x-field label="Hasil pemeriksaan fisik / selisih" name="notes" type="textarea" dialog="dialog-receive-sth" :required="true"/>
                        <x-field class="full-width" label="Unggah bukti foto / catatan fisik terima (opsional, JPG/PNG/PDF maks 5MB)" name="bukti_terima" :inputId="$sthProofId" type="file" accept=".jpg,.jpeg,.png,.pdf"/>
                    </div>
                    <x-signature-pad name="signature_data" :inputId="'sig-sth-in-'.$work->id" label="Tanda tangan penerima Gudang" :previewTarget="$sthSigPreviewId"/>
                    <x-dialog-actions><button class="btn btn-primary">Konfirmasi penerimaan Gudang</button></x-dialog-actions>
                </form>
                <x-evidence-panel
                    title="Bukti Produksi &amp; pratinjau"
                    :previous="$sthPrev"
                    :liveUploadFor="$sthProofId"
                    :liveSigId="$sthSigPreviewId"
                    sampleKind="sth"
                />
            </div>
        </x-dialog>
    @endif
@endcan

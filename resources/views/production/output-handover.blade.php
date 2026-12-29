@php
    $renderMode = $renderMode ?? 'all';
    $handovers = $work->outputHandovers->loadMissing('receipts', 'creator');
    $submittedTotal = (int) $handovers->sum('quantity');
    $handoverAvailable = max(0, $work->final_passed - max($submittedTotal, $work->received));
    $canIssueSth = auth()->user()->can('production.manage') || (auth()->user()->can('production.operate') && $work->operator_id === auth()->id());
    $sthSampleEnabled = App\Support\SampleHandoverProof::enabled();
@endphp
@if($renderMode !== 'dialogs')
<section class="panel" id="serah-hasil">
    <div class="panel-header">
        <div>
            <h2>Serah terima hasil (STH)</h2>
            <p>Setelah QC final lolos, Produksi menyatakan selesai &amp; meminta Gudang menjemput barang beserta bukti sebelum diterima Gudang.</p>
        </div>
        <div class="heading-actions">
            <span class="count-pill">Diajukan {{ $submittedTotal }} pcs · Diterima {{ $work->received }} pcs</span>
            @if($canIssueSth && $handoverAvailable > 0 && $work->status !== 'closed' && ! $work->isHeld())
                <button type="button" class="btn btn-primary btn-sm" data-dialog-open="dialog-create-sth">{{ auth()->user()->can('production.manage') ? 'Terbitkan STH' : 'Ajukan jemput Gudang' }}</button>
            @endif
        </div>
    </div>
    @if($work->quantity > 0 && ($submittedTotal > 0 || $work->received > 0))
        <div class="panel-body">
            <div class="progress-track">
                <div class="progress-fill {{ $work->received >= $work->quantity ? 'complete' : '' }}" style="width:{{ min(100, $work->received / $work->quantity * 100) }}%"></div>
            </div>
        </div>
    @endif
    <div class="table-wrap">
        <table class="work-table">
            <thead>
                <tr>
                    <th>Nomor STH</th>
                    <th>Diajukan</th>
                    <th>Diterima Gudang</th>
                    <th>Menunggu jemput</th>
                    <th>Status &amp; catatan</th>
                    <th class="text-right">Dokumen &amp; bukti</th>
                </tr>
            </thead>
            <tbody>
                @forelse($handovers as $handover)
                    @php
                        $accepted = (int) $handover->receipts->sum('quantity');
                        $lastReceipt = $handover->receipts->last();
                    @endphp
                    <tr>
                        <td><a class="document-link" href="{{ route('documents.show', ['output', $handover->id]) }}">{{ $handover->number }}</a><span class="subtext">{{ $handover->created_at->format('d/m/Y H:i') }}</span></td>
                        <td><strong>{{ $handover->quantity }} pcs</strong></td>
                        <td>{{ $accepted }} pcs</td>
                        <td>{{ $handover->remaining }} pcs</td>
                        <td>
                            <x-badge :value="$handover->remaining === 0 ? 'Sudah dijemput Gudang' : 'Menunggu jemput Gudang'" :tone="$handover->remaining === 0 ? 'green' : 'yellow'"/>
                            <span class="subtext">{{ $handover->notes }}</span>
                        </td>
                        <td class="text-right">
                            <div class="table-actions">
                                <a class="btn btn-outline btn-sm" href="{{ route('documents.show', ['output', $handover->id]) }}" target="_blank" rel="noopener">Cetak</a>
                                <a class="btn btn-outline btn-sm" href="{{ route('documents.show', ['output', $handover->id, 'pdf' => 1]) }}">PDF</a>
                                @if($handover->bukti_serah_path)
                                    <a class="btn btn-soft btn-sm" href="{{ route('attachments.show', ['handover-proof', $handover->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Bukti jemput</a>
                                @endif
                                @if($lastReceipt?->bukti_terima_path)
                                    <a class="btn btn-soft btn-sm" href="{{ route('attachments.show', ['handover-receipt-proof', $lastReceipt->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Bukti terima</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty title="Belum ada permintaan jemput (STH)" description="Barang lolos QC final berada di area Produksi hingga Produksi menyatakan selesai &amp; mengirim STH ke Gudang." icon="clipboard"/></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endif

@if($renderMode !== 'panel')
@if($canIssueSth && $handoverAvailable > 0 && $work->status !== 'closed' && ! $work->isHeld())
    @php
        $pickupProofId = 'sth-pickup-proof-'.$work->id;
    @endphp
    <x-dialog id="dialog-create-sth" title="Nyatakan Selesai & Minta Gudang Menjemput (STH)" class="dialog-wide">
        <div class="evidence-split">
            <form class="evidence-main form-stack" method="post" action="{{ route('production.output', $work) }}" enctype="multipart/form-data" data-proof-form="sth-handover" data-sample-url="{{ route('production.output.sample-proof', $work) }}" data-order-number="{{ $work->number }}">
                <x-token/>
                <input type="hidden" name="_dialog" value="dialog-create-sth">
                <input type="hidden" name="use_sample_proof" value="0" data-use-sample-proof>
                <p class="inline-note">Nyatakan produksi selesai setelah QC final dan lampirkan bukti permintaan jemput agar Petugas Gudang mengambil barang jadi dari area Produksi.</p>
                <div class="form-grid">
                    <x-field label="Jumlah hasil siap dijemput (pcs)" name="quantity" type="number" min="1" :max="$handoverAvailable" :value="$handoverAvailable" dialog="dialog-create-sth" :required="true"/>
                    <x-field label="Lokasi barang / kondisi kemasan / catatan" name="notes" minlength="5" dialog="dialog-create-sth" :required="true"/>
                </div>
                <x-proof-field
                    name="bukti_serah"
                    :inputId="$pickupProofId"
                    label="Bukti selesai & minta jemput Gudang"
                    :required="true"
                    :sampleEnabled="$sthSampleEnabled"
                    dialog="dialog-create-sth"
                    alt="Pratinjau bukti selesai produksi & permintaan jemput"
                />
                <x-signature-pad name="signature_data" :inputId="'sig-sth-out-'.$work->id" label="Tanda tangan penyerah Produksi" :previewTarget="'preview-sig-sth-out-'.$work->id"/>
                <x-dialog-actions><button class="btn btn-primary">Kirim permintaan jemput (STH)</button></x-dialog-actions>
            </form>
            <x-evidence-panel
                title="Pratinjau & contoh bukti STH"
                :liveUploadFor="$pickupProofId"
                :liveSigId="'preview-sig-sth-out-'.$work->id"
                sampleKind="sth"
                :previous="[['label' => 'Alur penjemputan hasil (STH)', 'empty' => 'Bukti selesai & tanda tangan Produksi akan tampil di halaman Petugas Gudang sebagai acuan penjemputan barang jadi.']]"
            />
        </div>
    </x-dialog>
@endif

@can('warehouse.execute')
    @if($work->status !== 'closed' && $handovers->sum('remaining') > 0)
        @php
            $sthProofId = 'sth-proof-'.$work->id;
            $sthSigPreviewId = 'preview-sig-sth-in-'.$work->id;
            $maxReceivableSth = min((int) $handovers->sum('remaining'), max(0, $work->final_passed - $work->received));
            $latestPendingSth = $handovers->first(fn ($h) => $h->remaining > 0) ?? $handovers->last();
            $sthPrev = [];
            if ($latestPendingSth) {
                $sthPrev[] = [
                    'label' => 'Bukti selesai & minta jemput Produksi ('.$latestPendingSth->number.')',
                    'signer' => $latestPendingSth->creator?->name,
                    'time' => $latestPendingSth->created_at->format('d/m/Y H:i'),
                    'url' => $latestPendingSth->bukti_serah_path ? route('attachments.show', ['handover-proof', $latestPendingSth->id, 'preview' => 1]) : null,
                    'downloadUrl' => $latestPendingSth->bukti_serah_path ? route('attachments.show', ['handover-proof', $latestPendingSth->id]) : null,
                    'isPdf' => $latestPendingSth->bukti_serah_path && str_ends_with(strtolower($latestPendingSth->bukti_serah_path), '.pdf'),
                    'empty' => 'Produksi belum melampirkan berkas bukti penjemputan pada STH ini.',
                ];
                $sthPrev[] = [
                    'label' => 'Tanda tangan penyerah Produksi ('.$latestPendingSth->number.')',
                    'signer' => $latestPendingSth->creator?->name,
                    'time' => $latestPendingSth->created_at->format('d/m/Y H:i'),
                    'url' => $latestPendingSth->ttd_pengirim_path ? route('attachments.show', ['handover-sender-sig', $latestPendingSth->id, 'preview' => 1]) : null,
                    'downloadUrl' => $latestPendingSth->ttd_pengirim_path ? route('attachments.show', ['handover-sender-sig', $latestPendingSth->id]) : null,
                    'isPdf' => false,
                    'empty' => 'Penyerah Produksi belum melampirkan tanda tangan digital pada dokumen STH ini.',
                ];
            } else {
                $sthPrev[] = [
                    'label' => 'Dokumen STH Produksi',
                    'empty' => 'Belum ada dokumen STH aktif dengan tanda tangan Produksi.',
                ];
            }
        @endphp
        <x-dialog id="dialog-receive-sth" title="Konfirmasi Jemput & Penerimaan Fisik Hasil (STH)" class="dialog-wide">
            <div id="terima-hasil" class="evidence-split">
                <form method="post" class="evidence-main form-stack" action="{{ route('warehouse.output', $work) }}" enctype="multipart/form-data" data-proof-form="sth-receipt" data-sample-url="{{ route('warehouse.output.sample-proof', $work) }}" data-order-number="{{ $work->number }}" data-confirm="Konfirmasi penjemputan dan penerimaan fisik hasil produksi? Stok Gudang akan bertambah.">
                    <x-token/>
                    <input type="hidden" name="_dialog" value="dialog-receive-sth">
                    <input type="hidden" name="use_sample_proof" value="0" data-use-sample-proof>
                    <div class="form-grid">
                        <x-field label="Jumlah dijemput & diterima (pcs)" name="quantity" type="number" min="1" :max="$maxReceivableSth" :value="$maxReceivableSth" dialog="dialog-receive-sth" :required="true"/>
                        <x-field label="Hasil pemeriksaan fisik / selisih" name="notes" type="textarea" dialog="dialog-receive-sth" :required="true"/>
                    </div>
                    <x-proof-field
                        name="bukti_terima"
                        :inputId="$sthProofId"
                        label="Bukti jemput & terima fisik Gudang (opsional)"
                        :sampleEnabled="$sthSampleEnabled"
                        dialog="dialog-receive-sth"
                        alt="Pratinjau bukti terima fisik Gudang"
                    />
                    <x-signature-pad name="signature_data" :inputId="'sig-sth-in-'.$work->id" label="Tanda tangan penerima Gudang" :previewTarget="$sthSigPreviewId"/>
                    <x-dialog-actions><button class="btn btn-primary">Konfirmasi penerimaan Gudang</button></x-dialog-actions>
                </form>
                <x-evidence-panel
                    title="Bukti Produksi & pratinjau"
                    :previous="$sthPrev"
                    :liveUploadFor="$sthProofId"
                    :liveSigId="$sthSigPreviewId"
                    sampleKind="sth"
                />
            </div>
        </x-dialog>
    @endif
@endcan
@endif

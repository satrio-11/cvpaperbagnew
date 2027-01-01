@php
    $stage = $submission->stage;
    $work = $stage->workOrder;
    $submittedTotal = (int) $submission->quantity;
    $reviewedTotal = (int) $submission->reviewed;
    $remainingQc = max(0, $submittedTotal - $reviewedTotal);
    $qcProofInputId = 'qc-proof-'.$submission->id.'-'.($fromQueue ?? false ? 'q' : 'm');
    $dialogRef = $dialogId ?? null;
    $sampleEnabled = \App\Support\SampleQcProof::enabled();
    $defectOptions = \App\Support\QcTemplates::defectsFor($stage, $work);
@endphp
<form method="post" action="{{ route('quality.action', [$submission, 'inspect']) }}" enctype="multipart/form-data"
    class="form-stack qc-inspect-form"
    data-qc-form
    data-qc-max="{{ $remainingQc }}"
    data-preview-url="{{ route('quality.preview', $submission) }}"
    data-sample-url="{{ route('quality.sample-proof', $submission) }}"
    data-confirm="Simpan hasil pemeriksaan QC ini?">
    <x-token/>
    @if($fromQueue ?? false)<input type="hidden" name="from_queue" value="1">@endif
    @if($dialogRef)<input type="hidden" name="_dialog" value="{{ $dialogRef }}">@endif
    <input type="hidden" name="use_sample_proof" value="0" data-qc-use-sample>
    <input type="hidden" name="sample_snapshot" value="" data-qc-sample-snapshot>
    <input type="hidden" name="defect" value="" data-qc-defect-combined>

    @if($submission->bukti_pengajuan_path)
        <p class="inline-note"><strong>Bukti dari Operator:</strong> {{ $submission->submitter?->name }} · {{ $submission->created_at->format('d/m/Y H:i') }} · <a class="document-link" href="{{ route('attachments.show', ['submission-proof', $submission->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Lihat bukti</a></p>
    @endif

    <div class="form-grid three-cols">
        <div class="field">
            <label>Jumlah diajukan</label>
            <input type="text" value="{{ number_format($submittedTotal, 0, ',', '.') }} pcs" readonly tabindex="-1">
        </div>
        <div class="field">
            <label>Sudah diperiksa</label>
            <input type="text" value="{{ number_format($reviewedTotal, 0, ',', '.') }} pcs" readonly tabindex="-1">
        </div>
        <div class="field">
            <label>Sisa belum diperiksa</label>
            <input type="text" value="{{ number_format($remainingQc, 0, ',', '.') }} pcs" readonly tabindex="-1">
        </div>
    </div>

    <div class="form-grid three-cols">
        <x-field label="Jumlah diperiksa" name="checked_qty" :input-id="'qc-checked-'.$submission->id.'-'.($fromQueue ?? false ? 'q' : 'm')" type="number" min="1" :max="$remainingQc" :value="$remainingQc" :dialog="$dialogRef" :required="true" data-qc-checked/>
        <x-field label="Jumlah tidak lolos" name="failed" :input-id="'qc-failed-'.$submission->id.'-'.($fromQueue ?? false ? 'q' : 'm')" type="number" min="0" :max="$remainingQc" value="0" :dialog="$dialogRef" :required="true" data-qc-failed/>
        <div class="field">
            <label>Jumlah lolos</label>
            <input type="number" name="passed" value="{{ $remainingQc }}" min="0" max="{{ $remainingQc }}" readonly tabindex="-1" data-qc-passed>
        </div>
    </div>

    <div class="form-grid three-cols">
        <x-field label="Usulan rusak permanen" name="propose_scrap_qty" :input-id="'qc-scrap-'.$submission->id.'-'.($fromQueue ?? false ? 'q' : 'm')" type="number" min="0" max="0" value="0" :dialog="$dialogRef" data-qc-scrap readonly/>
        <div class="field">
            <label>Perlu diperbaiki</label>
            <input type="number" value="0" min="0" max="{{ $remainingQc }}" readonly tabindex="-1" data-qc-rework>
        </div>
        <div class="field">
            <label>Tingkat kelulusan</label>
            <input type="text" value="100,0%" readonly tabindex="-1" data-qc-pass-rate>
        </div>
    </div>

    <div class="qc-defect-box" data-qc-defect-fields hidden>
        <x-field label="Dugaan penyebab" name="cause" :input-id="'qc-cause-'.$submission->id.'-'.($fromQueue ?? false ? 'q' : 'm')" :dialog="$dialogRef">
            <select id="qc-cause-{{ $submission->id }}-{{ $fromQueue ?? false ? 'q' : 'm' }}" name="cause" data-qc-cause>
                <option value="">Pilih dugaan penyebab</option>
                @foreach(\App\Support\QcTemplates::CAUSES as $causeKey => $causeLabel)
                    <option value="{{ $causeKey }}">{{ $causeLabel }}</option>
                @endforeach
            </select>
        </x-field>

        <div class="field">
            <label>Jenis cacat <span class="required">*</span></label>
            <div class="qc-defect-pills" data-qc-defect-pills>
                @foreach($defectOptions as $defectOption)
                    <label class="qc-defect-pill">
                        <input type="checkbox" name="defect_choices[]" value="{{ $defectOption }}" data-qc-defect-choice>
                        <span>{{ $defectOption }}</span>
                    </label>
                @endforeach
            </div>
            <div class="qc-defect-other" data-qc-defect-other-wrap hidden>
                <input type="text" name="defect_other" maxlength="160" placeholder="Sebutkan jenis cacat lainnya" data-qc-defect-other>
            </div>
            @if($dialogRef === null || old('_dialog') === $dialogRef)
                @error('defect')<span class="field-error">{{ $message }}</span>@enderror
            @endif
        </div>
    </div>

    <div class="field payment-proof-field">
        <label for="{{ $qcProofInputId }}">Bukti hasil pemeriksaan <span class="required">*</span></label>
        <input id="{{ $qcProofInputId }}" type="file" name="bukti_qc" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" class="visually-hidden" data-qc-proof-input>
        <div class="payment-proof-actions">
            <label for="{{ $qcProofInputId }}" class="btn btn-outline"><x-icon name="plus"/>Pilih berkas</label>
            <button type="button" class="btn btn-outline" data-qc-preview-btn><x-icon name="print"/>Cetak lembar QC</button>
            @if($sampleEnabled)
                <button type="button" class="btn btn-soft" data-qc-sample-btn><x-icon name="clipboard"/>Gunakan contoh bukti</button>
            @endif
        </div>
        <small class="subtext">Bertanda tangan Operator dan Staf QC. Maks. 5 MB (JPG/PNG/PDF).</small>
        <p class="field-error" data-qc-sample-stale hidden>Isian pemeriksaan berubah setelah contoh bukti dibuat. Klik "Gunakan contoh bukti" lagi atau unggah berkas terbaru.</p>
        <div class="payment-proof-preview" data-qc-sample-preview hidden>
            <div class="payment-proof-thumb">
                <img data-qc-sample-img alt="Pratinjau bukti pemeriksaan QC" hidden>
                <span class="payment-proof-pdf-tag" data-qc-sample-pdf hidden>PDF</span>
            </div>
            <div class="payment-proof-meta">
                <strong data-qc-proof-name>Contoh bukti siap dilampirkan</strong>
                <span class="badge badge-yellow" data-qc-sample-badge hidden>Contoh bukti</span>
                <div class="payment-proof-card-actions">
                    <a class="btn-link" data-qc-sample-link target="_blank" rel="noopener">Lihat</a>
                    <button type="button" class="btn-link text-red" data-qc-proof-clear>Hapus</button>
                </div>
            </div>
        </div>
        @if($dialogRef === null || old('_dialog') === $dialogRef)
            @error('bukti_qc')<span class="field-error">{{ $message }}</span>@enderror
        @endif
    </div>

    <div class="qc-form-actions">
        @if($dialogRef)
            <button type="button" class="btn btn-outline" data-dialog-close>Batal</button>
        @endif
        <button type="submit" class="btn btn-primary">Simpan hasil QC</button>
    </div>
</form>

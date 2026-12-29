@php
    $remainingQc = max(0, (int) $submission->quantity - (int) $submission->reviewed);
    $qcProofInputId = 'qc-proof-'.$submission->id.'-'.($fromQueue ?? false ? 'q' : 'm');
@endphp
<form method="post" action="{{ route('quality.action', [$submission, 'inspect']) }}" enctype="multipart/form-data" class="form-stack qc-inspect-form" data-qc-form data-qc-max="{{ $remainingQc }}" data-sample-url="{{ route('quality.sample-proof', $submission) }}" data-confirm="Simpan hasil pemeriksaan QC ini?">
    <x-token/>
    @if($fromQueue ?? false)<input type="hidden" name="from_queue" value="1">@endif
    <input type="hidden" name="use_sample_proof" value="0" data-qc-use-sample>

    <div class="form-grid four">
        <div class="field">
            <label>Jumlah diajukan</label>
            <input type="text" value="{{ number_format($remainingQc, 0, ',', '.') }} pcs" readonly tabindex="-1">
        </div>
        <x-field label="Jumlah diperiksa" name="checked_qty" type="number" min="1" :max="$remainingQc" :value="$remainingQc" :required="true" data-qc-checked/>
        <x-field label="Jumlah tidak lolos" name="failed" type="number" min="0" :max="$remainingQc" value="0" :required="true" data-qc-failed/>
        <div class="field">
            <label>Jumlah lolos (otomatis)</label>
            <input type="number" name="passed" value="{{ $remainingQc }}" min="0" max="{{ $remainingQc }}" readonly data-qc-passed>
        </div>
    </div>

    <div class="qc-defect-box" data-qc-defect-fields hidden>
        <div class="form-grid">
            <x-field label="Jenis cacat" name="defect" placeholder="Contoh: lem terlepas, lipatan miring" data-qc-defect-required/>
            <x-field label="Dugaan penyebab" name="cause">
                <select name="cause" data-qc-defect-required>
                    <option value="">Pilih penyebab</option>
                    <option value="mesin">Mesin</option>
                    <option value="bahan">Bahan</option>
                    <option value="proses">Proses</option>
                    <option value="lainnya">Lainnya</option>
                </select>
            </x-field>
        </div>
        <div class="form-grid">
            <x-field label="Tindak lanjut perbaikan" name="notes" placeholder="Instruksi rework untuk Operator"/>
            <x-field label="Usulan rusak permanen (opsional, pcs)" name="propose_scrap_qty" type="number" min="0" :max="$remainingQc" value="0" data-qc-scrap/>
        </div>
        <x-field label="Alasan rusak permanen (jika diusulkan)" name="scrap_reason" placeholder="Isi jika sebagian unit tidak layak diperbaiki"/>
    </div>

    <div class="field">
        <label for="{{ $qcProofInputId }}">Bukti pemeriksaan QC <span class="muted">(opsional · JPG/PNG/PDF maks. 5 MB)</span></label>
        <div class="auto-date-row" style="flex-wrap:wrap">
            <input id="{{ $qcProofInputId }}" type="file" name="bukti_qc" accept=".jpg,.jpeg,.png,.pdf" data-qc-proof-input style="flex:1 1 240px">
            @if(\App\Support\SampleQcProof::enabled())
                <button type="button" class="btn btn-outline btn-sm" data-qc-sample-btn><x-icon name="clipboard"/>Gunakan contoh bukti</button>
            @endif
        </div>
        <div data-qc-sample-preview hidden style="margin-top:8px">
            <a data-qc-sample-link target="_blank" rel="noopener">
                <img data-qc-sample-img alt="Pratinjau contoh bukti QC" style="max-height:110px;border:1px solid var(--line);border-radius:8px;">
            </a>
            <small class="subtext">Contoh bukti simulasi siap dilampirkan.</small>
        </div>
    </div>

    <div class="qc-form-actions">
        <button type="submit" class="btn btn-primary">Simpan hasil QC</button>
    </div>
</form>

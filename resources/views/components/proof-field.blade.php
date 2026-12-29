@props([
    'name' => 'bukti_keluar',
    'inputId' => null,
    'label' => 'Bukti serah terima (opsional)',
    'hint' => 'Maks. 5 MB (JPG/PNG/PDF).',
    'required' => false,
    'sampleEnabled' => false,
    'dialog' => null,
    'alt' => 'Pratinjau bukti serah terima',
])
@php($uid = $inputId ?? 'proof-'.Illuminate\Support\Str::random(8))
<div class="field payment-proof-field">
    <label for="{{ $uid }}">{{ $label }} @if($required)<span class="required">*</span>@endif</label>
    <input type="file" id="{{ $uid }}" name="{{ $name }}" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" class="visually-hidden" data-proof-input @required($required)>
    <div class="payment-proof-actions">
        <label for="{{ $uid }}" class="btn btn-outline"><x-icon name="plus"/>Pilih berkas (JPG/PNG/PDF)</label>
        @if($sampleEnabled)
            <button type="button" class="btn btn-soft" data-use-sample-btn>
                <x-icon name="clipboard"/>Gunakan contoh bukti
            </button>
        @endif
        {{ $slot }}
    </div>
    @if($hint)<small class="subtext">{{ $hint }}</small>@endif
    <div class="payment-proof-preview" data-proof-preview hidden>
        <div class="payment-proof-thumb">
            <img alt="{{ $alt }}" data-proof-img hidden>
            <span class="payment-proof-pdf-tag" data-proof-pdf hidden>PDF</span>
        </div>
        <div class="payment-proof-meta">
            <strong data-proof-name></strong>
            <span class="badge badge-yellow" data-proof-sample-badge hidden>Contoh bukti</span>
            <div class="payment-proof-card-actions">
                <a class="btn-link" href="#" target="_blank" rel="noopener" data-proof-view>Lihat</a>
                <button type="button" class="btn-link" data-proof-replace>Ganti</button>
                <button type="button" class="btn-link text-red" data-proof-remove>Hapus</button>
            </div>
        </div>
    </div>
    @if($dialog === null || old('_dialog') === $dialog)
        @error($name)<span class="field-error">{{ $message }}</span>@enderror
    @endif
</div>

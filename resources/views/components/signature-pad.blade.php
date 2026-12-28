@props([
    'name' => 'signature_data',
    'label' => 'Tanda tangan digital (opsional)',
    'hint' => 'Tarik mouse atau jari pada kotak untuk membubuhkan tanda tangan.',
    'inputId' => null,
    'required' => false,
    'previewTarget' => null,
])
@php($uid = $inputId ?? 'sig-'.Illuminate\Support\Str::random(8))
<div class="field signature-field" data-signature-pad @if($previewTarget) data-live-sig-target="{{ $previewTarget }}" @endif>
    <div class="signature-header">
        <label for="{{ $uid }}-canvas">{{ $label }} @if($required)<span class="required">*</span>@endif</label>
        <div class="signature-actions">
            <span class="subtext" data-signature-status>Belum digambar</span>
            <button type="button" class="btn btn-outline btn-sm" data-signature-clear>Hapus / Ulangi</button>
        </div>
    </div>
    <div class="signature-box">
        <canvas id="{{ $uid }}-canvas" class="signature-canvas" width="440" height="140" role="img" aria-label="{{ $label }}"></canvas>
    </div>
    <input type="hidden" name="{{ $name }}" id="{{ $uid }}" value="" data-signature-input>
    @if($hint)<small>{{ $hint }}</small>@endif
    @error($name)<span class="field-error">{{ $message }}</span>@enderror
</div>

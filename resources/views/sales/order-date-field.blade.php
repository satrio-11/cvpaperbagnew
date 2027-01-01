<div class="field" data-order-date-field
    @if(! empty($fixedType)) data-fixed-type="{{ $fixedType }}" @endif
    data-default-custom="{{ $defaultCustom }}"
    data-default-delivery="{{ $defaultDelivery }}"
    data-user-edited="{{ $userEdited }}">
    <label for="{{ $inputId }}"><span data-date-label>{{ $label }}</span> <span class="required" data-date-required @if(! $isRequired) hidden @endif>*</span></label>
    <input id="{{ $inputId }}" name="due_date" type="date" value="{{ $value }}" min="{{ today()->toDateString() }}" @required($isRequired)
        @if(! empty($error)) aria-invalid="true" aria-describedby="{{ $inputId }}-error" @else aria-describedby="{{ $inputId }}-hint" @endif>
    <small id="{{ $inputId }}-hint" data-date-hint>{{ $hint }}</small>
    @if(! empty($hasCapacityModal))
        <button type="button" class="btn-link sales-cap-trigger" data-order-type="custom" data-dialog-open="dialog-sales-capacity">Lihat kapasitas tanggal</button>
    @endif
    @if(! empty($error))<span id="{{ $inputId }}-error" class="field-error">{{ $error }}</span>@endif
</div>

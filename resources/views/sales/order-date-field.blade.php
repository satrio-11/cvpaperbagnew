<div class="field" data-order-date-field
    @if(! empty($fixedType)) data-fixed-type="{{ $fixedType }}" @endif
    data-default-custom="{{ $defaultCustom }}"
    data-default-delivery="{{ $defaultDelivery }}"
    data-user-edited="{{ $userEdited }}">
    <label for="{{ $inputId }}" data-date-field-label data-base-id="{{ $inputId }}"><span data-date-label>{{ $label }}</span> <span class="required" data-date-required @if(! $isRequired) hidden @endif>*</span></label>
    <input id="{{ $inputId }}" name="due_date" type="date" value="{{ $value }}" min="{{ today()->toDateString() }}" data-order-date-native @required($isRequired)
        @if(! empty($error)) aria-invalid="true" aria-describedby="{{ $inputId }}-error" @else aria-describedby="{{ $inputId }}-hint" @endif>
    @if(! empty($hasCapacityModal))
        @php
            $pickerLabel = 'Pilih estimasi tanggal selesai';
            if (! empty($value)) {
                try {
                    $pickerLabel = \Carbon\Carbon::parse($value)->translatedFormat('d M Y');
                } catch (\Throwable) {
                }
            }
        @endphp
        <input type="hidden" name="due_date" value="{{ $value }}" data-sales-cal-input disabled>
        <button type="button" id="{{ $inputId }}-trigger" class="date-picker-trigger" data-sales-cal-trigger data-dialog-open="dialog-sales-capacity" hidden
            @if(! empty($error)) aria-invalid="true" aria-describedby="{{ $inputId }}-error" @else aria-describedby="{{ $inputId }}-hint" @endif>
            <span data-sales-cal-label>{{ $pickerLabel }}</span>
            <x-icon name="calendar"/>
        </button>
    @endif
    <small id="{{ $inputId }}-hint" data-date-hint>{{ $hint }}</small>
    @if(! empty($error))<span id="{{ $inputId }}-error" class="field-error">{{ $error }}</span>@endif
</div>

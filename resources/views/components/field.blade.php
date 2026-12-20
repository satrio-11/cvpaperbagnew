
@props(['label','name','type'=>'text','value'=>null,'hint'=>null,'required'=>false,'inputId'=>null,'dialog'=>null])
@php($key=trim(preg_replace('/\[([^\]]*)\]/', '.$1', $name),'.'))
@php($id = $inputId ?? $name)
@php($restore = $dialog === null || old('_dialog') === $dialog)
@php($error = $restore ? $errors->first($key) : null)
@php($feedbackId = $error ? $id.'-error' : ($hint ? $id.'-hint' : null))
@php($inputValue = $restore ? old($key,$value) : $value)
<div class="field">
    <label for="{{ $id }}">{{ $label }}
@if($required)<span class="required">*</span>
@endif</label>

@if(trim($slot)) {{ $slot }}

@elseif($type==='textarea')<textarea id="{{ $id }}" name="{{ $name }}" {{ $attributes }} @if($feedbackId) aria-describedby="{{ $feedbackId }}" @endif @if($error) aria-invalid="true" @endif
@required($required)>{{ $inputValue }}</textarea>

@else<input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" @unless($type === 'file') value="{{ $inputValue }}" @endunless {{ $attributes }} @if($feedbackId) aria-describedby="{{ $feedbackId }}" @endif @if($error) aria-invalid="true" @endif
@required($required)>

@endif

@if($hint)<small id="{{ $id }}-hint">{{ $hint }}</small>
@endif

@if($error)<span class="field-error" id="{{ $id }}-error">{{ $error }}</span>
@endif
</div>

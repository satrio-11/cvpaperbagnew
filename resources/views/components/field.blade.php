
@props(['label','name','type'=>'text','value'=>null,'hint'=>null,'required'=>false])
@php($key=trim(preg_replace('/\[([^\]]*)\]/', '.$1', $name),'.'))
<div class="field">
    <label for="{{ $name }}">{{ $label }} 
@if($required)<span class="required">*</span>
@endif</label>
    
@if(trim($slot)) {{ $slot }}
    
@elseif($type==='textarea')<textarea id="{{ $name }}" name="{{ $name }}" {{ $attributes }} 
@required($required)>{{ old($key,$value) }}</textarea>
    
@else<input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" value="{{ old($key,$value) }}" {{ $attributes }} 
@required($required)>
    
@endif
    
@if($hint)<small>{{ $hint }}</small>
@endif
    
@error($key)<span class="field-error">{{ $message }}</span>
@enderror
</div>

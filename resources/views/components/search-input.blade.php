@props(['label', 'value' => '', 'placeholder' => null, 'name' => 'q'])

<label class="search-input">
    <x-icon name="search"/>
    <span class="visually-hidden">{{ $label }}</span>
    <input type="search" name="{{ $name }}" value="{{ $value }}" placeholder="{{ $placeholder ?? $label }}" maxlength="100" {{ $attributes }}>
    {{ $slot }}
</label>

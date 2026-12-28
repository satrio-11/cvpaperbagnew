@props(['id', 'title', 'allowNested' => false])
<dialog id="{{ $id }}" {{ $attributes->merge(['class' => 'form-dialog']) }} data-app-dialog @if($allowNested) data-allow-nested @endif @if(old('_dialog') === $id) data-reopen @endif aria-labelledby="{{ $id }}-title">
    <header class="form-dialog-header">
        <h2 id="{{ $id }}-title">{{ $title }}</h2>
        <button type="button" class="icon-button" data-dialog-close title="Tutup dialog" aria-label="Tutup dialog"><x-icon name="close"/></button>
    </header>
    <div class="form-dialog-body">
        {{ $slot }}
    </div>
</dialog>

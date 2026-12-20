@if(session()->hasAny(['success','info']) || $errors->any())
    <div class="toast-stack" aria-label="Pemberitahuan">
        @php($tone = session('success') ? 'success' : 'info')
        @if(session($tone))
                <section class="toast toast-{{ $tone }}" data-toast data-timeout="4500" role="status" aria-atomic="true">
                    <x-icon :name="$tone === 'success' ? 'check' : 'file'"/><p>{{ session($tone) }}</p>
                    <button type="button" class="icon-button" data-dismiss title="Tutup pesan" aria-label="Tutup pesan"><x-icon name="close"/></button>
                </section>
        @endif
        @if($errors->any())
            <section class="toast toast-error" data-toast data-flash-error role="alert" aria-atomic="true">
                <x-icon name="help"/>
                <div>
                    @foreach(array_slice($errors->all(), 0, 3) as $error)<p>{{ $error }}</p>@endforeach
                    @if(count($errors->all()) > 3)<p>Periksa keterangan pada kolom formulir.</p>@endif
                </div>
                <button type="button" class="icon-button" data-dismiss title="Tutup pesan" aria-label="Tutup pesan"><x-icon name="close"/></button>
            </section>
        @endif
    </div>
@endif

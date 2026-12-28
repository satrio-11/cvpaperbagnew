@php($refData = $order ? $order->designReferences() : ['files' => [], 'notes' => null])
@if(! empty($refData['files']) || ! empty($refData['notes']))
    <div class="design-ref-saved section-gap">
        <div class="design-ref-saved-head">
            <strong>Referensi desain awal</strong>
            <span class="badge badge-gray">Belum menjadi desain final</span>
        </div>
        @if(! empty($refData['files']))
            <div class="design-ref-grid">
                @foreach($refData['files'] as $index => $file)
                    @php($previewUrl = route('attachments.show', ['design-reference', $order->id, 'index' => $index, 'preview' => 1]))
                    @php($downloadUrl = route('attachments.show', ['design-reference', $order->id, 'index' => $index]))
                    @php($isPdf = ($file['mime'] ?? '') === 'application/pdf' || strtolower(pathinfo($file['path'] ?? '', PATHINFO_EXTENSION)) === 'pdf')
                    <figure class="design-ref-card">
                        @if($isPdf)
                            <a class="design-ref-thumb is-pdf" href="{{ $previewUrl }}" target="_blank" rel="noopener" title="Buka PDF referensi">
                                <x-icon name="clipboard"/>
                                <span>PDF</span>
                            </a>
                        @else
                            <a class="design-ref-thumb" href="{{ $previewUrl }}" target="_blank" rel="noopener" title="Buka gambar penuh">
                                <img src="{{ $previewUrl }}" alt="{{ $file['label'] ?? $file['name'] }}" loading="lazy">
                            </a>
                        @endif
                        <figcaption>
                            <span class="design-ref-name" title="{{ $file['label'] ?? $file['name'] }}">{{ $file['label'] ?? $file['name'] }}</span>
                            @if(($file['source'] ?? '') === 'sample')
                                <span class="badge badge-yellow">Contoh referensi</span>
                            @endif
                            <div class="design-ref-card-links">
                                <a class="btn-link" href="{{ $previewUrl }}" target="_blank" rel="noopener">Lihat</a>
                                <a class="btn-link" href="{{ $downloadUrl }}">Unduh</a>
                            </div>
                        </figcaption>
                    </figure>
                @endforeach
            </div>
        @endif
        @if(! empty($refData['notes']))
            <p class="subtext design-ref-notes"><strong>Catatan desain:</strong> {{ $refData['notes'] }}</p>
        @endif
    </div>
@endif

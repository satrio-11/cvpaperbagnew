@props(['previous' => [], 'empty' => null])
{{-- Bukti dari pihak sebelumnya, diringkas di atas formulir. Pratinjau unggahan sendiri sudah tampil di x-proof-field. --}}
@php($sources = collect($previous)->filter(fn ($item) => ! empty($item['url'])))
@if($sources->isNotEmpty())
    <ul class="proof-source-list">
        @foreach($sources as $item)
            <li class="proof-source">
                @if(! empty($item['isPdf']))
                    <span class="proof-source-thumb"><x-icon name="file"/></span>
                @else
                    <span class="proof-source-thumb"><img src="{{ $item['url'] }}" alt="{{ $item['label'] }}" loading="lazy"></span>
                @endif
                <span class="proof-source-text">
                    <strong>{{ $item['label'] }}</strong>
                    <span>{{ collect([$item['signer'] ?? null, $item['time'] ?? null])->filter()->join(' · ') }}</span>
                </span>
                <a class="btn btn-outline btn-sm" href="{{ $item['url'] }}" target="_blank" rel="noopener">Lihat</a>
            </li>
        @endforeach
    </ul>
@elseif($empty)
    <p class="inline-note">{{ $empty }}</p>
@endif

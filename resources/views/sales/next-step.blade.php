@php
    $next = App\Support\OrderNextStep::for($order);
    $nextTone = App\Support\OrderNextStep::tone($next, auth()->user());
@endphp
<section class="next-action-bar {{ $nextTone }} section-gap" id="langkah-berikutnya" aria-label="Langkah berikutnya">
    <div class="next-action-copy">
        <span class="stat-icon tone-{{ ['is-complete' => 'green', 'is-ready' => 'blue', 'is-waiting' => 'yellow'][$nextTone] }}"><x-icon :name="$next['role'] ? 'clock' : 'check'"/></span>
        <div>
            <strong>{{ $next['role'] ? 'Langkah berikutnya: '.$next['title'] : $next['title'] }}</strong>
            <p>{{ $next['detail'] }}</p>
        </div>
    </div>
    @if($next['owner'])
        <x-badge :value="$nextTone === 'is-ready' ? 'Giliran Anda' : 'Menunggu '.$next['owner']" :tone="$nextTone === 'is-ready' ? 'blue' : 'yellow'"/>
    @endif
</section>

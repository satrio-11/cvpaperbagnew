@php
    $next = App\Support\OrderNextStep::for($order);
    $nextTone = App\Support\OrderNextStep::tone($next, auth()->user());
    $forSales = auth()->user()->role === 'sales';
    $progressOnly = $forSales && $nextTone === 'is-waiting';
@endphp
@if($progressOnly)
<section class="next-action-bar is-progress section-gap" id="langkah-berikutnya" aria-label="Proses pesanan">
    <div class="next-action-copy">
        <span class="stat-icon tone-blue"><x-icon name="clock"/></span>
        <div>
            <p>Proses saat ini</p>
            <strong>{{ App\Support\OrderNextStep::progress($order) }}</strong>
        </div>
    </div>
</section>
@else
<section class="next-action-bar {{ $nextTone }} section-gap" id="langkah-berikutnya" aria-label="{{ $forSales ? 'Proses pesanan' : 'Langkah berikutnya' }}">
    <div class="next-action-copy">
        <span class="stat-icon tone-{{ ['is-complete' => 'green', 'is-ready' => 'blue', 'is-waiting' => 'yellow'][$nextTone] }}"><x-icon :name="$next['role'] ? 'clock' : 'check'"/></span>
        <div>
            <strong>{{ $next['role'] && ! $forSales ? 'Langkah berikutnya: '.$next['title'] : $next['title'] }}</strong>
            <p>{{ $next['detail'] }}</p>
        </div>
    </div>
    @if($next['owner'])
        <x-badge :value="$nextTone === 'is-ready' ? 'Giliran Anda' : 'Menunggu '.$next['owner']" :tone="$nextTone === 'is-ready' ? 'blue' : 'yellow'"/>
    @endif
</section>
@endif

@php
    $timeline = App\Support\OrderTimeline::forOrder($order, auth()->user());
    $isEmbedded = ! empty($embedded);
@endphp
<section class="{{ $isEmbedded ? 'order-tracking-embedded' : 'panel section-gap' }}" id="pelacakan-pesanan" aria-label="Pelacakan pesanan">
    <div class="{{ $isEmbedded ? 'order-tracking-embedded-head' : 'panel-header' }}">
        <h2>Pelacakan pesanan</h2>
    </div>
    <div class="{{ $isEmbedded ? 'order-tracking-embedded-body' : 'panel-body' }}">
        <ol class="order-timeline-grid {{ $order->type === 'ready' ? 'is-five' : '' }}">
            @foreach($timeline as $step)
                <li class="timeline-step is-{{ $step['state'] }}">
                    <div class="timeline-step-head">
                        <strong>{{ $step['label'] }}</strong>
                        @if($step['state'] === 'done')
                            <span class="badge badge-green">Selesai</span>
                        @elseif($step['state'] === 'active')
                            <span class="badge badge-blue">Berjalan</span>
                        @elseif($step['state'] === 'blocked')
                            <span class="badge badge-red">Tertahan</span>
                        @elseif($step['state'] === 'na')
                            <span class="badge badge-gray">N/A</span>
                        @else
                            <span class="badge badge-yellow">Menunggu</span>
                        @endif
                    </div>
                    <p class="subtext">{{ $step['detail'] }}</p>
                    @if(! empty($step['time']))
                        <span class="timeline-step-time">{{ $step['time'] }}</span>
                    @endif
                </li>
            @endforeach
        </ol>
    </div>
</section>

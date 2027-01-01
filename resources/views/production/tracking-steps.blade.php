@php
    $trackingTitle = $trackingTitle ?? 'Pelacakan pekerjaan Produksi';
@endphp
<section class="order-tracking-embedded" aria-label="{{ $trackingTitle }}">
    <div class="order-tracking-embedded-head">
        <h2>{{ $trackingTitle }}</h2>
    </div>
    <div class="order-tracking-embedded-body">
        <ol class="order-timeline-grid is-five">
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
                        @else
                            <span class="badge badge-gray">Menunggu</span>
                        @endif
                    </div>
                    <p class="subtext">{{ $step['detail'] }}</p>
                    @if(! empty($step['time']))
                        <small class="timeline-step-time">{{ $step['time'] }}</small>
                    @endif
                </li>
            @endforeach
        </ol>
    </div>
</section>

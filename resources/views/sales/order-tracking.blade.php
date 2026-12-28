@php($timeline = App\Support\OrderTimeline::forOrder($order, auth()->user()))
<section class="panel section-gap" id="pelacakan-pesanan" aria-label="Kronologi pelacakan pesanan end-to-end">
    <div class="panel-header">
        <div>
            <h2>Pelacakan Pesanan End-to-End</h2>
            <p>Kronologi lintas divisi diturunkan langsung dari transaksi aktual tanpa input manual terpisah.</p>
        </div>
        <x-badge :value="$order->label"/>
    </div>
    <div class="panel-body">
        <ol class="order-timeline-grid">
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

@php
    $showCustomDocs = $order->type === 'custom' && (auth()->user()->can('schedule.view') || auth()->user()->can('sales.private'));
    $showPickupDocs = $order->delivery_method === 'pickup' && in_array($order->status, ['confirmed', 'completed'], true) && $order->outstanding === 0 && auth()->user()->can('sales.fulfillment');
    $scheduleSlot = $order->type === 'custom'
        ? App\Models\ScheduleSlot::where('order_id', $order->id)->where('order_version', $order->version)->where('status', 'confirmed')->first()
        : null;
@endphp
@if($showCustomDocs || $showPickupDocs)
<section class="panel workflow-doc-bar section-gap" aria-label="Dokumen pesanan">
    <div class="workflow-doc-row">
        <div class="workflow-doc-info">
            <span class="workflow-doc-label">Dokumen &amp; jadwal</span>
            @if($order->type === 'custom')
                <span class="badge {{ $scheduleSlot ? 'badge-blue' : 'badge-gray' }}">
                    {{ $scheduleSlot ? 'Jadwal '.$scheduleSlot->start_date->format('d/m').'–'.$scheduleSlot->end_date->format('d/m/Y') : 'Menunggu penjadwalan' }}
                </span>
            @endif
        </div>
        <div class="heading-actions">
            @if($order->type === 'custom')
                @can('schedule.view')<a class="btn btn-outline btn-sm" href="{{ route('schedule.index',['order'=>$order->id]) }}">Lihat jadwal produksi</a>@endcan
                @can('sales.private')
                    <a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="{{ route('documents.show',['agreement',$order->id]) }}">Lembar persetujuan</a>
                @endcan
            @endif
            @if($order->delivery_method === 'pickup' && in_array($order->status, ['confirmed', 'completed'], true) && $order->outstanding === 0)
                @can('sales.fulfillment')
                    @if($order->pickupAuthorization() || $order->status === 'completed')
                        <a class="btn btn-primary btn-sm" target="_blank" rel="noopener" href="{{ route('documents.show',['pickup',$order->id]) }}">Cetak otorisasi pengambilan</a>
                        <a class="btn btn-outline btn-sm" href="{{ route('documents.show',['pickup',$order->id,'pdf'=>1]) }}">PDF pengambilan</a>
                    @elseif($order->canIssuePickupAuthorization())
                        @can('sales.manage')
                            <form method="post" action="{{ route('orders.action',[$order,'issue-pickup']) }}">
                                <x-token/><button class="btn btn-primary btn-sm" type="submit">Terbitkan otorisasi pengambilan</button>
                            </form>
                        @else
                            <span class="subtext">Otorisasi pengambilan belum diterbitkan.</span>
                        @endcan
                    @endif
                @endcan
            @endif
        </div>
    </div>
</section>
@endif

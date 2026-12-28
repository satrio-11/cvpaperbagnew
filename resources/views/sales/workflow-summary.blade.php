<section class="panel workflow-summary section-gap" aria-label="Kesiapan pesanan">
    <div class="panel-header">
        <div>
            <h2>Kesiapan pesanan</h2>
            <p>Ringkasan status pembayaran, jadwal, desain, pengeluaran barang, dan penerimaan pelanggan.</p>
        </div>
        <div class="heading-actions">
            @if($order->type === 'custom')
                @can('schedule.request')<a class="btn btn-outline btn-sm" href="{{ route('schedule.index',['order'=>$order->id]) }}">Lihat / ajukan jadwal produksi</a>@endcan
                @can('sales.private')
                    <a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="{{ route('documents.show',['agreement',$order->id]) }}">Lembar persetujuan v{{ $order->version }}</a>
                    <a class="btn btn-outline btn-sm" href="{{ route('documents.show',['agreement',$order->id,'pdf'=>1]) }}">PDF persetujuan</a>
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
                            <span class="subtext">Otorisasi pengambilan belum diterbitkan oleh Admin Penjualan.</span>
                        @endcan
                    @endif
                @endcan
            @endif
        </div>
    </div>
    <div class="panel-body">
        <div class="workflow-metrics">
            @can('sales.private')<div><span>Pembayaran</span><strong>{{ $order->payment_label }}</strong></div>@endcan
            @if($order->type === 'custom')
                @php
                    $slot = App\Models\ScheduleSlot::where('order_id',$order->id)->where('order_version',$order->version)->where('status','confirmed')->first();
                @endphp
                <div><span>Jadwal produksi</span><strong>{{ $slot ? $slot->start_date->format('d/m').'–'.$slot->end_date->format('d/m/Y') : 'Belum dikonfirmasi' }}</strong></div>
                <div><span>Desain versi {{ $order->version }}</span><strong>{{ $order->current_agreement ? 'Bukti tercatat' : 'Menunggu persetujuan' }}</strong></div>
            @endif
            <div><span>Barang keluar</span><strong>{{ $order->lines->sum('delivered') }} / {{ $order->lines->sum('quantity') }} pcs</strong></div>
            <div><span>Penerimaan pelanggan</span><strong>{{ $order->shipments->whereNotNull('waktu_kirim')->whereNull('waktu_diterima')->count() }} belum tuntas</strong></div>
        </div>
    </div>
</section>

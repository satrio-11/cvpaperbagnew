<section class="panel workflow-summary section-gap" aria-label="Kesiapan pesanan"><div class="panel-header"><h2>Kesiapan pesanan</h2></div><div class="panel-body"><div class="workflow-metrics">
@can('sales.private')<div><span>Pembayaran</span><strong>{{ $order->payment_label }}</strong></div>@endcan
@if($order->type === 'custom')
    <div><span>Estimasi produksi</span><strong>{{ $schedule ? $schedule->start_date->format('d/m').'–'.$schedule->end_date->format('d/m/Y') : ($order->requires_schedule ? 'Menunggu konfirmasi Kepala Produksi' : 'Belum dicatat') }}</strong></div>
    <div><span>Desain versi {{ $order->version }}</span><strong>{{ $order->current_agreement ? 'Bukti tercatat' : 'Menunggu persetujuan' }}</strong></div>
@endif
<div><span>Barang keluar</span><strong>{{ $order->lines->sum('delivered') }} / {{ $order->lines->sum('quantity') }} pcs</strong></div>
<div><span>Penerimaan pelanggan</span><strong>{{ $order->shipments->whereNotNull('waktu_kirim')->whereNull('waktu_diterima')->count() }} belum tuntas</strong></div></div>
<div class="heading-actions section-gap">
@if($order->delivery_method === 'pickup' && in_array($order->status, ['confirmed', 'completed'], true) && $order->outstanding === 0)
    @can('sales.fulfillment')
        @foreach($order->pickupAuthorizations as $legacyAuthorization)
            <a class="btn-link" href="{{ route('documents.show',['pickup-legacy',$legacyAuthorization->id]) }}">Arsip {{ $legacyAuthorization->number }}</a>
        @endforeach
        @if($order->pickupAuthorization() || $order->status === 'completed')
            <a class="btn btn-primary" target="_blank" rel="noopener" href="{{ route('documents.show',['pickup',$order->id]) }}">Cetak otorisasi pengambilan</a>
            <a class="btn btn-outline" href="{{ route('documents.show',['pickup',$order->id,'pdf'=>1]) }}">PDF pengambilan</a>
        @elseif($order->canIssuePickupAuthorization())
            @can('sales.manage')
                <form method="post" action="{{ route('orders.action',[$order,'issue-pickup']) }}">
                    <x-token/><button class="btn btn-primary" type="submit">Terbitkan otorisasi pengambilan</button>
                </form>
            @else
                <span class="subtext">Otorisasi pengambilan belum diterbitkan oleh Admin Penjualan.</span>
            @endcan
        @endif
    @endcan
@endif
@if($order->type === 'custom')@can('sales.private')<a class="btn btn-outline" target="_blank" rel="noopener" href="{{ route('documents.show',['agreement',$order->id]) }}">Lembar persetujuan desain v{{ $order->version }}</a><a class="btn btn-outline" href="{{ route('documents.show',['agreement',$order->id,'pdf'=>1]) }}">PDF persetujuan</a>@endcan @endif
</div></div></section>
@if($order->type === 'custom' && ($risk = $events->firstWhere('action', 'Risiko keterlambatan kesiapan bahan')))
    <div class="alert alert-warning section-gap">Kesiapan bahan diperkirakan {{ \Illuminate\Support\Carbon::parse($risk->data['materials'])->format('d/m/Y') }}. Koordinasikan usulan selesai {{ \Illuminate\Support\Carbon::parse($risk->data['end'])->format('d/m/Y') }} sebelum menyampaikan perubahan kepada pelanggan.</div>
@endif
@if($order->type === 'custom' && $order->status === 'draft' && !$order->current_agreement)@can('sales.manage')
<details class="accordion section-gap"><summary>Siapkan gambar untuk lembar persetujuan</summary><form class="accordion-content form-grid" method="post" enctype="multipart/form-data" action="{{ route('orders.design',$order) }}">@csrf<input type="hidden" name="version" value="{{ $order->version }}"><x-field label="Desain untuk disetujui" name="design" type="file" accept=".jpg,.jpeg,.png,.pdf" hint="Gambar JPG/PNG muncul pada lembar persetujuan; PDF menjadi lampiran terpisah. Maks. 10 MB." :required="true"/><button class="btn btn-outline">Simpan desain draf</button></form></details>
@endcan @endif

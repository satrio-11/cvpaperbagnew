
@extends('layouts.app')
@section('title','Detail pesanan')
@section('content')
@can('sales.view')
<a class="back-link" href="{{ route('orders.index') }}"><x-icon name="arrow"/>Kembali ke pesanan</a>
@else
<a class="back-link" href="{{ auth()->user()->can('production.manage') ? route('production.index') : route('warehouse.tasks',['group'=>'out']).'#pengiriman' }}"><x-icon name="arrow"/>Kembali ke pekerjaan</a>
@endcan
<div class="page-heading"><div><div class="detail-title"><h1>{{ $order->number }}</h1><x-badge :value="$order->label"/></div><p>{{ $order->title }} · {{ $order->type==='custom' ? 'Custom' : 'Ready Stock' }} · Versi {{ $order->version }}</p></div>
@can('sales.private')<div class="heading-actions"><a class="btn btn-outline" href="{{ route('documents.show',['quotation',$order->id]) }}" target="_blank"><x-icon name="file"/>Penawaran</a>
@if($order->confirmed_at)<a class="btn btn-primary" href="{{ route('documents.show',['invoice',$order->id]) }}" target="_blank"><x-icon name="print"/>Nota</a>@endif
</div>
@endcan</div>
<div class="detail-layout order-detail"><div class="detail-stack"><section class="form-panel"><dl class="detail-overview">
@can('sales.fulfillment')<div><dt>Pelanggan</dt><dd>{{ $order->customer_name }}</dd></div>
@endcan<div><dt>Target selesai</dt><dd>{{ $order->due_date->translatedFormat('d M Y') }}</dd></div><div><dt>Jumlah</dt><dd>{{ $order->lines->sum('quantity') }} pcs</dd></div><div><dt>Diserahkan</dt><dd>{{ $order->lines->sum('delivered') }} pcs</dd></div>
@can('sales.private')<div><dt>Pembayaran</dt><dd>{{ $order->payment_label }}</dd></div>
@endcan</dl>
@can('sales.fulfillment')<div class="inline-note section-gap"><strong>{{ $order->delivery_method==='pickup' ? 'Diambil pelanggan' : 'Dikirim ke alamat' }}</strong><br>{{ $order->address }}</div>
@endcan</section>
<section class="panel"><div class="panel-header"><h2>Rincian pesanan</h2><span class="tag">{{ strtoupper($order->type==='custom' ? 'CUSTOM' : 'READY STOCK') }}</span></div><div class="table-wrap"><table><thead><tr><th>Produk</th><th>Jumlah</th><th>Alokasi tersisa</th>
@can('sales.private')<th>Harga / pcs</th><th>Subtotal</th>
@endcan</tr></thead><tbody>
@foreach($order->lines as $line)<tr><td><strong>{{ $line->name }}</strong><span class="subtext">{{ $line->item->code }}</span></td><td>{{ $line->quantity }} pcs</td><td>{{ App\Support\Format::qty($line->reservation?->quantity ?? 0) }} pcs</td>
@can('sales.private')<td>{{ App\Support\Format::money($line->unit_price) }}</td><td><strong>{{ App\Support\Format::money($line->quantity * $line->unit_price) }}</strong></td>
@endcan</tr>
@endforeach</tbody></table></div>
@can('sales.private')<div class="panel-body"><div class="summary-row total"><span>Total pesanan</span><strong>{{ App\Support\Format::money($order->total) }}</strong></div><div class="summary-row"><span>Pembayaran bersih</span><strong>{{ App\Support\Format::money($order->paid) }}</strong></div>
@if($order->status !== 'cancelled')<div class="summary-row"><span>Sisa tagihan</span><strong>{{ App\Support\Format::money($order->outstanding) }}</strong></div>@endif
@if($order->overpaid > 0 && $order->status !== 'cancelled')<p class="inline-note">Kelebihan pembayaran {{ App\Support\Format::money($order->overpaid) }}.</p>
@endif</div>
@endcan</section>
@if($order->type==='custom' && auth()->user()->canAny(['sales.private','production.manage']))<section class="form-panel"><div class="form-section-heading"><span class="stat-icon tone-purple"><x-icon name="bag"/></span><div><h2>Spesifikasi & kesepakatan</h2><p>Versi {{ $order->version }} · {{ $order->current_agreement ? 'Disepakati pelanggan' : 'Menunggu kesepakatan pelanggan' }}</p></div></div><dl class="spec-grid">
@foreach(['material'=>'Bahan','grammage'=>'Gramatur (gsm)','dimensions'=>'Ukuran','print'=>'Cetakan','handle'=>'Tali','finishing'=>'Finishing'] as $k=>$label)<div><dt>{{ $label }}</dt><dd>{{ $order->specification[$k] ?? '—' }}</dd></div>
@endforeach</dl>
@foreach($order->agreements->sortByDesc('version') as $agreement)<div class="inline-note section-gap">Versi {{ $agreement->version }} disepakati pada {{ $agreement->agreed_at->format('d/m/Y H:i') }}.
@can('sales.private')
<p>{{ $agreement->contact }} · {{ $agreement->channel }}</p>
@endcan
<div class="heading-actions" style="margin-top:10px"><a class="btn-link" href="{{ route('attachments.show',['design',$agreement->id]) }}"><x-icon name="download"/>Desain final v{{ $agreement->version }}</a>
@can('sales.private')<a class="btn-link" href="{{ route('attachments.show',['proof',$agreement->id]) }}">Bukti kesepakatan</a>
@endcan</div></div>
@endforeach</section>
<section class="panel"><div class="panel-header"><h2>Progres produksi</h2><x-icon name="link"/></div><div class="panel-body">
@php($hasWork=false)
@foreach($order->lines as $line)
@foreach($line->productionRequest?->workOrders ?? [] as $work)
@php($hasWork=true)
<div class="chart-work-item"><div>
@can('work.read', $work)
<a class="document-link" href="{{ route('production.show',$work) }}">{{ $work->number }}</a>
@else
<strong>{{ $work->number }}</strong>
@endcan
<x-badge :value="$work->label"/></div><p class="subtext">Target {{ $work->quantity }} · Lolos final {{ $work->final_passed }} · Diterima Gudang {{ $work->received }} pcs</p><div class="progress-track"><div class="progress-fill" style="width:{{ min(100,$work->received/$work->quantity*100) }}%"></div></div></div>
@endforeach
@endforeach 
@if(!$hasWork)<p class="muted"><small>{{ $order->status==='draft' ? 'Kebutuhan produksi muncul setelah kesepakatan dan DP memenuhi syarat pengesahan.' : 'Kepala Produksi belum menerbitkan SPK untuk kebutuhan ini.' }}</small></p>
@endif</div></section>
@endif
@can('sales.private')<section class="panel"><div class="panel-header"><h2>Riwayat pembayaran</h2></div><div class="panel-body">
@forelse($order->payments as $payment)<div style="padding:16px 0;border-bottom:1px solid #eef1f4"><div class="work-card-top"><div><strong style="font-size:13px">{{ $payment->kind==='refund' ? '− ' : '+ ' }}{{ App\Support\Format::money($payment->amount) }}</strong><p class="subtext">{{ $payment->method==='cash' ? 'Tunai' : 'Transfer' }} · {{ $payment->reference }} · {{ $payment->created_at->format('d/m/Y H:i') }}</p><p class="subtext">Pencatat: {{ $payment->creator->name }}</p></div><x-badge :value="$payment->status_label"/></div><p class="subtext">{{ $payment->notes }}</p>
@if($payment->proof_path)<a class="btn-link" style="margin-top:10px" href="{{ route('attachments.show',['payment',$payment->id]) }}"><x-icon name="download"/>Bukti pembayaran</a>
@endif 
@if($payment->status==='pending')
<a class="btn-link" href="{{ route('payments.index',['q'=>$order->number,'status'=>'pending']) }}#pembayaran-{{ $payment->id }}">Tinjau bukti pembayaran</a>
@elseif($payment->verifier)
<p class="subtext">{{ $payment->status === 'rejected' ? 'Ditolak oleh' : 'Dikonfirmasi oleh' }} {{ $payment->verifier->name }} · {{ $payment->verified_at?->format('d/m/Y H:i') }}</p>
@if($payment->decision_note)<p class="inline-note section-gap">{{ $payment->decision_note }}</p>@endif
@endif
</div>
@empty<p class="muted"><small>Belum ada pembayaran. Catat penerimaan nyata melalui panel pembayaran.</small></p>
@endforelse</div></section>
@endcan
@can('sales.fulfillment')<section class="panel" id="retur-pelanggan"><div class="panel-header"><h2>Penyerahan & retur</h2></div><div class="panel-body">
@forelse($order->shipments as $shipment)<div class="inline-note" style="margin-bottom:15px"><div class="work-card-top"><div><strong>{{ $shipment->number }}</strong><p>{{ $shipment->created_at->format('d/m/Y H:i') }} · Penerima {{ $shipment->recipient }} · {{ $shipment->reference }}</p></div><a class="btn-link" href="{{ route('documents.show',['delivery',$shipment->id]) }}" target="_blank"><x-icon name="print"/>Surat jalan</a></div>
@foreach($shipment->lines as $sl)<p>{{ $sl->orderLine->name }}: {{ $sl->quantity }} pcs · Retur {{ $sl->returned }} pcs</p>
@can('warehouse.execute')
@if($sl->returned < $sl->quantity)<details class="accordion section-gap"><summary>Catat retur & pemeriksaan</summary><form class="accordion-content compact-form" method="post" action="{{ route('warehouse.customer-return',$sl) }}" data-confirm="Konfirmasi penerimaan fisik dan pemeriksaan retur ini?"><x-token/><x-field label="Jumlah retur" name="quantity" type="number" min="1" :max="$sl->quantity - $sl->returned" :required="true"/><x-field label="Lolos pemeriksaan" name="accepted" type="number" min="0" value="0" :required="true"/><div class="full-width"><x-field label="Alasan & hasil pemeriksaan" name="reason" :required="true"/></div><button class="btn btn-primary full-width">Simpan retur</button></form></details>
@endif
@endcan
@endforeach</div>
@empty<p class="muted"><small>Belum ada pengeluaran barang untuk pesanan ini.</small></p>
@endforelse</div></section>
@endcan
@canany(['sales.private','production.manage'])
@include('sales.revisions')
@endcan
@can('sales.private')
<section class="panel"><div class="panel-header"><h2>Jejak transaksi</h2><span class="tag">PENGGUNA & WAKTU TERCATAT</span></div><div class="panel-body"><x-timeline :events="$events"/></div></section>
@endcan
</div>
<aside class="detail-stack">
@can('sales.manage')
@if($order->status==='draft')
<section class="action-panel" id="pengesahan">
    <h3>{{ $order->type==='custom' && !$order->current_agreement ? 'Catat kesepakatan pelanggan' : $order->label }}</h3>
    @if($order->type==='custom')
        <p>DP minimum {{ App\Support\Format::money($order->confirmation_amount) }} ({{ $order->deposit_percent }}%).</p>
    @elseif($order->can_confirm)
        <p>Pembayaran sudah lunas dan stok cukup. Sahkan agar pesanan muncul di Barang keluar Gudang.</p>
    @elseif($order->label === 'Menunggu stok')
        @foreach($order->lines->filter(fn ($line) => $line->item->available < $line->quantity) as $line)
            <p>{{ $line->name }} · {{ App\Support\Format::qty($line->item->available) }} pcs tersedia dari {{ $line->quantity }} pcs dibutuhkan.</p>
        @endforeach
        <p>Sesuaikan jumlah sesuai kesepakatan pelanggan atau catat pilihan menunggu restock.</p>
    @elseif($order->label === 'Menunggu konfirmasi pembayaran')
        <p>Sisa tagihan {{ App\Support\Format::money($order->outstanding) }}. Periksa bukti dan konfirmasi setelah dana diterima.</p>
        <a class="btn btn-outline" href="{{ route('payments.index',['q'=>$order->number,'status'=>'pending']) }}">Tinjau bukti pembayaran</a>
    @else
        <p>Sisa tagihan {{ App\Support\Format::money($order->outstanding) }}. Setelah dana diterima, pilih Catat pembayaran &amp; sahkan.</p>
        <a class="btn btn-outline" href="#catat-pembayaran">Buka form pembayaran</a>
    @endif
    @if($order->can_confirm)
        <form method="post" action="{{ route('orders.action',[$order,'confirm']) }}" data-confirm="{{ $order->type === 'ready' ? 'Sahkan pesanan, alokasikan stok, dan teruskan ke Barang keluar?' : 'Sahkan pesanan dan teruskan kebutuhan ke Produksi?' }}">
            <x-token/><button class="btn btn-primary">Sahkan pesanan <x-icon name="arrow"/></button>
        </form>
    @endif
</section>
@elseif($order->type === 'ready' && $order->status === 'confirmed')
    <section class="action-panel"><h3>{{ $order->label }}</h3><p>Pesanan sudah tercantum di Barang keluar Gudang. Gunakan nomor {{ $order->number }} untuk mencarinya.</p></section>
@endif
@if($order->type==='custom' && $order->status==='draft' && !$order->current_agreement)<details class="accordion" open><summary>Kesepakatan pelanggan</summary><form class="accordion-content" method="post" enctype="multipart/form-data" action="{{ route('orders.action',[$order,'agreement']) }}"><x-token/><x-field label="Kanal kesepakatan" name="channel"><select name="channel"><option>WhatsApp</option><option>Email</option><option>Tatap muka</option></select></x-field><x-field label="Nama pihak yang menyepakati" name="contact" :value="$order->customer_name" :required="true"/><x-field label="Waktu persetujuan" name="agreed_at" type="datetime-local" :value="now()->format('Y-m-d\TH:i')" :required="true"/><x-field label="Bukti kesepakatan lengkap" name="proof" type="file" accept=".jpg,.jpeg,.png,.pdf" :required="true" hint="Sertakan desain final, spesifikasi, jumlah, harga, dan tenggat. Jika hanya mengunggah satu berkas, Produksi menggunakan berkas ini sebagai acuan desain. Maks. 5 MB."/><x-field label="Desain terpisah (opsional)" name="design" type="file" accept=".jpg,.jpeg,.png,.pdf" hint="Gunakan ini bila Produksi perlu berkas desain tersendiri. Maks. 10 MB."/><button class="btn btn-primary btn-block">Simpan kesepakatan v{{ $order->version }}</button></form></details>
@endif
@if($order->status !== 'cancelled') @include('sales.payment-form', ['kind'=>'receipt']) @endif
@include('sales.stock-options')
@if($order->paid > 0) @include('sales.payment-form', ['kind'=>'refund']) @endif
@if($order->type==='custom' && in_array($order->status,['draft','confirmed']))<details class="accordion"><summary>Revisi desain, spesifikasi & kesepakatan</summary><form class="accordion-content" method="post" action="{{ route('orders.action',[$order,$order->status==='draft' ? 'revise' : 'request-revision']) }}"><x-token/>
@foreach(['material'=>'Bahan','grammage'=>'Gramatur (gsm)','dimensions'=>'Ukuran','print'=>'Cetakan','handle'=>'Tali','finishing'=>'Finishing'] as $k=>$label)<x-field :label="$label" name="specification[{{ $k }}]" :value="$order->specification[$k] ?? ''" :required="true"/>
@endforeach<x-field label="Jumlah baru (pcs)" name="quantity" type="number" min="1" :value="$order->lines->sum('quantity')" :required="true"/><x-field label="Harga / pcs (Rp)" name="unit_price" type="number" min="1" :value="$order->lines->first()->unit_price" :required="true"/><x-field label="Target baru" name="due_date" type="date" :value="$order->due_date->toDateString()" :required="true"/><x-field label="Ringkasan perubahan" name="reason" type="textarea" :required="true"/><p class="inline-note" style="margin-bottom:15px">Versi baru memerlukan kesepakatan ulang. Jika pesanan sudah berjalan, Kepala Produksi menilai dampak pekerjaan dan bahan sebelum revisi diterima. Bukti lama tetap tersimpan.</p><button class="btn btn-primary btn-block">Simpan versi baru</button></form></details>
@endif
@if(in_array($order->status,['draft','confirmed']))<details class="accordion"><summary>Batalkan pesanan</summary><form class="accordion-content" method="post" action="{{ route('orders.action',[$order,'cancel']) }}" data-confirm="Batalkan pesanan dan lepaskan alokasi? Pembayaran tetap tercatat dan perlu diselesaikan melalui refund."><x-token/><x-field label="Alasan pembatalan" name="reason" type="textarea" :required="true"/><button class="btn btn-danger btn-block">Batalkan pesanan</button></form></details>
@endif 
@endcan
@can('warehouse.execute')
@if($order->status==='confirmed')<section class="action-panel" id="pengiriman"><span class="eyebrow">PEMENUHAN GUDANG</span><h3>{{ $order->outstanding > 0 ? 'Menunggu pelunasan' : ($order->available_to_ship > 0 ? 'Lunas dan siap diserahkan' : 'Menunggu alokasi barang') }}</h3><p>{{ $order->outstanding > 0 ? 'Pelunasan belum selesai. Koordinasikan dengan Penjualan sebelum pengeluaran.' : ($order->available_to_ship > 0 ? 'Periksa jumlah fisik dan penerima.' : 'Barang dapat diserahkan setelah dialokasikan ke pesanan.') }}</p></section>
@if($order->outstanding===0 && $order->available_to_ship>0)<details class="accordion" open><summary>Konfirmasi penyerahan</summary><form class="accordion-content" method="post" action="{{ route('warehouse.ship',$order) }}" data-confirm="Konfirmasi barang benar-benar diserahkan? Stok fisik dan alokasi akan berkurang."><x-token/>
@foreach($order->lines as $i=>$line)<input type="hidden" name="lines[{{ $i }}][line_id]" value="{{ $line->id }}"><x-field :label="$line->name.' (pcs)'" name="lines[{{ $i }}][quantity]" type="number" min="0" :max="min($line->quantity-$line->delivered,$line->reservation?->quantity ?? 0)" :value="min($line->quantity-$line->delivered,$line->reservation?->quantity ?? 0)" :required="true"/>
@endforeach<x-field label="Nama penerima" name="recipient" :required="true"/><x-field label="Resi / referensi serah terima" name="reference"/><x-field label="Catatan penyerahan" name="notes" type="textarea"/><button class="btn btn-primary btn-block">Konfirmasi barang keluar</button></form></details>
@endif
@endif
@endcan
@if($order->notes && auth()->user()->can('sales.private'))<section class="form-panel"><h3>Catatan pesanan</h3><p class="muted section-gap"><small>{{ $order->notes }}</small></p></section>
@endif
</aside></div>
@endsection

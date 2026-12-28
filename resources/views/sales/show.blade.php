@extends('layouts.app')
@section('title','Detail pesanan')
@section('content')
@can('sales.view')
    <a class="back-link" href="{{ route('orders.index',Illuminate\Support\Arr::only((array) request('list'),['type','q','status','sort','penerimaan','page'])) }}"><x-icon name="arrow"/>Kembali ke pesanan</a>
@else
    <a class="back-link" href="{{ auth()->user()->can('production.manage') ? route('production.index') : route('warehouse.tasks',['group'=>'out'] + Illuminate\Support\Arr::only((array) request('list'),['q'])).'#pengiriman' }}"><x-icon name="arrow"/>Kembali ke pekerjaan</a>
@endcan

<div class="page-heading">
    <div>
        <div class="detail-title">
            <h1>{{ $order->number }}</h1>
            <x-badge :value="$order->label"/>
        </div>
        <p>{{ $order->title }} · {{ $order->type==='custom' ? 'Custom' : 'Ready Stock' }} · Versi {{ $order->version }}</p>
    </div>
    @can('sales.private')
        <div class="heading-actions">
            <a class="btn btn-outline" href="{{ route('documents.show',['quotation',$order->id]) }}" target="_blank"><x-icon name="file"/>Penawaran</a>
            @if($order->confirmed_at)<a class="btn btn-primary" href="{{ route('documents.show',['invoice',$order->id]) }}" target="_blank"><x-icon name="print"/>Nota</a>@endif
        </div>
    @endcan
</div>

{{-- Guided Next-Action Bar & Aksi Cepat Pesanan --}}
@can('sales.manage')
    <section class="next-action-bar {{ $order->can_confirm ? 'is-complete' : ($order->status === 'revision' ? 'is-warning' : 'is-ready') }} section-gap" id="pengesahan" aria-label="Tindakan utama pesanan">
        <div class="next-action-copy">
            <span class="stat-icon {{ $order->can_confirm ? 'tone-green' : ($order->status === 'revision' ? 'tone-red' : 'tone-blue') }}"><x-icon name="bag"/></span>
            <div>
                <strong>
                    @if($order->status === 'draft')
                        {{ $order->type==='custom' && !$order->current_agreement ? 'Catat kesepakatan pelanggan v'.$order->version : $order->label }}
                    @elseif($order->status === 'revision')
                        Pesanan Custom sedang ditinjau revisi oleh Kepala Produksi
                    @elseif($order->status === 'confirmed' && $order->shipments->contains(fn ($s) => $s->awaiting_receipt))
                        Ada pengiriman menunggu konfirmasi penerimaan pelanggan
                    @else
                        {{ $order->label }}
                    @endif
                </strong>
                <p>
                    @if($order->status === 'draft')
                        @if($order->type==='custom')
                            DP minimum {{ App\Support\Format::money($order->confirmation_amount) }} ({{ $order->deposit_percent }}%). Sahkan pesanan setelah kesepakatan v{{ $order->version }} dan DP terpenuhi.
                        @elseif($order->can_confirm)
                            Pembayaran sudah lunas dan stok cukup. Sahkan agar pesanan muncul di Barang keluar Gudang.
                        @elseif($order->label === 'Menunggu stok')
                            Stok belum mencukupi kebutuhan penuh. Sesuaikan jumlah atau catat pilihan menunggu restock.
                        @elseif($order->label === 'Menunggu konfirmasi pembayaran')
                            Sisa tagihan {{ App\Support\Format::money($order->outstanding) }}. Periksa dan konfirmasi bukti pembayaran pada Riwayat pembayaran.
                        @else
                            Sisa tagihan {{ App\Support\Format::money($order->outstanding) }}. Setelah dana diterima, gunakan Catat pembayaran &amp; sahkan.
                        @endif
                    @elseif($order->type === 'ready' && $order->status === 'confirmed')
                        Pesanan tercantum di Barang keluar Gudang untuk penyerahan fisik.
                    @else
                        Pantau progres lintas divisi pada stepper pelacakan pesanan di bawah.
                    @endif
                </p>
            </div>
        </div>
        <div class="next-action-buttons">
            @if($order->status === 'draft' && $order->can_confirm)
                <form method="post" action="{{ route('orders.action',[$order,'confirm']) }}" data-confirm="{{ $order->type === 'ready' ? 'Sahkan pesanan, alokasikan stok, dan teruskan ke Barang keluar?' : 'Sahkan pesanan dan teruskan kebutuhan ke Produksi?' }}">
                    <x-token/><button class="btn btn-primary">Sahkan pesanan <x-icon name="arrow"/></button>
                </form>
            @endif
            @if($order->status !== 'cancelled')
                @include('sales.payment-form', ['kind'=>'receipt'])
            @endif
            @if($order->type === 'custom' && $order->status === 'draft' && !$order->current_agreement)
                <button type="button" class="btn btn-outline btn-sm" data-dialog-open="dialog-draft-design">Unggah desain draf</button>
                <button type="button" class="btn btn-primary btn-sm" data-dialog-open="kesepakatan-pelanggan">Catat kesepakatan v{{ $order->version }}</button>
            @endif
            @if(in_array($order->status,['draft','confirmed'],true) && $order->shipments->isEmpty())
                <button type="button" class="btn btn-outline btn-sm" data-dialog-open="dialog-revise-shipping">Revisi pengiriman</button>
            @endif
            @include('sales.stock-options')
            @if($order->type==='custom' && in_array($order->status,['draft','confirmed']))
                <button type="button" class="btn btn-outline btn-sm" data-dialog-open="dialog-revise-custom">Revisi desain &amp; spesifikasi</button>
            @endif
            @if($order->paid > 0)
                @include('sales.payment-form', ['kind'=>'refund'])
            @endif
            @if(in_array($order->status,['draft','confirmed']) && $order->shipments->isEmpty())
                <button type="button" class="btn btn-danger btn-sm" data-dialog-open="batalkan-pesanan" aria-haspopup="dialog">Batalkan pesanan</button>
            @endif
        </div>
    </section>
@endcan

@can('warehouse.execute')
    @if($order->status === 'confirmed')
        <section class="next-action-bar {{ $order->outstanding === 0 && $order->available_to_ship > 0 ? 'is-complete' : 'is-waiting' }} section-gap" id="pengiriman">
            <div class="next-action-copy">
                <span class="stat-icon {{ $order->outstanding === 0 && $order->available_to_ship > 0 ? 'tone-green' : 'tone-yellow' }}"><x-icon name="truck"/></span>
                <div>
                    <strong>
                        @if($order->outstanding === 0 && $order->available_to_ship > 0)
                            {{ $order->delivery_method === 'pickup' ? 'Siap diserahkan di Gudang' : 'Siap dikirim & terbitkan Surat Jalan' }} ({{ $order->available_to_ship }} pcs tersedia)
                        @elseif($order->outstanding > 0)
                            Pelunasan belum selesai. Koordinasikan dengan Penjualan sebelum pengeluaran.
                        @else
                            {{ $order->label }}
                        @endif
                    </strong>
                    <p>
                        @if($order->outstanding === 0 && $order->available_to_ship > 0)
                            Periksa jumlah fisik, isi data penerima, cetak Surat Jalan, dan bubuhkan tanda tangan petugas Gudang melalui modal penyerahan.
                        @elseif($order->outstanding > 0)
                            Koordinasikan pelunasan dengan Penjualan sebelum barang dikeluarkan.
                        @elseif($order->shipments->contains(fn ($s) => $s->awaiting_receipt))
                            Penjualan akan mencatat konfirmasi penerimaan pelanggan.
                        @else
                            Menunggu alokasi barang jadi atau konfirmasi pengiriman.
                        @endif
                    </p>
                </div>
            </div>
            @if($order->outstanding === 0 && $order->available_to_ship > 0)
                <div class="next-action-buttons">
                    <button type="button" class="btn btn-primary" data-dialog-open="dialog-warehouse-ship">
                        {{ $order->delivery_method === 'pickup' ? 'Konfirmasi Penyerahan Gudang' : 'Catat Pengiriman & Surat Jalan' }}
                    </button>
                </div>
            @endif
        </section>
    @endif
@endcan

@include('sales.workflow-summary')
@include('sales.order-tracking')

@php
    $orderDueAlert = App\Support\DeadlineAlert::forDate($order->due_date, in_array($order->status, ['completed', 'cancelled'], true));
@endphp

<div class="detail-layout order-detail section-gap">
    {{-- Kartu Ringkasan Pesanan + Alamat Pengiriman --}}
    <section class="form-panel">
        <dl class="detail-overview">
            @can('sales.fulfillment')<div><dt>Pelanggan</dt><dd>{{ $order->customer_name }}</dd></div>@endcan
            <div><dt>Target selesai</dt><dd>{{ $order->due_date->translatedFormat('d M Y') }}@if($orderDueAlert) <x-badge :value="$orderDueAlert['text']" :tone="$orderDueAlert['tone']"/>@endif</dd></div>
            <div><dt>Jumlah dipesan</dt><dd>{{ $order->lines->sum('quantity') }} pcs</dd></div>
            <div><dt>Diserahkan</dt><dd>{{ $order->lines->sum('delivered') }} pcs</dd></div>
            @can('sales.private')<div><dt>Pembayaran</dt><dd>{{ $order->payment_label }}</dd></div>@endcan
        </dl>
        @can('sales.fulfillment')
            <div class="inline-note section-gap"><strong>{{ $order->delivery_label }}</strong> · {{ $order->address ?: 'Alamat ambil di pabrik' }}</div>
        @endcan
        @if($order->notes && auth()->user()->can('sales.private'))
            <p class="subtext section-gap">Catatan pesanan: {{ $order->notes }}</p>
        @endif
    </section>

    {{-- Tabel Rincian Pesanan Lebar Penuh --}}
    <section class="panel">
        <div class="panel-header">
            <h2>Rincian pesanan</h2>
            <span class="tag">{{ strtoupper($order->type==='custom' ? 'CUSTOM' : 'READY STOCK') }}</span>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Produk</th>
                        <th>Jumlah</th>
                        <th>Alokasi tersisa</th>
                        @can('sales.private')
                            <th>Harga / pcs</th>
                            <th>Subtotal</th>
                        @endcan
                    </tr>
                </thead>
                <tbody>
                @foreach($order->lines as $line)
                    <tr>
                        <td><strong>{{ $line->name }}</strong><span class="subtext">{{ $line->item->code }}</span></td>
                        <td>{{ $line->quantity }} pcs</td>
                        <td>{{ App\Support\Format::qty($line->reservation?->quantity ?? 0) }} pcs</td>
                        @can('sales.private')
                            <td>{{ App\Support\Format::money($line->unit_price) }}</td>
                            <td><strong>{{ App\Support\Format::money($line->quantity * $line->unit_price) }}</strong></td>
                        @endcan
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @can('sales.private')
            <div class="panel-body">
                @if($order->referenceProduct)
                    <div class="summary-row"><span>Produk katalog acuan</span><strong>{{ $order->referenceProduct->name }}</strong></div>
                @endif
                <div class="summary-row"><span>Subtotal produk</span><strong>{{ App\Support\Format::money($order->subtotal_produk) }}</strong></div>
                <div class="summary-row"><span>Ongkos kirim</span><strong>{{ App\Support\Format::money($order->ongkos_kirim) }}</strong></div>
                @if($order->shipping_payment_label)<p class="subtext">{{ $order->shipping_payment_label }}</p>@endif
                <div class="summary-row total"><span>Total tagihan</span><strong>{{ App\Support\Format::money($order->total) }}</strong></div>
                @if($order->type === 'custom')<div class="summary-row"><span>DP minimum dari subtotal produk</span><strong>{{ App\Support\Format::money($order->confirmation_amount) }}</strong></div>@endif
                <div class="summary-row"><span>Pembayaran bersih</span><strong>{{ App\Support\Format::money($order->paid) }}</strong></div>
                @if($order->status !== 'cancelled')<div class="summary-row"><span>Sisa tagihan</span><strong>{{ App\Support\Format::money($order->outstanding) }}</strong></div>@endif
                @if($order->overpaid > 0 && $order->status !== 'cancelled')<p class="inline-note">Kelebihan pembayaran {{ App\Support\Format::money($order->overpaid) }}.</p>@endif
            </div>
        @endcan
    </section>

    {{-- Custom Specs + Progres Produksi (2 kolom seimbang jika Custom) --}}
    @if($order->type==='custom' && auth()->user()->canAny(['sales.private','production.manage']))
        <div class="balanced-pair">
            <section class="form-panel">
                <div class="form-section-heading">
                    <span class="stat-icon tone-purple"><x-icon name="bag"/></span>
                    <div>
                        <h2>Spesifikasi &amp; kesepakatan</h2>
                        <p>Versi {{ $order->version }} · {{ $order->current_agreement ? 'Disepakati pelanggan' : 'Menunggu kesepakatan pelanggan' }}</p>
                    </div>
                </div>
                <dl class="spec-grid">
                    @foreach(['material'=>'Bahan','grammage'=>'Gramatur (gsm)','dimensions'=>'Ukuran','print'=>'Cetakan','handle'=>'Tali','finishing'=>'Finishing'] as $k=>$label)
                        <div><dt>{{ $label }}</dt><dd>{{ $order->specification[$k] ?? '—' }}</dd></div>
                    @endforeach
                </dl>
                @foreach($order->agreements->sortByDesc('version') as $agreement)
                    <div class="inline-note section-gap">
                        Versi {{ $agreement->version }} disepakati pada {{ $agreement->agreed_at->format('d/m/Y H:i') }}.
                        @can('sales.private')<p>{{ $agreement->contact }} · {{ $agreement->channel }}</p>@endcan
                        <div class="heading-actions" style="margin-top:8px">
                            <a class="btn-link" href="{{ route('attachments.show',['design',$agreement->id,'preview'=>1]) }}" target="_blank" rel="noopener">Pratinjau desain v{{ $agreement->version }}</a>
                            <a class="btn-link" href="{{ route('attachments.show',['design',$agreement->id]) }}"><x-icon name="download"/>Unduh desain</a>
                            @can('sales.private')<a class="btn-link" href="{{ route('attachments.show',['proof',$agreement->id]) }}">Bukti kesepakatan</a>@endcan
                        </div>
                    </div>
                @endforeach
            </section>

            <section class="panel">
                <div class="panel-header"><h2>Progres produksi</h2><x-icon name="link"/></div>
                <div class="panel-body">
                    @php $hasWork = false; @endphp
                    @foreach($order->lines as $line)
                        @foreach($line->productionRequest?->workOrders ?? [] as $work)
                            @php $hasWork = true; @endphp
                            <div class="chart-work-item">
                                <div>
                                    @can('work.read', $work)
                                        <a class="document-link" href="{{ route('production.show',$work) }}">{{ $work->number }}</a>
                                    @else
                                        <strong>{{ $work->number }}</strong>
                                    @endcan
                                    <x-badge :value="$work->label"/>
                                </div>
                                <p class="subtext">Target {{ $work->quantity }} · Lolos final {{ $work->final_passed }} · Diterima Gudang {{ $work->received }} pcs</p>
                                <div class="progress-track"><div class="progress-fill" style="width:{{ min(100,$work->received/$work->quantity*100) }}%"></div></div>
                            </div>
                        @endforeach
                    @endforeach
                    @if(!$hasWork)
                        <p class="muted"><small>{{ $order->status==='draft' ? 'Kebutuhan produksi muncul setelah kesepakatan dan DP memenuhi syarat pengesahan.' : 'Kepala Produksi belum menerbitkan SPK untuk kebutuhan ini.' }}</small></p>
                    @endif
                </div>
            </section>
        </div>
    @endif

    {{-- Riwayat Pembayaran --}}
    @can('sales.private')
        <section class="panel" id="riwayat-pembayaran">
            <div class="panel-header"><h2>Riwayat pembayaran</h2></div>
            <div class="panel-body">
                @forelse($order->payments as $payment)
                    <div class="payment-history-row">
                        <div class="work-card-top">
                            <div>
                                <strong>{{ $payment->kind==='refund' ? '− ' : '+ ' }}{{ App\Support\Format::money($payment->amount) }}</strong>
                                <p class="subtext">{{ $payment->method==='cash' ? 'Tunai' : 'Transfer' }} · {{ $payment->reference }} · {{ $payment->created_at->format('d/m/Y H:i') }}</p>
                                <p class="subtext">Pencatat: {{ $payment->creator->name }}</p>
                            </div>
                            <x-badge :value="$payment->status_label"/>
                        </div>
                        <p class="subtext">{{ $payment->notes }}</p>
                        <div class="heading-actions section-gap">
                            @if($payment->proof_path)<a class="btn-link" href="{{ route('attachments.show',['payment',$payment->id]) }}"><x-icon name="download"/>Bukti pembayaran</a>@endif
                            @if($payment->status==='pending')
                                @can('payments.verify')
                                    <button type="button" class="btn btn-primary btn-sm" data-dialog-open="verify-payment-{{ $payment->id }}">Tinjau bukti sementara</button>
                                    <x-dialog :id="'verify-payment-'.$payment->id" title="Tinjau bukti pembayaran sementara">
                                        <form class="form-stack" method="post" action="{{ route('payments.verify',$payment) }}">
                                            <x-token/>
                                            <input type="hidden" name="_dialog" value="verify-payment-{{ $payment->id }}">
                                            <x-field label="Catatan keputusan (wajib untuk penolakan)" name="note" type="textarea" :input-id="'note-order-'.$payment->id" :dialog="'verify-payment-'.$payment->id"/>
                                            <x-dialog-actions>
                                                <button class="btn btn-danger btn-sm" name="decision" value="reject">Tolak bukti</button>
                                                <button class="btn btn-primary btn-sm" name="decision" value="accept">{{ $payment->kind === 'refund' ? 'Konfirmasi refund aktual' : 'Konfirmasi dana diterima' }}</button>
                                            </x-dialog-actions>
                                        </form>
                                    </x-dialog>
                                @else
                                    <span class="subtext">Menunggu konfirmasi Admin Penjualan.</span>
                                @endcan
                            @endif
                        </div>
                        @if($payment->status!=='pending' && $payment->verifier)
                            <p class="subtext">{{ $payment->status === 'rejected' ? 'Ditolak oleh' : 'Dikonfirmasi oleh' }} {{ $payment->verifier->name }} · {{ $payment->verified_at?->format('d/m/Y H:i') }}</p>
                            @if($payment->decision_note)<p class="inline-note section-gap">{{ $payment->decision_note }}</p>@endif
                        @endif
                    </div>
                @empty
                    <p class="muted"><small>Belum ada pembayaran. Catat penerimaan nyata melalui tombol Catat pembayaran di atas.</small></p>
                @endforelse
            </div>
        </section>
    @endcan

    {{-- Penyerahan & Retur --}}
    @can('sales.fulfillment')
        <section class="panel" id="retur-pelanggan">
            <div class="panel-header"><h2>Penyerahan &amp; retur</h2></div>
            <div class="panel-body">
                @forelse($order->shipments as $shipment)
                    <div class="inline-note" style="margin-bottom:15px">
                        <div class="work-card-top">
                            <div>
                                <strong>{{ $shipment->number }}</strong>
                                <p>{{ ($shipment->waktu_kirim ?? $shipment->created_at)->format('d/m/Y H:i') }} · Penerima tujuan {{ $shipment->recipient }}</p>
                                @if($shipment->nama_ekspedisi || $shipment->reference)<p>{{ $shipment->nama_ekspedisi }} {{ $shipment->reference }}</p>@endif
                                @if($shipment->nama_kurir)<p>Kurir perusahaan: {{ $shipment->nama_kurir }}</p>@endif
                                @if($shipment->waktu_diterima)<p>Diterima {{ $shipment->diterima_oleh }} · {{ $shipment->waktu_diterima->format($shipment->dikonfirmasi_pada ? 'd/m/Y' : 'd/m/Y H:i') }}</p>@endif
                            </div>
                            <div class="heading-actions">
                                <x-badge :value="$shipment->label"/>
                                <a class="btn-link" href="{{ route('documents.show',['delivery',$shipment->id]) }}" target="_blank"><x-icon name="print"/>Surat jalan</a>
                            </div>
                        </div>
                        @if($shipment->bukti_keluar_path || $shipment->ttd_gudang_path)
                            <div class="heading-actions">
                                @if($shipment->ttd_gudang_path)<a class="btn-link" href="{{ route('attachments.show',['shipment-dispatch-sig',$shipment->id,'preview'=>1]) }}" target="_blank" rel="noopener"><x-icon name="link"/>Tanda tangan Gudang</a>@endif
                                @if($shipment->bukti_keluar_path)<a class="btn-link" href="{{ route('warehouse.ship.proof',$shipment) }}"><x-icon name="download"/>Unduh bukti serah terima Gudang</a>@endif
                            </div>
                        @endif
                        @can($order->delivery_method === 'pickup' ? 'warehouse.execute' : 'sales.manage')
                            @if($shipment->awaiting_receipt)
                                <button type="button" class="btn btn-primary btn-sm section-gap" data-dialog-open="terima-{{ $shipment->id }}" aria-haspopup="dialog">Konfirmasi penerimaan</button>
                                @include('sales.receipt-dialog')
                            @elseif($shipment->sumber_konfirmasi)
                                <p>{{ App\Models\Shipment::CONFIRMATION_SOURCES[$shipment->sumber_konfirmasi] }} @if($shipment->catatan_penerimaan) · {{ $shipment->catatan_penerimaan }} @endif</p>
                                @if($shipment->ttd_penerima_path || $shipment->bukti_penerimaan_path)
                                    <div class="heading-actions">
                                        @if($shipment->ttd_penerima_path)<a class="btn-link" href="{{ route('attachments.show',['shipment-receipt-sig',$shipment->id,'preview'=>1]) }}" target="_blank" rel="noopener"><x-icon name="link"/>Tanda tangan penerima</a>@endif
                                        @if($shipment->bukti_penerimaan_path)<a class="btn-link" href="{{ route('shipments.proof',$shipment) }}"><x-icon name="download"/>{{ $order->delivery_method === 'delivery' ? 'Unduh surat jalan bertanda tangan' : 'Unduh bukti penerimaan' }}</a>@endif
                                    </div>
                                @endif
                            @endif
                        @endcan
                        @foreach($shipment->lines as $sl)
                            <div class="heading-actions" style="margin-top:6px">
                                <span>{{ $sl->orderLine->name }}: {{ $sl->quantity }} pcs · Retur {{ $sl->returned }} pcs</span>
                                @can('warehouse.execute')
                                    @if(! $shipment->awaiting_receipt && $sl->returned < $sl->quantity)
                                        <button type="button" class="btn btn-outline btn-sm" data-dialog-open="retur-dialog-{{ $sl->id }}">Catat retur &amp; pemeriksaan</button>
                                        <x-dialog :id="'retur-dialog-'.$sl->id" :title="'Retur & Pemeriksaan · '.$sl->orderLine->name">
                                            <form class="form-stack" method="post" action="{{ route('warehouse.customer-return',$sl) }}" data-confirm="Konfirmasi penerimaan fisik dan pemeriksaan retur ini?">
                                                <x-token/>
                                                <input type="hidden" name="_dialog" value="retur-dialog-{{ $sl->id }}">
                                                <div class="form-grid">
                                                    <x-field label="Jumlah retur" name="quantity" type="number" min="1" :max="$sl->quantity - $sl->returned" :dialog="'retur-dialog-'.$sl->id" :required="true"/>
                                                    <x-field label="Lolos pemeriksaan" name="accepted" type="number" min="0" value="0" :dialog="'retur-dialog-'.$sl->id" :required="true"/>
                                                </div>
                                                <x-field label="Alasan &amp; hasil pemeriksaan" name="reason" type="textarea" :dialog="'retur-dialog-'.$sl->id" :required="true"/>
                                                <x-dialog-actions><button class="btn btn-primary">Simpan retur</button></x-dialog-actions>
                                            </form>
                                        </x-dialog>
                                    @endif
                                @endcan
                            </div>
                        @endforeach
                    </div>
                @empty
                    <p class="muted"><small>Belum ada pengeluaran barang untuk pesanan ini.</small></p>
                @endforelse
            </div>
        </section>
    @endcan

    @canany(['sales.private','production.manage'])
        @include('sales.revisions')
    @endcanany

    @can('sales.private')
        <section class="panel"><div class="panel-header"><h2>Jejak transaksi</h2><span class="tag">PENGGUNA &amp; WAKTU TERCATAT</span></div><div class="panel-body"><x-timeline :events="$events"/></div></section>
    @endcan
</div>

{{-- Modals untuk Pengiriman Gudang & Tindakan Penjualan --}}
@can('warehouse.execute')
    @if($order->status==='confirmed' && $order->outstanding===0 && $order->available_to_ship>0)
        <x-dialog id="dialog-warehouse-ship" :title="$order->delivery_method === 'pickup' ? 'Konfirmasi Penyerahan di Gudang' : 'Catat Pengiriman & Surat Jalan'" class="dialog-wide">
            <div class="evidence-split">
                <form class="evidence-main form-stack" method="post" enctype="multipart/form-data" action="{{ route('warehouse.ship',$order) }}" data-confirm="Konfirmasi barang sudah keluar secara fisik dari Gudang?">
                    <x-token/>
                    <input type="hidden" name="_dialog" value="dialog-warehouse-ship">
                    <div class="form-grid">
                        @foreach($order->lines as $i=>$line)
                            <input type="hidden" name="lines[{{ $i }}][line_id]" value="{{ $line->id }}">
                            <x-field :label="$line->name.' (pcs)'" name="lines[{{ $i }}][quantity]" type="number" min="0" :max="min($line->quantity-$line->delivered,$line->reservation?->quantity ?? 0)" :value="min($line->quantity-$line->delivered,$line->reservation?->quantity ?? 0)" dialog="dialog-warehouse-ship" :required="true"/>
                        @endforeach
                        <x-field label="Nama penerima" name="recipient" dialog="dialog-warehouse-ship" :required="true"/>
                        @if($order->delivery_method === 'delivery')
                            <x-field label="Nama kurir perusahaan (opsional)" name="nama_kurir" maxlength="150" dialog="dialog-warehouse-ship"/>
                        @endif
                        @if($order->delivery_method === 'expedition')
                            <x-field label="Nama ekspedisi (opsional)" name="nama_ekspedisi" dialog="dialog-warehouse-ship"/>
                            <x-field label="Nomor resi (opsional)" name="reference" dialog="dialog-warehouse-ship"/>
                        @elseif($order->delivery_method === 'delivery')
                            <x-field label="Referensi serah terima (opsional)" name="reference" dialog="dialog-warehouse-ship"/>
                        @endif
                    </div>
                    <x-field label="Catatan penyerahan" name="notes" type="textarea" dialog="dialog-warehouse-ship"/>
                    @if($order->delivery_method !== 'expedition')
                        <x-field label="Bukti serah terima Gudang (opsional)" name="bukti_keluar" inputId="sj-out-proof-{{ $order->id }}" type="file" accept=".jpg,.jpeg,.png,.pdf"/>
                    @endif
                    <x-signature-pad name="signature_data" :inputId="'sig-sj-out-'.$order->id" label="Tanda tangan petugas Gudang" :previewTarget="'preview-sig-sj-out-'.$order->id"/>
                    <x-dialog-actions>
                        <button class="btn btn-outline" type="submit" formaction="{{ route('warehouse.ship.preview',$order) }}" formtarget="_blank" data-print-preview>Cetak surat jalan</button>
                        <button class="btn btn-primary" type="submit">Konfirmasi barang keluar</button>
                    </x-dialog-actions>
                </form>
                <x-evidence-panel
                    title="Pratinjau &amp; contoh Surat Jalan"
                    :liveUploadFor="$order->delivery_method !== 'expedition' ? 'sj-out-proof-'.$order->id : null"
                    :liveSigId="'preview-sig-sj-out-'.$order->id"
                    sampleKind="surat-jalan"
                    :previous="[['label' => 'Alur dokumen Surat Jalan', 'empty' => 'Tanda tangan petugas Gudang akan langsung terlihat oleh Admin Penjualan saat mengonfirmasi penerimaan pelanggan.']]"
                />
            </div>
        </x-dialog>
    @endif
@endcan

@can('sales.manage')
    @if($order->type==='custom' && $order->status==='draft' && !$order->current_agreement)
        <x-dialog id="dialog-draft-design" title="Siapkan gambar untuk lembar persetujuan">
            <form class="form-stack" method="post" enctype="multipart/form-data" action="{{ route('orders.design',$order) }}">
                @csrf
                <input type="hidden" name="_dialog" value="dialog-draft-design">
                <input type="hidden" name="version" value="{{ $order->version }}">
                <x-field label="Desain untuk disetujui" name="design" type="file" accept=".jpg,.jpeg,.png,.pdf" hint="Gambar JPG/PNG muncul pada lembar persetujuan; PDF menjadi lampiran terpisah. Maks. 10 MB." dialog="dialog-draft-design" :required="true"/>
                <x-dialog-actions><button class="btn btn-primary">Simpan desain draf</button></x-dialog-actions>
            </form>
        </x-dialog>

        <x-dialog id="kesepakatan-pelanggan" :title="'Kesepakatan pelanggan v'.$order->version" class="dialog-wide">
            <div class="evidence-split">
                <form class="evidence-main form-stack" method="post" enctype="multipart/form-data" action="{{ route('orders.action',[$order,'agreement']) }}">
                    <x-token/>
                    <input type="hidden" name="_dialog" value="kesepakatan-pelanggan">
                    <div class="form-grid">
                        <x-field label="Kanal kesepakatan" name="channel" dialog="kesepakatan-pelanggan"><select name="channel"><option>WhatsApp</option><option>Email</option><option>Tatap muka</option></select></x-field>
                        <x-field label="Nama pihak yang menyepakati" name="contact" :value="$order->customer_name" dialog="kesepakatan-pelanggan" :required="true"/>
                        <x-field label="Waktu persetujuan" name="agreed_at" type="datetime-local" :value="now()->format('Y-m-d\TH:i')" dialog="kesepakatan-pelanggan" :required="true"/>
                        <x-field label="Bukti kesepakatan lengkap" name="proof" inputId="agreement-proof-{{ $order->id }}" type="file" accept=".jpg,.jpeg,.png,.pdf" dialog="kesepakatan-pelanggan" :required="true" hint="Jika hanya mengunggah satu berkas, Produksi menggunakan berkas ini sebagai acuan desain. Maks. 5 MB."/>
                    </div>
                    <x-field label="Desain terpisah (opsional)" name="design" type="file" accept=".jpg,.jpeg,.png,.pdf" dialog="kesepakatan-pelanggan" hint="Gunakan ini bila Produksi perlu berkas desain tersendiri. Maks. 10 MB."/>
                    <x-dialog-actions><button class="btn btn-primary">Simpan kesepakatan v{{ $order->version }}</button></x-dialog-actions>
                </form>
                <x-evidence-panel
                    title="Pratinjau &amp; contoh kesepakatan"
                    :liveUploadFor="'agreement-proof-'.$order->id"
                    sampleKind="kesepakatan"
                />
            </div>
        </x-dialog>
    @endif

    @if(in_array($order->status,['draft','confirmed'],true) && $order->shipments->isEmpty())
        <x-dialog id="dialog-revise-shipping" title="Revisi pengiriman">
            <form class="form-stack" method="post" action="{{ route('orders.action',[$order,'revise-shipping']) }}" data-shipping-revision data-subtotal="{{ $order->subtotal_produk }}">
                <x-token/>
                <input type="hidden" name="_dialog" value="dialog-revise-shipping">
                @include('sales.shipping-fields',['shippingOrder'=>$order])
                <div class="summary-row"><span>Tagihan setelah revisi</span><strong data-revised-total>{{ App\Support\Format::money($order->total) }}</strong></div>
                <x-field label="Alasan dan referensi kesepakatan pelanggan" name="reason" input-id="shipping-revision-reason" type="textarea" dialog="dialog-revise-shipping" :required="true"/>
                <label class="checkbox"><input type="checkbox" name="disetujui_pelanggan" value="1" required> Pelanggan sudah menyetujui metode, alamat, dan ongkos.</label>
                <x-dialog-actions><button class="btn btn-primary">Simpan revisi pengiriman</button></x-dialog-actions>
            </form>
        </x-dialog>
    @endif

    @if($order->type==='custom' && in_array($order->status,['draft','confirmed']))
        @php
            $customTariff = App\Support\OrderPricing::tariff();
        @endphp
        <x-dialog id="dialog-revise-custom" title="Revisi desain, spesifikasi &amp; kesepakatan" class="dialog-wide">
            <form class="form-stack" method="post" action="{{ route('orders.action',[$order,$order->status==='draft' ? 'revise' : 'request-revision']) }}">
                <x-token/>
                <input type="hidden" name="_dialog" value="dialog-revise-custom">
                <div class="form-grid">
                    @foreach(['material'=>'Bahan','grammage'=>'Gramatur (gsm)','dimensions'=>'Ukuran','print'=>'Cetakan','handle'=>'Tali','finishing'=>'Finishing'] as $k=>$label)
                        <x-field :label="$label" name="specification[{{ $k }}]" :value="$order->specification[$k] ?? ''" dialog="dialog-revise-custom" :required="true"/>
                    @endforeach
                    <x-field label="Jumlah baru (pcs)" name="quantity" type="number" min="1" :value="$order->lines->sum('quantity')" dialog="dialog-revise-custom" :required="true"/>
                    <x-field label="Harga / pcs (Rp)" name="unit_price" type="number" min="1" step="1" :value="$order->lines->first()->unit_price" dialog="dialog-revise-custom" :required="true"
                        :hint="'Batas bawah jika diubah: '.App\Support\Format::money(App\Support\OrderPricing::minimum($customTariff)).'/pcs. Harga di atas tarif standar diperbolehkan sesuai spesifikasi.'"/>
                    <x-field label="Target baru" name="due_date" type="date" :value="$order->due_date->toDateString()" dialog="dialog-revise-custom" :required="true"/>
                </div>
                <x-field label="Ringkasan perubahan" name="reason" type="textarea" dialog="dialog-revise-custom" :required="true"/>
                <p class="inline-note">Versi baru memerlukan kesepakatan ulang. Jika pesanan sudah berjalan, Kepala Produksi menilai dampak pekerjaan dan bahan sebelum revisi diterima.</p>
                <x-dialog-actions><button class="btn btn-primary">Simpan versi baru</button></x-dialog-actions>
            </form>
        </x-dialog>
    @endif

    @if(in_array($order->status,['draft','confirmed']) && $order->shipments->isEmpty())
        <x-dialog id="batalkan-pesanan" title="Batalkan pesanan">
            <form method="post" action="{{ route('orders.action',[$order,'cancel']) }}">
                <x-token/><input type="hidden" name="_dialog" value="batalkan-pesanan">
                <p class="inline-note">Alokasi akan dilepas. Dana yang sudah diterima ditindaklanjuti melalui refund.</p>
                <div class="section-gap"><x-field label="Alasan pembatalan" name="reason" input-id="alasan-pembatalan" type="textarea" :required="true" autofocus/></div>
                @if(old('_dialog') === 'batalkan-pesanan') @error('operation')<p class="field-error">{{ $message }}</p>@enderror @endif
                <x-dialog-actions><button class="btn btn-danger">Batalkan pesanan</button></x-dialog-actions>
            </form>
        </x-dialog>
    @endif
@endcan
@endsection

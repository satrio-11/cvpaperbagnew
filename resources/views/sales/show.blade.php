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
            <a class="btn btn-outline" href="{{ route('documents.show', [$order->confirmed_at ? 'invoice' : 'quotation', $order->id]) }}" target="_blank"><x-icon name="print"/>Nota pesanan</a>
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
                            DP minimum {{ App\Support\Format::money($order->confirmation_amount) }} ({{ $order->deposit_percent }}%) · Sisa tagihan {{ App\Support\Format::money($order->outstanding) }}
                        @elseif($order->can_confirm)
                            Lunas dan stok mencukupi.
                        @elseif($order->label === 'Menunggu stok')
                            Stok belum mencukupi kebutuhan penuh.
                        @else
                            Sisa tagihan: <strong>{{ App\Support\Format::money($order->outstanding) }}</strong>
                        @endif
                    @elseif($order->outstanding > 0)
                        Sisa tagihan: <strong>{{ App\Support\Format::money($order->outstanding) }}</strong>
                    @elseif($order->type === 'ready' && $order->status === 'confirmed')
                        Menunggu proses barang keluar oleh Petugas Gudang.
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
                <button type="button" class="btn btn-primary" data-dialog-open="kesepakatan-pelanggan">Catat kesepakatan</button>
            @endif
            @if($order->type === 'custom' && in_array($order->status, ['draft', 'confirmed']))
                <button type="button" class="btn btn-outline" data-dialog-open="dialog-revise-custom">Revisi pesanan</button>
            @else
                @include('sales.revise-order-dialog')
            @endif
            @if($order->overpaid > 0 || ($order->status === 'cancelled' && $order->paid > 0))
                @include('sales.payment-form', ['kind'=>'refund'])
            @endif
            @if(in_array($order->status,['draft','confirmed']) && $order->shipments->isEmpty())
                <button type="button" class="btn btn-danger" data-dialog-open="batalkan-pesanan" aria-haspopup="dialog">Batalkan pesanan</button>
            @endif
        </div>
    </section>
@endcan

@can('warehouse.view')
    @if($order->status === 'confirmed')
        <section class="next-action-bar {{ $order->outstanding === 0 && $order->available_to_ship > 0 ? 'is-complete' : 'is-waiting' }} section-gap" id="pengiriman">
            <div class="next-action-copy">
                <span class="stat-icon {{ $order->outstanding === 0 && $order->available_to_ship > 0 ? 'tone-green' : 'tone-yellow' }}"><x-icon name="truck"/></span>
                <div>
                    <strong>
                        @if($order->outstanding === 0 && $order->available_to_ship > 0)
                            Siap dikeluarkan ({{ $order->available_to_ship }} pcs tersedia)
                        @elseif($order->outstanding > 0)
                            Menunggu pelunasan
                        @else
                            {{ $order->label }}
                        @endif
                    </strong>
                    <p>
                        @if(auth()->user()->can('sales.ship'))
                            @if($order->outstanding === 0 && $order->available_to_ship > 0)
                                {{ $order->delivery_method === 'pickup' ? 'Lampirkan bukti pengambilan lalu konfirmasi barang keluar.' : 'Cetak surat jalan lalu konfirmasi barang keluar.' }}
                            @endif
                        @else
                            Tampilan pemantauan saja. Pencatatan barang keluar dilakukan oleh Petugas Gudang.
                        @endif
                    </p>
                </div>
            </div>
            @can('sales.ship')
                @if($order->outstanding === 0 && $order->available_to_ship > 0)
                    <div class="next-action-buttons">
                        <button type="button" class="btn btn-primary" data-dialog-open="dialog-warehouse-ship">Catat barang keluar</button>
                    </div>
                @endif
            @endcan
        </section>
    @endif
@endcan

@include('sales.workflow-summary')
@include('sales.order-tracking')

@php
    $restockEst = $order->waiting_stock ? $order->restockEstimate() : null;
    $orderDueAlert = $order->waiting_stock ? null : App\Support\DeadlineAlert::forDate($order->due_date, in_array($order->status, ['completed', 'cancelled'], true), $order->type === 'custom' ? 'Tenggat' : 'Rencana');
@endphp

<div class="detail-layout order-detail section-gap">
    {{-- Kartu Ringkasan Pesanan + Alamat Pengiriman --}}
    <section class="form-panel order-overview-card">
        <dl class="order-overview-grid">
            @can('sales.fulfillment')<div><dt>Pelanggan</dt><dd>{{ $order->customer_name }}</dd></div>@endcan
            <div>
                <dt>{{ $restockEst ? 'Estimasi tersedia' : $order->date_label }}</dt>
                <dd>
                    @if($restockEst)
                        Est. {{ $restockEst['date']->translatedFormat('d M Y') }}
                        <span class="subtext">{{ $restockEst['label'] }}</span>
                    @elseif($order->waiting_stock && ! $order->due_date)
                        <span class="muted">Menunggu jadwal produksi</span>
                    @elseif($order->due_date)
                        {{ $order->due_date->translatedFormat('d M Y') }}@if($orderDueAlert) <x-badge :value="$orderDueAlert['text']" :tone="$orderDueAlert['tone']"/>@endif
                    @else
                        <span class="muted">Belum ditentukan</span>
                    @endif
                </dd>
            </div>
            <div><dt>Jumlah dipesan</dt><dd>{{ $order->lines->sum('quantity') }} pcs</dd></div>
            <div><dt>Diserahkan</dt><dd>{{ $order->lines->sum('delivered') }} pcs</dd></div>
            @can('sales.private')<div><dt>Pembayaran</dt><dd>{{ $order->payment_label }}</dd></div>@endcan
        </dl>
        @can('sales.fulfillment')
            <div class="order-delivery-chip">
                <x-icon :name="$order->delivery_method === 'pickup' ? 'bag' : 'truck'"/>
                <span>
                    <strong>{{ $order->delivery_label }}</strong> ·
                    {{ $order->delivery_method === 'pickup' ? 'Ambil di pabrik' : ($order->address ?: 'Alamat belum dicatat') }}
                </span>
            </div>
        @endcan
        @if($order->notes && auth()->user()->can('sales.private'))
            <p class="subtext order-note-line"><strong>Catatan pesanan:</strong> {{ $order->notes }}</p>
        @endif
    </section>

    {{-- Tabel Rincian Pesanan Lebar Penuh --}}
    <section class="panel order-items-card">
        <div class="panel-header">
            <h2>Rincian pesanan</h2>
            <span class="tag">{{ strtoupper($order->type==='custom' ? 'CUSTOM' : 'READY STOCK') }}</span>
        </div>
        <div class="table-wrap">
            <table class="order-items-table">
                <thead>
                    <tr>
                        <th>Produk</th>
                        <th class="text-right">Jumlah</th>
                        <th class="text-right">Alokasi tersisa</th>
                        @can('sales.private')
                            <th class="text-right">Harga / pcs</th>
                            <th class="text-right">Subtotal</th>
                        @endcan
                    </tr>
                </thead>
                <tbody>
                @foreach($order->lines as $line)
                    <tr>
                        <td><strong>{{ $line->name }}</strong><span class="subtext">{{ $line->item->code }}</span></td>
                        <td class="text-right tabular-nums">{{ $line->quantity }} pcs</td>
                        <td class="text-right tabular-nums">{{ App\Support\Format::qty($line->reservation?->quantity ?? 0) }} pcs</td>
                        @can('sales.private')
                            <td class="text-right tabular-nums">{{ App\Support\Format::money($line->unit_price) }}</td>
                            <td class="text-right tabular-nums"><strong>{{ App\Support\Format::money($line->quantity * $line->unit_price) }}</strong></td>
                        @endcan
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @can('sales.private')
            @php
                $hasTotalsMeta = $order->referenceProduct || $order->shipping_payment_label || ($order->overpaid > 0 && $order->status !== 'cancelled');
            @endphp
            <div class="order-totals-footer">
                @if($hasTotalsMeta)
                    <div class="order-totals-meta">
                        @if($order->referenceProduct)
                            <span class="subtext"><strong>Produk acuan:</strong> {{ $order->referenceProduct->name }}</span>
                        @endif
                        @if($order->shipping_payment_label)
                            <span class="subtext">{{ $order->shipping_payment_label }}</span>
                        @endif
                        @if($order->overpaid > 0 && $order->status !== 'cancelled')
                            <span class="inline-note">Kelebihan pembayaran {{ App\Support\Format::money($order->overpaid) }}.</span>
                        @endif
                    </div>
                @endif
                <dl class="order-totals-strip">
                    <div>
                        <dt>Subtotal produk</dt>
                        <dd>{{ App\Support\Format::money($order->subtotal_produk) }}</dd>
                    </div>
                    @if($order->delivery_method !== 'pickup' || $order->ongkos_kirim > 0)
                        <div>
                            <dt>Ongkos kirim</dt>
                            <dd>{{ App\Support\Format::money($order->ongkos_kirim) }}</dd>
                        </div>
                    @endif
                    @if($order->type === 'custom')
                        <div>
                            <dt>DP minimum ({{ $order->deposit_percent }}%)</dt>
                            <dd>{{ App\Support\Format::money($order->confirmation_amount) }}</dd>
                        </div>
                    @endif
                    <div class="is-grand">
                        <dt>Total tagihan</dt>
                        <dd>{{ App\Support\Format::money($order->total) }}</dd>
                    </div>
                    <div>
                        <dt>Pembayaran bersih</dt>
                        <dd>{{ App\Support\Format::money($order->paid) }}</dd>
                    </div>
                    @if($order->status !== 'cancelled')
                        <div class="is-balance {{ $order->outstanding === 0 ? 'is-paid' : '' }}">
                            <dt>Sisa tagihan</dt>
                            <dd>{{ $order->outstanding === 0 ? 'Lunas' : App\Support\Format::money($order->outstanding) }}</dd>
                        </div>
                    @endif
                </dl>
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
                @include('sales.design-references-list', ['order' => $order])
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
                    @php
                        $sameActor = $payment->verifier && $payment->verifier->id === $payment->creator->id;
                        $sameTime = $sameActor && $payment->verified_at?->format('d/m/Y H:i') === $payment->created_at->format('d/m/Y H:i');
                    @endphp
                    <details class="payment-history-item" @if($payment->status === 'pending') open @endif>
                        <summary class="payment-history-summary">
                            <div class="payment-history-main">
                                <strong class="{{ $payment->kind === 'refund' ? 'is-refund' : '' }}">{{ $payment->kind === 'refund' ? '− ' : '+ ' }}{{ App\Support\Format::money($payment->amount) }}</strong>
                                <span class="payment-history-brief">{{ $payment->method === 'cash' ? 'Tunai' : 'Transfer' }} · {{ $payment->created_at->translatedFormat('d M Y') }}</span>
                            </div>
                            <div class="payment-history-side">
                                <x-badge :value="$payment->status_label"/>
                                <span class="payment-history-toggle" aria-hidden="true">
                                    <span class="when-closed">Detail</span>
                                    <span class="when-open">Tutup</span>
                                    <x-icon name="down"/>
                                </span>
                            </div>
                        </summary>
                        <div class="payment-history-detail">
                            <dl class="payment-history-meta">
                                <div>
                                    <dt>Metode</dt>
                                    <dd>{{ $payment->method === 'cash' ? 'Tunai' : 'Transfer bank' }}</dd>
                                </div>
                                <div>
                                    <dt>Referensi</dt>
                                    <dd class="tabular-nums">{{ $payment->reference }}</dd>
                                </div>
                                <div>
                                    <dt>Waktu</dt>
                                    <dd class="tabular-nums">{{ $payment->created_at->format('d/m/Y H:i') }}</dd>
                                </div>
                                @if($payment->status !== 'pending' && $payment->verifier && $sameActor && $sameTime)
                                    <div>
                                        <dt>{{ $payment->status === 'rejected' ? 'Dicatat & ditolak oleh' : 'Dicatat & dikonfirmasi' }}</dt>
                                        <dd>{{ $payment->creator->name }}</dd>
                                    </div>
                                @else
                                    <div>
                                        <dt>Dicatat oleh</dt>
                                        <dd>{{ $payment->creator->name }}</dd>
                                    </div>
                                    @if($payment->status !== 'pending' && $payment->verifier)
                                        <div>
                                            <dt>{{ $payment->status === 'rejected' ? 'Ditolak oleh' : 'Dikonfirmasi oleh' }}</dt>
                                            <dd>{{ $payment->verifier->name }} · {{ $payment->verified_at?->format('d/m/Y H:i') }}</dd>
                                        </div>
                                    @endif
                                @endif
                            </dl>
                            @if($payment->notes)
                                <p class="payment-history-note"><strong>Catatan:</strong> {{ $payment->notes }}</p>
                            @endif
                            @if($payment->decision_note)
                                <p class="inline-note">{{ $payment->decision_note }}</p>
                            @endif
                            <div class="payment-history-actions">
                                @if($payment->proof_path)
                                    <a class="btn btn-outline btn-sm" href="{{ route('attachments.show',['payment',$payment->id,'preview'=>1]) }}" target="_blank" rel="noopener">Lihat bukti</a>
                                    <a class="btn btn-outline btn-sm" href="{{ route('attachments.show',['payment',$payment->id]) }}"><x-icon name="download"/>Unduh</a>
                                @endif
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
                        </div>
                    </details>
                @empty
                    <p class="muted"><small>Belum ada pembayaran tercatat.</small></p>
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
                    @php
                        $shippedQty = (int) $shipment->lines->sum('quantity');
                        $shipDate = ($shipment->waktu_kirim ?? $shipment->created_at)->translatedFormat('d M Y');
                        $methodShort = $order->delivery_method === 'pickup' ? 'Diambil' : ($order->delivery_method === 'delivery' ? 'Diantar' : $order->delivery_label);
                        $canConfirmReceipt = auth()->user()->can($order->delivery_method === 'pickup' ? 'sales.ship' : 'sales.manage') && $shipment->awaiting_receipt;
                    @endphp
                    <details class="payment-history-item">
                        <summary class="payment-history-summary">
                            <div class="payment-history-main">
                                <strong>{{ App\Support\Format::qty($shippedQty) }} pcs</strong>
                                <span class="payment-history-brief">{{ $methodShort }} · {{ $shipDate }}</span>
                            </div>
                            <div class="payment-history-side">
                                <x-badge :value="$shipment->label"/>
                                <span class="payment-history-toggle" aria-hidden="true">
                                    <span class="when-closed">Detail</span>
                                    <span class="when-open">Tutup</span>
                                    <x-icon name="down"/>
                                </span>
                            </div>
                        </summary>
                        <div class="payment-history-detail">
                            <dl class="payment-history-meta">
                                <div>
                                    <dt>No. dokumen</dt>
                                    <dd class="tabular-nums">{{ $shipment->number }}</dd>
                                </div>
                                <div>
                                    <dt>Waktu keluar</dt>
                                    <dd class="tabular-nums">{{ ($shipment->waktu_kirim ?? $shipment->created_at)->format('d/m/Y H:i') }}</dd>
                                </div>
                                <div>
                                    <dt>Penerima</dt>
                                    <dd>{{ $shipment->recipient }}</dd>
                                </div>
                                @if($shipment->nama_kurir)
                                    <div>
                                        <dt>Kurir</dt>
                                        <dd>{{ $shipment->nama_kurir }}</dd>
                                    </div>
                                @endif
                                @if($shipment->nama_ekspedisi || $shipment->reference)
                                    <div>
                                        <dt>Ekspedisi / referensi</dt>
                                        <dd>{{ trim($shipment->nama_ekspedisi.' '.$shipment->reference) }}</dd>
                                    </div>
                                @endif
                                @if($shipment->waktu_diterima)
                                    <div>
                                        <dt>Diterima</dt>
                                        <dd>{{ $shipment->diterima_oleh }} · {{ $shipment->waktu_diterima->format($shipment->dikonfirmasi_pada ? 'd/m/Y' : 'd/m/Y H:i') }}</dd>
                                    </div>
                                @endif
                            </dl>
                            @if($shipment->sumber_konfirmasi && ! $shipment->awaiting_receipt)
                                <p class="payment-history-note">{{ App\Models\Shipment::CONFIRMATION_SOURCES[$shipment->sumber_konfirmasi] }}@if($shipment->catatan_penerimaan) · {{ $shipment->catatan_penerimaan }}@endif</p>
                            @endif
                            <div class="shipment-lines-list">
                                @foreach($shipment->lines as $sl)
                                    <div class="shipment-line-row">
                                        <span>{{ $sl->orderLine->name }}: <strong>{{ $sl->quantity }} pcs</strong>@if($sl->returned > 0) · Retur {{ $sl->returned }} pcs @endif</span>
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
                            <div class="payment-history-actions">
                                @if($shipment->bukti_keluar_path)
                                    <a class="btn btn-outline btn-sm" href="{{ route('attachments.show',['shipment-dispatch-proof',$shipment->id,'preview'=>1]) }}" target="_blank" rel="noopener">Lihat bukti serah terima</a>
                                @endif
                                @if($shipment->bukti_penerimaan_path)
                                    <a class="btn btn-outline btn-sm" href="{{ route('attachments.show',['shipment-receipt-proof',$shipment->id,'preview'=>1]) }}" target="_blank" rel="noopener">{{ $order->delivery_method === 'delivery' ? 'Lihat surat jalan bertanda tangan' : 'Lihat bukti penerimaan' }}</a>
                                @endif
                                @if($shipment->ttd_gudang_path)
                                    <a class="btn btn-outline btn-sm" href="{{ route('attachments.show',['shipment-dispatch-sig',$shipment->id,'preview'=>1]) }}" target="_blank" rel="noopener">Tanda tangan Gudang</a>
                                @endif
                                @if($shipment->ttd_penerima_path)
                                    <a class="btn btn-outline btn-sm" href="{{ route('attachments.show',['shipment-receipt-sig',$shipment->id,'preview'=>1]) }}" target="_blank" rel="noopener">Tanda tangan penerima</a>
                                @endif
                                <a class="btn btn-outline btn-sm" href="{{ route('documents.show',['delivery',$shipment->id]) }}" target="_blank"><x-icon name="print"/>{{ $order->delivery_method === 'pickup' ? 'Cetak bukti' : 'Surat jalan' }}</a>
                            </div>
                        </div>
                    </details>
                    @if($canConfirmReceipt)
                        <div class="shipment-quick-bar">
                            <button type="button" class="btn btn-primary btn-sm" data-dialog-open="terima-{{ $shipment->id }}" aria-haspopup="dialog">Konfirmasi penerimaan</button>
                            @if($shipment->bukti_keluar_path)
                                <a class="btn btn-outline btn-sm" href="{{ route('attachments.show',['shipment-dispatch-proof',$shipment->id,'preview'=>1]) }}" target="_blank" rel="noopener">Lihat bukti</a>
                            @endif
                        </div>
                        @include('sales.receipt-dialog')
                    @endif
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
@can('sales.ship')
    @if($order->status==='confirmed' && $order->outstanding===0 && $order->available_to_ship>0)
        @php($dispatchSampleEnabled = App\Support\SampleDeliveryProof::enabled())
        @php($dispatchSampleUrl = $dispatchSampleEnabled ? route('warehouse.ship.sample-proof', $order) : null)
        <x-dialog id="dialog-warehouse-ship" title="Catat barang keluar" class="dialog-payment">
            <form class="payment-modal-form" method="post" enctype="multipart/form-data" action="{{ route('warehouse.ship',$order) }}"
                data-proof-form="dispatch" @if($dispatchSampleUrl) data-sample-url="{{ $dispatchSampleUrl }}" @endif data-order-number="{{ $order->number }}"
                data-confirm="Konfirmasi barang sudah keluar secara fisik dari Gudang?">
                <x-token/>
                <input type="hidden" name="_dialog" value="dialog-warehouse-ship">
                <input type="hidden" name="use_sample_proof" value="0" data-use-sample-proof>

                <div class="form-grid payment-fields-grid">
                    @foreach($order->lines as $i=>$line)
                        <input type="hidden" name="lines[{{ $i }}][line_id]" value="{{ $line->id }}">
                        <x-field :label="$line->name.' (pcs)'" name="lines[{{ $i }}][quantity]" type="number" min="0" :max="min($line->quantity-$line->delivered,$line->reservation?->quantity ?? 0)" :value="min($line->quantity-$line->delivered,$line->reservation?->quantity ?? 0)" dialog="dialog-warehouse-ship" :required="true"/>
                    @endforeach
                    <x-field label="Nama penerima" name="recipient" input-id="ship-recipient" :value="$order->customer_name" dialog="dialog-warehouse-ship" :required="true"/>
                    @if($order->delivery_method === 'delivery')
                        <x-field label="Nama kurir" name="nama_kurir" input-id="ship-courier" maxlength="150" dialog="dialog-warehouse-ship" :required="true" placeholder="Nama kurir pengantar"/>
                    @endif
                </div>

                @if($order->delivery_method !== 'expedition')
                    <div class="field payment-proof-field">
                        <label for="sj-out-proof-{{ $order->id }}">{{ $order->delivery_method === 'delivery' ? 'Bukti serah ke kurir (opsional)' : 'Bukti pengambilan (opsional)' }}</label>
                        <input type="file" id="sj-out-proof-{{ $order->id }}" name="bukti_keluar" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" class="visually-hidden" data-proof-input>
                        <div class="payment-proof-actions">
                            <label for="sj-out-proof-{{ $order->id }}" class="btn btn-outline"><x-icon name="plus"/>Pilih berkas (JPG/PNG/PDF)</label>
                            @if($dispatchSampleEnabled)
                                <button type="button" class="btn btn-soft" data-use-sample-btn>
                                    <x-icon name="clipboard"/>Gunakan contoh bukti
                                </button>
                            @endif
                        </div>
                        <div class="payment-proof-preview" data-proof-preview hidden>
                            <div class="payment-proof-thumb">
                                <img alt="Pratinjau bukti serah terima" data-proof-img hidden>
                                <span class="payment-proof-pdf-tag" data-proof-pdf hidden>PDF</span>
                            </div>
                            <div class="payment-proof-meta">
                                <strong data-proof-name></strong>
                                <span class="badge badge-yellow" data-proof-sample-badge hidden>Contoh bukti</span>
                                <div class="payment-proof-card-actions">
                                    <a class="btn-link" href="#" target="_blank" rel="noopener" data-proof-view>Lihat</a>
                                    <button type="button" class="btn-link" data-proof-replace>Ganti</button>
                                    <button type="button" class="btn-link text-red" data-proof-remove>Hapus</button>
                                </div>
                            </div>
                        </div>
                    </div>
                @endif

                <x-field label="Catatan (opsional)" name="notes" type="textarea" rows="2" dialog="dialog-warehouse-ship"/>

                <div class="form-actions dialog-actions">
                    <button type="button" class="btn btn-outline" data-dialog-close>Batal</button>
                    @if($order->delivery_method !== 'pickup')
                        <button class="btn btn-outline" type="submit" formaction="{{ route('warehouse.ship.preview',$order) }}" formtarget="_blank" data-print-preview><x-icon name="print"/>Cetak surat jalan</button>
                    @endif
                    <button class="btn btn-primary" type="submit">Catat barang keluar</button>
                </div>
            </form>
        </x-dialog>
    @endif
@endcan

@can('sales.manage')
    @if($order->type==='custom' && $order->status==='draft' && !$order->current_agreement)
        @php($agreementSampleDialogId = 'sample-kesepakatan-'.$order->id)
        <x-dialog id="dialog-draft-design" title="Siapkan gambar desain" class="dialog-payment">
            <form class="payment-modal-form" method="post" enctype="multipart/form-data" action="{{ route('orders.design',$order) }}">
                @csrf
                <input type="hidden" name="_dialog" value="dialog-draft-design">
                <input type="hidden" name="version" value="{{ $order->version }}">
                <div class="field payment-proof-field" data-file-picker>
                    <label for="draft-design-{{ $order->id }}">Berkas desain <span class="required">*</span></label>
                    <input type="file" id="draft-design-{{ $order->id }}" name="design" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" class="visually-hidden" required data-picker-input>
                    <div class="payment-proof-actions">
                        <label for="draft-design-{{ $order->id }}" class="btn btn-outline"><x-icon name="plus"/>Pilih berkas (JPG/PNG/PDF)</label>
                    </div>
                    <small class="subtext">Maks. 10 MB (JPG/PNG/PDF).</small>
                    <div class="payment-proof-preview" data-picker-preview hidden>
                        <div class="payment-proof-thumb">
                            <img alt="Pratinjau desain" data-picker-img hidden>
                            <span class="payment-proof-pdf-tag" data-picker-pdf hidden>PDF</span>
                        </div>
                        <div class="payment-proof-meta">
                            <strong data-picker-name></strong>
                            <div class="payment-proof-card-actions">
                                <a class="btn-link" href="#" target="_blank" rel="noopener" data-picker-view>Lihat</a>
                                <button type="button" class="btn-link" data-picker-replace>Ganti</button>
                                <button type="button" class="btn-link text-red" data-picker-remove>Hapus</button>
                            </div>
                        </div>
                    </div>
                    @if(old('_dialog') === 'dialog-draft-design')
                        @error('design')<span class="field-error">{{ $message }}</span>@enderror
                    @endif
                </div>
                <x-dialog-actions><button class="btn btn-primary">Simpan desain draf</button></x-dialog-actions>
            </form>
        </x-dialog>

        @php($agreementSampleEnabled = App\Support\SampleAgreementProof::enabled())
        @php($agreementSampleUrl = $agreementSampleEnabled ? route('orders.sample-agreement-proof', $order) : null)
        @php($initialDesignRefs = $order->designReferences())
        @php($hasInitialDesignRef = ! empty($initialDesignRefs['files']))
        @php($specSummary = $order->specification ?? [])
        <x-dialog id="kesepakatan-pelanggan" :title="'Catat kesepakatan · v'.$order->version" class="dialog-agreement">
            <form class="payment-modal-form" method="post" enctype="multipart/form-data" action="{{ route('orders.action',[$order,'agreement']) }}"
                data-proof-form="agreement" @if($agreementSampleUrl) data-sample-url="{{ $agreementSampleUrl }}" @endif data-order-number="{{ $order->number }}">
                <x-token/>
                <input type="hidden" name="_dialog" value="kesepakatan-pelanggan">
                <input type="hidden" name="use_sample_proof" value="0" data-use-sample-proof>

                <div class="agreement-spec-strip">
                    <div>
                        <span>Jumlah &amp; harga</span>
                        <strong>{{ App\Support\Format::qty($order->lines->sum('quantity')) }} pcs · {{ App\Support\Format::money((int) ($order->lines->first()?->unit_price ?? 0)) }}/pcs</strong>
                    </div>
                    <div>
                        <span>Total tagihan</span>
                        <strong>{{ App\Support\Format::money($order->total) }}</strong>
                    </div>
                    <div>
                        <span>Target selesai</span>
                        <strong>{{ $order->due_date?->translatedFormat('d M Y') ?? 'Belum ditentukan' }}</strong>
                    </div>
                    @if(! empty($specSummary))
                        <div class="is-full">
                            <span>Spesifikasi</span>
                            <strong>{{ implode(' · ', array_filter([$specSummary['material'] ?? null, ! empty($specSummary['grammage']) ? $specSummary['grammage'].' gsm' : null, $specSummary['dimensions'] ?? null, $specSummary['print'] ?? null, $specSummary['handle'] ?? null, $specSummary['finishing'] ?? null])) }}</strong>
                        </div>
                    @endif
                </div>

                <div class="agreement-meta-grid">
                    <x-field label="Kanal" name="channel" dialog="kesepakatan-pelanggan">
                        <select name="channel" id="agreement-channel-{{ $order->id }}">
                            <option value="WhatsApp" @selected(old('channel') === 'WhatsApp')>WhatsApp</option>
                            <option value="Email" @selected(old('channel') === 'Email')>Email</option>
                            <option value="Tatap muka" @selected(old('channel') === 'Tatap muka')>Tatap muka</option>
                        </select>
                    </x-field>
                    <x-field label="Pihak yang menyepakati" name="contact" input-id="agreement-contact-{{ $order->id }}" :value="$order->customer_name" dialog="kesepakatan-pelanggan" :required="true"/>
                    <x-field label="Waktu persetujuan" name="agreed_at" input-id="agreement-time-{{ $order->id }}" type="datetime-local" :value="now()->format('Y-m-d\TH:i')" dialog="kesepakatan-pelanggan" :required="true"/>
                </div>

                <div class="field payment-proof-field">
                    <label for="agreement-proof-{{ $order->id }}">Bukti kesepakatan <span class="required">*</span></label>
                    <input type="file" id="agreement-proof-{{ $order->id }}" name="proof" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" class="visually-hidden" data-proof-input>
                    <div class="payment-proof-actions">
                        <label for="agreement-proof-{{ $order->id }}" class="btn btn-outline"><x-icon name="plus"/>Pilih berkas (JPG/PNG/PDF)</label>
                        @if($agreementSampleEnabled)
                            <button type="button" class="btn btn-soft" data-use-sample-btn>
                                <x-icon name="clipboard"/>Gunakan contoh bukti
                            </button>
                        @else
                            <button type="button" class="btn btn-soft" data-dialog-open="{{ $agreementSampleDialogId }}">
                                <x-icon name="clipboard"/>Lihat contoh
                            </button>
                        @endif
                    </div>
                    <small class="subtext">Maks. 5 MB (JPG/PNG/PDF).</small>
                    <div class="payment-proof-preview" data-proof-preview hidden>
                        <div class="payment-proof-thumb">
                            <img alt="Pratinjau bukti kesepakatan" data-proof-img hidden>
                            <span class="payment-proof-pdf-tag" data-proof-pdf hidden>PDF</span>
                        </div>
                        <div class="payment-proof-meta">
                            <strong data-proof-name></strong>
                            <span class="badge badge-yellow" data-proof-sample-badge hidden>Contoh bukti</span>
                            <div class="payment-proof-card-actions">
                                <a class="btn-link" href="#" target="_blank" rel="noopener" data-proof-view>Lihat</a>
                                <button type="button" class="btn-link" data-proof-replace>Ganti</button>
                                <button type="button" class="btn-link text-red" data-proof-remove>Hapus</button>
                            </div>
                        </div>
                    </div>
                    @if(old('_dialog') === 'kesepakatan-pelanggan')
                        @error('proof')<span class="field-error">{{ $message }}</span>@enderror
                    @endif
                </div>

                @if($hasInitialDesignRef)
                    <label class="checkbox">
                        <input type="checkbox" name="use_design_reference" value="1" @checked(old('use_design_reference'))>
                        Gunakan referensi desain awal sebagai desain akhir (tanpa unggah ulang).
                    </label>
                @endif

                <div class="field payment-proof-field" data-file-picker>
                    <label for="agreement-design-{{ $order->id }}">Desain terpisah (opsional)</label>
                    <input type="file" id="agreement-design-{{ $order->id }}" name="design" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" class="visually-hidden" data-picker-input>
                    <div class="agreement-design-row">
                        <label for="agreement-design-{{ $order->id }}" class="btn btn-outline"><x-icon name="plus"/>Pilih berkas desain</label>
                        <small class="subtext">Opsional · maks. 10 MB (JPG/PNG/PDF).</small>
                    </div>
                    <div class="payment-proof-preview" data-picker-preview hidden>
                        <div class="payment-proof-thumb">
                            <img alt="Pratinjau desain terpisah" data-picker-img hidden>
                            <span class="payment-proof-pdf-tag" data-picker-pdf hidden>PDF</span>
                        </div>
                        <div class="payment-proof-meta">
                            <strong data-picker-name></strong>
                            <div class="payment-proof-card-actions">
                                <a class="btn-link" href="#" target="_blank" rel="noopener" data-picker-view>Lihat</a>
                                <button type="button" class="btn-link" data-picker-replace>Ganti</button>
                                <button type="button" class="btn-link text-red" data-picker-remove>Hapus</button>
                            </div>
                        </div>
                    </div>
                    @if(old('_dialog') === 'kesepakatan-pelanggan')
                        @error('design')<span class="field-error">{{ $message }}</span>@enderror
                    @endif
                </div>

                <x-dialog-actions><button class="btn btn-primary">Simpan kesepakatan</button></x-dialog-actions>
            </form>
        </x-dialog>

        <x-dialog :id="$agreementSampleDialogId" title="Contoh lembar kesepakatan" class="dialog-wide" :allowNested="true">
            <div class="sample-evidence-body">
                <p class="subtext">Pastikan ukuran, bahan, gramatur, tali, finishing, dan desain sesuai sebelum disetujui pelanggan.</p>
                <div class="sample-evidence-frame">
                    <img src="{{ asset('assets/samples/contoh-kesepakatan.svg') }}" alt="Contoh lembar kesepakatan desain dan spesifikasi Custom">
                </div>
                <div class="dialog-actions sample-evidence-actions">
                    <button type="button" class="btn btn-outline" data-dialog-close>Tutup</button>
                </div>
            </div>
        </x-dialog>
    @endif

    @if($order->type==='custom' && in_array($order->status,['draft','confirmed']))
        <x-dialog id="dialog-revise-custom" title="Revisi desain, spesifikasi & kesepakatan" class="dialog-wide">
            <form class="form-stack" method="post" action="{{ route('orders.action',[$order,$order->status==='draft' ? 'revise' : 'request-revision']) }}">
                <x-token/>
                <input type="hidden" name="_dialog" value="dialog-revise-custom">
                <div class="form-grid">
                    @foreach(['material'=>'Bahan','grammage'=>'Gramatur (gsm)','dimensions'=>'Ukuran','print'=>'Cetakan','handle'=>'Tali','finishing'=>'Finishing'] as $k=>$label)
                        <x-field :label="$label" name="specification[{{ $k }}]" :value="$order->specification[$k] ?? ''" dialog="dialog-revise-custom" :required="true"/>
                    @endforeach
                    <x-field label="Jumlah baru (pcs)" name="quantity" type="number" min="1" :value="$order->lines->sum('quantity')" dialog="dialog-revise-custom" :required="true"/>
                    <x-field label="Harga / pcs (Rp)" name="unit_price" type="number" min="1" step="1" :value="$order->lines->first()->unit_price" dialog="dialog-revise-custom" :required="true"
                        :hint="'Min. '.App\Support\Format::money(App\Support\OrderPricing::minimum(App\Support\OrderPricing::tariff())).'/pcs.'"/>
                    <x-field label="Target baru" name="due_date" type="date" :value="$order->due_date?->toDateString()" dialog="dialog-revise-custom" :required="true"/>
                </div>
                <x-field label="Ringkasan perubahan" name="reason" type="textarea" dialog="dialog-revise-custom" :required="true"/>
                <p class="inline-note">Perubahan membuat versi baru dan memerlukan kesepakatan ulang.</p>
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

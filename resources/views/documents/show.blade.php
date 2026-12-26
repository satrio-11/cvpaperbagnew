
@extends('documents.layout')
@section('document-title',match($kind){'quotation'=>'Penawaran','invoice'=>'Nota penjualan','purchase'=>'Pesanan pembelian','work'=>'Surat Perintah Kerja','pickup'=>'Bukti Pengambilan','delivery'=>$document->pickup_authorization_id ? 'Tanda Terima Pengambilan' : 'Surat jalan'})
@section('document-number',$document->number)
@if(in_array($kind, ['delivery','pickup'], true) && auth()->user()->can('order.read', $document->order))
    @section('document-back',route('orders.show',$document->order).'#retur-pelanggan')
@endif
@section('body')
@if(in_array($kind,['quotation','invoice']))
<div class="meta"><div><span class="label">Kepada pelanggan</span><strong>{{ $document->customer_name }}</strong><span class="muted">{{ $document->address }}</span></div><div><span class="label">Informasi pesanan</span><strong>{{ $document->type==='custom' ? 'Custom' : 'Ready Stock' }} · Versi {{ $document->version }}</strong><span class="muted">Tanggal: {{ $document->created_at->format('d/m/Y') }}<br>Target: {{ $document->due_date->format('d/m/Y') }}<br>Status: {{ $document->label }}</span></div></div><strong>{{ $document->title }}</strong><table><thead><tr><th>Produk / spesifikasi</th><th class="right">Jumlah</th><th class="right">Harga satuan</th><th class="right">Subtotal</th></tr></thead><tbody>
@foreach($document->lines as $line)<tr><td>{{ $line->name }}<small>{{ $line->item->dimensions }} · {{ $line->item->material }}</small></td><td class="right">{{ $line->quantity }} pcs</td><td class="right">{{ App\Support\Format::money($line->unit_price) }}</td><td class="right">{{ App\Support\Format::money($line->quantity*$line->unit_price) }}</td></tr>
@endforeach</tbody></table>
<p class="note">{{ $document->delivery_label }} @if($document->shipping_payment_label) · {{ $document->shipping_payment_label }} @endif</p>
<div class="totals">
    <div class="total-row"><span>Subtotal produk</span><span>{{ App\Support\Format::money($document->subtotal_produk) }}</span></div>
    <div class="total-row"><span>Ongkos kirim</span><span>{{ App\Support\Format::money($document->ongkos_kirim) }}</span></div>
    <div class="total-row grand"><span>Total tagihan</span><span>{{ App\Support\Format::money($document->total) }}</span></div>
    @if($document->type === 'custom')<div class="total-row"><span>DP minimum {{ $document->deposit_percent }}% dari produk</span><span>{{ App\Support\Format::money($document->confirmation_amount) }}</span></div>@endif
    <div class="total-row"><span>Pembayaran bersih</span><span>{{ App\Support\Format::money($document->paid) }}</span></div>
    <div class="total-row"><span>Sisa tagihan</span><strong>{{ App\Support\Format::money($document->outstanding) }}</strong></div>
</div>
@if($kind === 'quotation' && $document->official_unit_price)<p class="note">Tarif resmi acuan {{ App\Support\Format::money($document->official_unit_price) }} per pcs. Harga kesepakatan tercantum di rincian.</p>@endif
@if($document->specification)<div class="note"><strong>Spesifikasi Custom</strong><br>
@foreach($document->specification as $key=>$value){{ ['material'=>'Bahan','grammage'=>'Gramatur','dimensions'=>'Ukuran','print'=>'Cetakan','handle'=>'Tali','finishing'=>'Finishing'][$key] ?? $key }}: {{ $value }}<br>
@endforeach</div>
@endif<div class="note">{{ $kind==='quotation' ? 'Penawaran menjadi dasar kesepakatan. Produksi Custom dimulai setelah desain dan spesifikasi disepakati serta DP yang diterima memenuhi syarat.' : 'Nota menggunakan data pesanan dan pembayaran yang dikonfirmasi. Status lunas terpisah dari penyelesaian penyerahan barang.' }}<br>{{ $document->notes }}</div><div class="signatures"><div>Perusahaan<strong>{{ App\Support\Settings::get('company_name') }}</strong></div><div>Pelanggan<strong>{{ $document->customer_name }}</strong></div></div>
@elseif($kind==='purchase')
<div class="meta"><div><span class="label">Supplier</span><strong>{{ $document->supplier->name }}</strong><span class="muted">{{ $document->supplier->address }}<br>{{ $document->supplier->phone }}</span></div><div><span class="label">Informasi pengadaan</span><strong>{{ $document->label }}</strong><span class="muted">Tanggal: {{ $document->created_at->format('d/m/Y') }}<br>Perkiraan tiba: {{ $document->expected_date->format('d/m/Y') }}</span></div></div><table><thead><tr><th>Bahan</th><th class="right">Jumlah</th><th class="right">Harga</th><th class="right">Subtotal</th></tr></thead><tbody>
@foreach($document->lines as $line)<tr><td>{{ $line->item->name }}<small>{{ $line->item->code }}</small></td><td class="right">{{ App\Support\Format::qty($line->quantity) }} {{ $line->item->unit }}</td><td class="right">{{ App\Support\Format::money($line->unit_price) }}</td><td class="right">{{ App\Support\Format::money(round($line->quantity*$line->unit_price)) }}</td></tr>
@endforeach</tbody></table><div class="totals"><div class="total-row grand"><span>Total PO</span><span>{{ App\Support\Format::money($document->total) }}</span></div></div><div class="note">Tujuan pengiriman: {{ App\Support\Settings::get('company_address') }}<br>Dasar kebutuhan: {{ $document->reason }}<br>Penerimaan akhir dihitung dari bahan yang lolos pemeriksaan. Barang ditolak menjadi kewajiban penggantian sampai dipenuhi atau ditutup resmi.</div><div class="signatures"><div>Kepala Gudang<strong>CV Paperbag Abadi</strong></div><div>Supplier<strong>{{ $document->supplier->name }}</strong></div></div>
@elseif($kind==='work')
<div class="meta"><div><span class="label">Produk & sumber</span><strong>{{ $document->productionRequest->item->name }}</strong><span class="muted">{{ $document->productionRequest->number }} · {{ ucfirst($document->productionRequest->type) }}<br>Target: {{ $document->quantity }} pcs</span></div><div><span class="label">Penugasan</span><strong>{{ $document->operator->name }}</strong><span class="muted">Mulai: {{ $document->start_date->format('d/m/Y') }}<br>Tenggat: {{ $document->due_date->format('d/m/Y') }}</span></div></div><h3>Kebutuhan bahan</h3><table><thead><tr><th>Kode</th><th>Bahan</th><th class="right">Jumlah</th><th>Satuan</th></tr></thead><tbody>
@foreach($document->materials as $m)<tr><td>{{ $m->item->code }}</td><td>{{ $m->item->name }}</td><td class="right">{{ App\Support\Format::qty($m->quantity) }}</td><td>{{ $m->item->unit }}</td></tr>
@endforeach</tbody></table><h3>Tahapan produksi</h3><table><thead><tr><th>Urutan</th><th>Tahap</th><th>Kontrol</th></tr></thead><tbody>
@foreach($document->stages as $stage)<tr><td>{{ $stage->position }}</td><td>{{ $stage->name }}</td><td>{{ $stage->is_final ? 'QC final wajib':'QC tahap' }}</td></tr>
@endforeach</tbody></table><div class="note">Standar mutu: {{ $document->quality_standard }}<br>Hasil baru boleh diterima Gudang setelah lolos QC final. Bahan dan hasil aktual wajib direkonsiliasi sebelum penutupan.</div>
@elseif($kind === 'pickup')
<div class="meta">
    <div><span class="label">Pelanggan</span><strong>{{ $document->order->customer_name }}</strong>
        <span class="muted">Pengambil yang diizinkan {{ $document->recipient }}</span></div>
    <div><span class="label">Lokasi pengambilan</span><strong>{{ $document->location }}</strong>
        <span class="muted">{{ $document->order->number }} · {{ $document->created_at->format('d/m/Y H:i') }}</span></div>
</div>
@if(!$document->available())
    <p class="note">{{ $document->voided_at ? 'Bukti pengambilan dibatalkan.' : 'Bukti pengambilan tidak dapat dipakai saat ini. Periksa sisa hak ambil dan status pesanan.' }}</p>
@endif
@php($taken = $document->shipments->flatMap->lines->groupBy('order_line_id'))
<table><thead><tr><th>Produk</th><th class="right">Diizinkan</th><th class="right">Sisa</th></tr></thead><tbody>
@foreach($document->lines as $line)
    <tr><td>{{ $line['name'] }}<small>{{ $line['code'] }}</small></td>
        <td class="right">{{ $line['quantity'] }} pcs</td>
        <td class="right">{{ max(0, $line['quantity'] - ($taken->get($line['id'])?->sum('quantity') ?? 0)) }} pcs</td></tr>
@endforeach
</tbody></table>
<p class="note">Bawa dokumen ini ke Gudang. Gudang mencocokkan nomor, pengambil, dan sisa hak ambil sebelum mengeluarkan barang. Tanda terima diterbitkan per pengambilan.</p>
<div class="signatures"><div>Penjualan<strong>{{ $document->creator->name }}</strong></div>
    <div>Pengambil<strong>{{ $document->recipient }}</strong></div></div>
@else
<div class="meta">
    <div><span class="label">Penerima tujuan</span><strong>{{ $document->recipient }}</strong><span class="muted">{{ $document->order->customer_name }}<br>{{ $document->order->address }}</span></div>
    <div><span class="label">Dokumen sumber</span><strong>{{ $document->order->number }}</strong><span class="muted">{{ $document->order->delivery_label }} · {{ $document->label }}<br>
        Keluar {{ ($document->waktu_kirim ?? $document->created_at)->format('d/m/Y H:i') }}
        @if($document->nama_ekspedisi)<br>Ekspedisi {{ $document->nama_ekspedisi }}@endif
        @if($document->reference)<br>Referensi / resi {{ $document->reference }}@endif
        @if($document->waktu_diterima)<br>Diterima {{ $document->diterima_oleh }} · {{ $document->waktu_diterima->format($document->dikonfirmasi_pada ? 'd/m/Y' : 'd/m/Y H:i') }}@endif
    </span></div>
</div>
<table><thead><tr><th>Produk</th><th class="right">Jumlah keluar</th><th>Satuan</th></tr></thead><tbody>
@foreach($document->lines as $line)<tr><td>{{ $line->orderLine->name }}</td><td class="right">{{ $line->quantity }}</td><td>pcs</td></tr>
@endforeach</tbody></table><div class="note">{{ $document->notes ?: 'Mohon periksa jumlah dan kondisi barang saat serah terima.' }}</div>
<div class="signatures">
    <div>Diserahkan oleh<strong>{{ $document->creator?->name ?? 'Petugas Gudang' }}</strong></div>
    @if($document->order->delivery_method !== 'pickup')
        <div>Dibawa oleh<strong>{{ $document->nama_ekspedisi ?: ' ' }}</strong></div>
    @endif
    <div>Diterima oleh<strong>{{ $document->diterima_oleh ?? ($document->awaiting_receipt ? ' ' : $document->recipient) }}</strong></div>
</div>
@endif
@endsection

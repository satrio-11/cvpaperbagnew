@extends('documents.layout')
@section('document-title',match($kind){
    'quotation' => 'Penawaran',
    'invoice' => 'Nota penjualan',
    'agreement' => 'Persetujuan desain & spesifikasi Custom',
    'pickup' => 'Otorisasi pengambilan barang',
    'purchase' => 'Pesanan pembelian',
    'work' => 'Surat Perintah Kerja',
    'delivery' => 'Surat jalan',
})
@section('document-number',match($kind){
    'agreement' => $activeAgreement?->document_number ?? ($document->number.'-V'.$document->version),
    'pickup' => $document->pickup_code ?? ($document->number.'-AMB'),
    default => $document->number,
})
@section('body')
@if(in_array($kind,['quotation','invoice']))
<div class="meta"><div><span class="label">Kepada pelanggan</span><strong>{{ $document->customer_name }}</strong><span class="muted">{{ $document->address }}</span></div><div><span class="label">Informasi pesanan</span><strong>{{ $document->type==='custom' ? 'Custom' : 'Ready Stock' }} · Versi {{ $document->version }}</strong><span class="muted">Tanggal: {{ $document->created_at->format('d/m/Y') }}<br>Target: {{ $document->due_date->format('d/m/Y') }}<br>Status: {{ $document->label }}</span></div></div><strong>{{ $document->title }}</strong><table><thead><tr><th>Produk / spesifikasi</th><th class="right">Jumlah</th><th class="right">Harga satuan</th><th class="right">Subtotal</th></tr></thead><tbody>
@foreach($document->lines as $line)<tr><td>{{ $line->name }}<small>{{ $line->item->dimensions }} · {{ $line->item->material }}@if($line->item->weight_kg) · {{ App\Support\Format::qty($line->item->weight_kg) }} kg @endif</small></td><td class="right">{{ $line->quantity }} pcs</td><td class="right">{{ App\Support\Format::money($line->unit_price) }}</td><td class="right">{{ App\Support\Format::money($line->quantity*$line->unit_price) }}</td></tr>
@endforeach</tbody></table>
<p class="note">{{ $document->delivery_label }} @if($document->shipping_payment_label) · {{ $document->shipping_payment_label }} @endif @if($document->total_weight_kg > 0) · Perkiraan berat total {{ App\Support\Format::qty($document->total_weight_kg) }} kg @endif</p>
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
@elseif($kind==='agreement')
<div class="meta">
    <div><span class="label">Pelanggan</span><strong>{{ $document->customer_name }}</strong><span class="muted">{{ $document->address }}</span></div>
    <div><span class="label">Persetujuan desain Custom</span><strong>{{ $document->number }} · Versi aktif {{ $document->version }}</strong><span class="muted">Tenggat produksi: {{ $document->due_date->format('d/m/Y') }}<br>Status: {{ $activeAgreement ? 'Disepakati ('.$activeAgreement->agreed_at->format('d/m/Y H:i').')' : 'Menunggu tanda tangan / bukti persetujuan' }}</span></div>
</div>
<p><strong>Judul pesanan:</strong> {{ $document->title }}</p>
<table><thead><tr><th>Parameter spesifikasi (v{{ $document->version }})</th><th>Ketentuan disetujui</th></tr></thead><tbody>
@foreach(['material'=>'Bahan utama','grammage'=>'Gramatur (gsm)','dimensions'=>'Ukuran P × L × T','print'=>'Cetakan & warna','handle'=>'Jenis tali','finishing'=>'Finishing'] as $k => $lbl)
    <tr><td>{{ $lbl }}</td><td>{{ $document->specification[$k] ?? '—' }}</td></tr>
@endforeach
</tbody></table>
<div class="totals">
    <div class="total-row"><span>Jumlah pesanan</span><strong>{{ $document->lines->sum('quantity') }} pcs</strong></div>
    <div class="total-row"><span>Harga kesepakatan satuan</span><strong>{{ App\Support\Format::money($document->lines->first()?->unit_price ?? 0) }}</strong></div>
    <div class="total-row"><span>Subtotal produk</span><strong>{{ App\Support\Format::money($document->subtotal_produk) }}</strong></div>
    <div class="total-row grand"><span>Total tagihan (+ ongkir)</span><span>{{ App\Support\Format::money($document->total) }}</span></div>
    <div class="total-row"><span>DP minimum ({{ $document->deposit_percent }}%)</span><strong>{{ App\Support\Format::money($document->confirmation_amount) }}</strong></div>
</div>
@if($designDataUri)
    <div class="note"><strong>Pratinjau Desain Terkunci (Versi {{ $document->version }})</strong><br><img src="{{ $designDataUri }}" alt="Desain disepakati" style="max-width:100%;max-height:260px;margin-top:8px;border:1px solid #d7dfe7"></div>
@elseif($activeAgreement)
    <p class="note">Berkas desain final terlampir pada sistem ({{ basename($activeAgreement->design_path) }}) · Kanal {{ $activeAgreement->channel }} · Pihak menyetujui: {{ $activeAgreement->contact }}.</p>
@else
    <p class="note">Dokumen ini digunakan untuk pengesahan spesifikasi dan desain versi {{ $document->version }} oleh pelanggan. Revisi baru tidak dapat memakai bukti versi terdahulu.</p>
@endif
<div class="signatures"><div>Perusahaan ({{ App\Support\Settings::get('company_name') }})<strong>Admin Penjualan</strong></div><div>Disetujui Pelanggan<strong>{{ $document->customer_name }}</strong></div></div>
@elseif($kind==='pickup')
<div class="meta">
    <div><span class="label">Pelanggan</span><strong>{{ $document->customer_name }}</strong><span class="muted">Metode: Ambil sendiri di Gudang<br>Kode otorisasi: {{ $document->pickup_code ?? 'Belum diterbitkan' }}</span></div>
    <div><span class="label">Pesanan &amp; pengambilan</span><strong>{{ $document->number }}</strong><span class="muted">Pengambil diberi kuasa: {{ $document->pickup_delegate_name ?? $document->customer_name }}<br>Kontak/identitas: {{ $document->pickup_delegate_contact ?? '—' }}<br>Status pembayaran: {{ $document->payment_label }}</span></div>
</div>
<table><thead><tr><th>Produk</th><th class="right">Dipesan</th><th class="right">Sudah diambil</th><th class="right">Siap diambil</th></tr></thead><tbody>
@foreach($document->lines as $line)
    <tr><td>{{ $line->name }}<small>{{ $line->item->code }}</small></td><td class="right">{{ $line->quantity }} pcs</td><td class="right">{{ $line->delivered }} pcs</td><td class="right">{{ App\Support\Format::qty($line->reservation?->quantity ?? 0) }} pcs</td></tr>
@endforeach
</tbody></table>
<div class="note">Otorisasi ini berlaku untuk penyerahan fisik barang di Gudang {{ App\Support\Settings::get('company_name') }}. Petugas Gudang mencatat identitas penerima dan bukti serah terima sebelum pesanan berstatus Selesai. @if($document->pickup_notes)<br>Catatan: {{ $document->pickup_notes }}@endif</div>
<div class="signatures"><div>Otorisasi Penjualan<strong>{{ $document->pickupAuthorizer?->name ?? 'Admin Penjualan' }}</strong></div><div>Penyerahan Gudang<strong>Petugas Gudang</strong></div><div>Penerima / Pengambil<strong>{{ $document->pickup_delegate_name ?? $document->customer_name }}</strong></div></div>
@elseif($kind==='purchase')
<div class="meta"><div><span class="label">Supplier</span><strong>{{ $document->supplier->name }}</strong><span class="muted">{{ $document->supplier->address }}<br>{{ $document->supplier->phone }}</span></div><div><span class="label">Informasi pengadaan</span><strong>{{ $document->label }}</strong><span class="muted">Tanggal: {{ $document->created_at->format('d/m/Y') }}<br>Perkiraan tiba: {{ $document->expected_date->format('d/m/Y') }}</span></div></div><table><thead><tr><th>Bahan</th><th class="right">Jumlah</th><th class="right">Harga</th><th class="right">Subtotal</th></tr></thead><tbody>
@foreach($document->lines as $line)<tr><td>{{ $line->item->name }}<small>{{ $line->item->code }}</small></td><td class="right">{{ App\Support\Format::qty($line->quantity) }} {{ $line->item->unit }}</td><td class="right">{{ App\Support\Format::money($line->unit_price) }}</td><td class="right">{{ App\Support\Format::money(round($line->quantity*$line->unit_price)) }}</td></tr>
@endforeach</tbody></table><div class="totals"><div class="total-row grand"><span>Total PO</span><span>{{ App\Support\Format::money($document->total) }}</span></div></div><div class="note">Tujuan pengiriman: {{ App\Support\Settings::get('company_address') }}<br>Dasar kebutuhan: {{ $document->reason }}<br>Penerimaan akhir dihitung dari bahan yang lolos pemeriksaan. Barang ditolak menjadi kewajiban penggantian sampai dipenuhi atau ditutup resmi.</div><div class="signatures"><div>Kepala Gudang<strong>{{ App\Support\Settings::get('company_name') }}</strong></div><div>Supplier<strong>{{ $document->supplier->name }}</strong></div></div>
@elseif($kind==='work')
<div class="meta"><div><span class="label">Produk &amp; sumber</span><strong>{{ $document->productionRequest->item->name }}</strong><span class="muted">{{ $document->productionRequest->number }} · {{ ucfirst($document->productionRequest->type) }}<br>Target: {{ $document->quantity }} pcs</span></div><div><span class="label">Penugasan &amp; jadwal</span><strong>{{ $document->operator->name }}</strong><span class="muted">Mulai: {{ $document->start_date->format('d/m/Y') }}<br>Tenggat: {{ $document->due_date->format('d/m/Y') }}@if($document->material_due_date)<br>Bahan wajib siap: {{ $document->material_due_date->format('d/m/Y') }}@endif</span></div></div><h3>Kebutuhan bahan</h3><table><thead><tr><th>Kode</th><th>Bahan</th><th class="right">Jumlah</th><th>Satuan</th></tr></thead><tbody>
@foreach($document->materials as $m)<tr><td>{{ $m->item->code }}</td><td>{{ $m->item->name }}</td><td class="right">{{ App\Support\Format::qty($m->quantity) }}</td><td>{{ $m->item->unit }}</td></tr>
@endforeach</tbody></table><h3>Tahapan produksi</h3><table><thead><tr><th>Urutan</th><th>Tahap</th><th>Kontrol</th></tr></thead><tbody>
@foreach($document->stages as $stage)<tr><td>{{ $stage->position }}</td><td>{{ $stage->name }}</td><td>{{ $stage->is_final ? 'QC final wajib':'QC tahap' }}</td></tr>
@endforeach</tbody></table><div class="note">Standar mutu: {{ $document->quality_standard }}<br>Hasil baru boleh diterima Gudang setelah lolos QC final. Bahan dan hasil aktual wajib direkonsiliasi sebelum penutupan.</div>
@else
<div class="meta">
    <div><span class="label">Penerima tujuan</span><strong>{{ $document->recipient }}</strong><span class="muted">{{ $document->order->customer_name }}<br>{{ $document->order->address }}</span></div>
    <div><span class="label">Dokumen sumber</span><strong>{{ $document->order->number }}</strong><span class="muted">{{ $document->order->delivery_label }} · {{ $document->label }}<br>
        Keluar {{ ($document->waktu_kirim ?? $document->created_at)->format('d/m/Y H:i') }}
        @if($document->nama_ekspedisi)<br>Ekspedisi {{ $document->nama_ekspedisi }}@endif
        @if($document->reference)<br>Referensi / resi {{ $document->reference }}@endif
        @if($document->pickup_collector_name)<br>Pengambil: {{ $document->pickup_collector_name }} ({{ $document->pickup_collector_contact ?: '—' }})@endif
        @if($document->waktu_diterima)<br>Diterima {{ $document->diterima_oleh }} · {{ $document->waktu_diterima->format($document->dikonfirmasi_pada ? 'd/m/Y' : 'd/m/Y H:i') }}@endif
        @if($document->failed_at)<br>Kiriman gagal ({{ $document->failed_at->format('d/m/Y H:i') }}): {{ $document->failure_reason }}@endif
    </span></div>
</div>
<table><thead><tr><th>Produk</th><th class="right">Jumlah keluar</th><th>Satuan</th></tr></thead><tbody>
@foreach($document->lines as $line)<tr><td>{{ $line->orderLine->name }}</td><td class="right">{{ $line->quantity }}</td><td>pcs</td></tr>
@endforeach</tbody></table><div class="note">{{ $document->notes ?: 'Mohon periksa jumlah dan kondisi barang saat serah terima.' }}</div><div class="signatures"><div>Diserahkan oleh<strong>Petugas Gudang</strong></div><div>Diterima oleh<strong>{{ $document->diterima_oleh ?? ($document->awaiting_receipt ? '—' : ($document->pickup_collector_name ?? $document->recipient)) }}</strong></div></div>
@endif
@endsection


@extends('documents.layout')
@section('document-title',match($kind){'quotation','invoice'=>'Nota pesanan','purchase'=>'Pesanan pembelian','work'=>'Surat Perintah Kerja','delivery'=>'Surat jalan'})
@section('document-number',$document->number)
@section('body')
@if(in_array($kind,['quotation','invoice']))
@php
    $docRestockEst = $document->waiting_stock ? $document->restockEstimate() : null;
    $docSlot = $document->type === 'custom' ? $document->confirmedProductionSlot() : null;
    $docDueDate = $docSlot?->end_date ?? $document->due_date;
    $docDateText = $docRestockEst
        ? 'Estimasi tersedia: '.$docRestockEst['date']->format('d/m/Y')
        : ($docDueDate
            ? $document->date_label.': '.$docDueDate->format('d/m/Y').($document->type === 'custom' && ! $docSlot ? ' (estimasi awal; jadwal pasti oleh Produksi)' : '')
            : ($document->waiting_stock ? 'Estimasi tersedia: Menunggu jadwal produksi' : $document->date_label.': Belum ditentukan'));
@endphp
<div class="meta"><div><span class="label">Kepada pelanggan</span><strong>{{ $document->customer_name }}</strong><span class="muted">{{ $document->address }}</span></div><div><span class="label">Informasi pesanan</span><strong>{{ $document->type==='custom' ? 'Custom' : 'Ready Stock' }} · Versi {{ $document->version }}</strong><span class="muted">Tanggal: {{ $document->created_at->format('d/m/Y') }}<br>{{ $docDateText }}<br>Status pembayaran: {{ $document->payment_label }}</span></div></div><strong>{{ $document->title }}</strong><table><thead><tr><th>Produk / spesifikasi</th><th class="right">Jumlah</th><th class="right">Harga satuan</th><th class="right">Subtotal</th></tr></thead><tbody>
@foreach($document->lines as $line)
@php
    $lineSpec = implode(' · ', array_filter([trim((string) ($line->item->dimensions ?? '')), trim((string) ($line->item->material ?? ''))]));
@endphp
<tr><td>{{ $line->name }}@if($lineSpec)<small>{{ $lineSpec }}</small>@endif</td><td class="right">{{ $line->quantity }} pcs</td><td class="right">{{ App\Support\Format::money($line->unit_price) }}</td><td class="right">{{ App\Support\Format::money($line->quantity*$line->unit_price) }}</td></tr>
@endforeach</tbody></table>
<p class="note">Metode penyerahan: {{ $document->delivery_label }}@if($document->shipping_payment_label) · {{ $document->shipping_payment_label }}@endif</p>
<div class="totals">
    <div class="total-row"><span>Subtotal produk</span><span>{{ App\Support\Format::money($document->subtotal_produk) }}</span></div>
    @if($document->delivery_method !== 'pickup' || $document->ongkos_kirim > 0)
        <div class="total-row"><span>Ongkos kirim</span><span>{{ App\Support\Format::money($document->ongkos_kirim) }}</span></div>
    @endif
    <div class="total-row grand"><span>Total tagihan</span><span>{{ App\Support\Format::money($document->total) }}</span></div>
    @if($document->type === 'custom')<div class="total-row"><span>DP minimum {{ $document->deposit_percent }}%</span><span>{{ App\Support\Format::money($document->confirmation_amount) }}</span></div>@endif
    <div class="total-row"><span>Pembayaran bersih</span><span>{{ App\Support\Format::money($document->paid) }}</span></div>
    <div class="total-row"><span>Sisa tagihan</span><strong>{{ $document->outstanding === 0 ? 'Lunas' : App\Support\Format::money($document->outstanding) }}</strong></div>
</div>
@if($kind === 'quotation' && $document->official_unit_price)<p class="note">Tarif resmi acuan {{ App\Support\Format::money($document->official_unit_price) }} per pcs. Harga kesepakatan tercantum di rincian.</p>@endif
@if($document->specification)<div class="note"><strong>Spesifikasi Custom</strong><br>
@foreach($document->specification as $key=>$value){{ ['material'=>'Bahan','grammage'=>'Gramatur','dimensions'=>'Ukuran','print'=>'Cetakan','handle'=>'Tali','finishing'=>'Finishing'][$key] ?? $key }}: {{ $value }}<br>
@endforeach</div>
@endif
@if($document->notes)<div class="note"><strong>Catatan pesanan:</strong> {{ $document->notes }}</div>@endif
@if($document->outstanding > 0)
<div class="note">Status pembayaran: <strong>{{ $document->payment_label }}</strong>. Nota pesanan ini bukan bukti pembayaran lunas.<br>Dokumen ini diterbitkan secara elektronik oleh {{ App\Support\Settings::get('company_name', 'CV Paperbag Abadi') }} dan sah tanpa tanda tangan.</div>
@else
<div class="note"><strong>Terima kasih atas pesanan Anda.</strong><br>Status pembayaran: <strong>Lunas</strong>. Dokumen ini diterbitkan secara elektronik oleh {{ App\Support\Settings::get('company_name', 'CV Paperbag Abadi') }} dan sah tanpa tanda tangan.</div>
@endif
@elseif($kind==='purchase')
<div class="meta"><div><span class="label">Supplier</span><strong>{{ $document->supplier->name }}</strong><span class="muted">{{ $document->supplier->address }}<br>{{ $document->supplier->phone }}</span></div><div><span class="label">Informasi pembelian</span><strong>{{ $document->label }}</strong><span class="muted">Tanggal: {{ $document->created_at->format('d/m/Y') }}<br>Perkiraan tiba: {{ $document->expected_date->format('d/m/Y') }}</span></div></div><table><thead><tr><th>Bahan</th><th class="right">Jumlah</th><th class="right">Harga</th><th class="right">Subtotal</th></tr></thead><tbody>
@foreach($document->lines as $line)<tr><td>{{ $line->item->name }}<small>{{ $line->item->code }}</small></td><td class="right">{{ App\Support\Format::qty($line->quantity) }} {{ $line->item->unit }}</td><td class="right">{{ App\Support\Format::money($line->unit_price) }}</td><td class="right">{{ App\Support\Format::money(round($line->quantity*$line->unit_price)) }}</td></tr>
@endforeach</tbody></table><div class="totals"><div class="total-row grand"><span>Total PO</span><span>{{ App\Support\Format::money($document->total) }}</span></div></div><div class="note">Tujuan pengiriman: {{ App\Support\Settings::get('company_address') }}<br>Dasar kebutuhan: {{ $document->reason }}<br>Penerimaan akhir dihitung dari bahan yang lolos pemeriksaan. Barang ditolak menjadi kewajiban penggantian sampai dipenuhi atau ditutup resmi.</div><div class="signatures"><div>Kepala Gudang<strong>CV Paperbag Abadi</strong></div><div>Supplier<strong>{{ $document->supplier->name }}</strong></div></div>
@elseif($kind==='work')
<div class="meta"><div><span class="label">Produk & sumber</span><strong>{{ $document->productionRequest->item->name }}</strong><span class="muted">{{ $document->productionRequest->number }} · {{ ucfirst($document->productionRequest->type) }}<br>Target: {{ $document->quantity }} pcs</span></div><div><span class="label">Penugasan</span><strong>{{ $document->operator->name }}</strong><span class="muted">Mulai: {{ $document->start_date->format('d/m/Y') }}<br>Tenggat: {{ $document->due_date->format('d/m/Y') }}</span></div></div><h3>Kebutuhan bahan</h3><table><thead><tr><th>Kode</th><th>Bahan</th><th class="right">Jumlah</th><th>Satuan</th></tr></thead><tbody>
@foreach($document->materials as $m)<tr><td>{{ $m->item->code }}</td><td>{{ $m->item->name }}</td><td class="right">{{ App\Support\Format::qty($m->quantity) }}</td><td>{{ $m->item->unit }}</td></tr>
@endforeach</tbody></table><h3>Tahapan produksi</h3><table><thead><tr><th>Urutan</th><th>Tahap</th><th>Kontrol</th></tr></thead><tbody>
@foreach($document->stages as $stage)<tr><td>{{ $stage->position }}</td><td>{{ $stage->name }}</td><td>{{ $stage->requires_qc ? ($stage->is_final ? 'QC sebelum packing wajib' : 'QC setoran wajib') : 'Pencatatan hasil; tanpa QC' }}</td></tr>
@endforeach</tbody></table><div class="note">Standar mutu: {{ $document->quality_standard }}<br>Hasil baru boleh diterima Gudang setelah lolos QC final. Bahan dan hasil aktual wajib direkonsiliasi sebelum penutupan.</div>
@else
<div class="meta">
    <div><span class="label">Pelanggan</span><strong>{{ $document->order->customer_name }}</strong>
        @if($document->order->delivery_method !== 'pickup')<span class="muted">Penerima tujuan: {{ $document->recipient }}<br>{{ $document->order->address }}</span>@endif
    </div>
    <div><span class="label">Nomor pesanan</span><strong>{{ $document->order->number }}</strong><span class="muted">{{ $document->order->delivery_label }}
        @php $deliveryDue = $document->order->effectiveDueDate(); @endphp
        @if($deliveryDue)<br>{{ $document->order->date_label }}: {{ $deliveryDue->format('d/m/Y') }}@endif<br>
        @if($document->exists)
            {{ $document->label }} · Keluar {{ ($document->waktu_kirim ?? $document->created_at)->format('d/m/Y H:i') }}
        @else
            Tanggal pengeluaran: __________________
        @endif
        @if($document->nama_ekspedisi)<br>Ekspedisi {{ $document->nama_ekspedisi }}@endif
        @if($document->nama_kurir)<br>Kurir perusahaan: {{ $document->nama_kurir }}@endif
        @if($document->reference && $document->order->delivery_method !== 'pickup')
            <br>{{ $document->order->delivery_method === 'expedition' ? 'Nomor resi' : 'Referensi serah terima' }}: {{ $document->reference }}
        @endif
        @if($document->waktu_diterima)<br>Diterima {{ $document->diterima_oleh }} · {{ $document->waktu_diterima->format($document->dikonfirmasi_pada ? 'd/m/Y' : 'd/m/Y H:i') }}@endif
    </span></div>
</div>
<table><thead><tr><th>Produk / spesifikasi</th><th class="right">Jumlah keluar</th><th>Satuan</th></tr></thead><tbody>
@foreach($document->lines as $line)
@php
    $sjDetail = App\Support\SampleDeliveryProof::formatLineDetail($document->order, $line->orderLine);
@endphp
<tr><td><strong>{{ $line->orderLine->name }}</strong>@if($sjDetail)<small>{{ $sjDetail }}</small>@endif</td><td class="right">{{ App\Support\Format::qty($line->quantity) }}</td><td>{{ $line->orderLine->item?->unit ?: 'pcs' }}</td></tr>
@endforeach</tbody></table>
<div class="note">{{ $document->notes ?: 'Mohon periksa jumlah dan kondisi barang saat serah terima.' }}</div>
@php
    $warehouseSig = App\Support\SignatureStorage::dataUri($document->ttd_gudang_path);
    $receiverSig = App\Support\SignatureStorage::dataUri($document->ttd_penerima_path);
@endphp
@if($document->order->delivery_method === 'delivery')
    <table class="delivery-signatures" aria-label="Tanda tangan surat jalan">
        <thead><tr><th colspan="2" scope="colgroup">Saat barang keluar dari Gudang</th><th scope="col">Saat barang sampai tujuan</th></tr></thead>
        <tbody><tr>
            <td><strong>Petugas Gudang</strong><span class="signature-space">@if($warehouseSig)<img src="{{ $warehouseSig }}" alt="Tanda tangan Petugas Gudang" style="max-height:46px;max-width:160px;object-fit:contain">@endif</span>Nama: {{ $document->creator?->name ?? '________________' }}@if($document->waktu_kirim)<br><small>{{ $document->waktu_kirim->format('d/m/Y H:i') }}</small>@endif</td>
            <td><strong>Kurir perusahaan</strong><span class="signature-space"></span>Nama: {{ $document->nama_kurir ?: '__________________' }}</td>
            <td><strong>Pelanggan / penerima aktual</strong><span class="signature-space">@if($receiverSig)<img src="{{ $receiverSig }}" alt="Tanda tangan penerima" style="max-height:46px;max-width:160px;object-fit:contain">@endif</span>Nama: {{ $document->diterima_oleh ?: '__________________' }}<br>Tanggal: {{ $document->waktu_diterima ? $document->waktu_diterima->format('d/m/Y') : '__________________' }}</td>
        </tr></tbody>
    </table>
    <p>Kurir menyerahkan surat jalan yang telah ditandatangani ketiga pihak kepada Admin Penjualan untuk diunggah.</p>
@elseif($document->order->delivery_method === 'pickup')
    @php($pickupAuth = $document->order->pickupAuthorization())
    <table class="delivery-signatures" aria-label="Tanda tangan penyerahan">
        <thead><tr><th scope="col">Diterbitkan oleh</th><th scope="col">Diserahkan oleh</th><th scope="col">Diterima oleh</th></tr></thead>
        <tbody><tr>
            <td><strong>Admin Penjualan</strong><span class="signature-space"></span>Nama: {{ $pickupAuth?->data['issuer_name'] ?? $document->order->creator?->name ?? '__________________' }}@if($pickupAuth)<br><small>{{ $pickupAuth->created_at->format('d/m/Y H:i') }}</small>@endif</td>
            <td><strong>Petugas Gudang</strong><span class="signature-space">@if($warehouseSig)<img src="{{ $warehouseSig }}" alt="Tanda tangan Petugas Gudang" style="max-height:46px;max-width:160px;object-fit:contain">@endif</span>Nama: {{ $document->creator?->name ?? '________________' }}@if($document->waktu_kirim)<br><small>{{ $document->waktu_kirim->format('d/m/Y H:i') }}</small>@endif</td>
            <td><strong>Pelanggan atau perwakilan</strong><span class="signature-space">@if($receiverSig)<img src="{{ $receiverSig }}" alt="Tanda tangan penerima" style="max-height:46px;max-width:160px;object-fit:contain">@endif</span>Nama: {{ $document->diterima_oleh ?: '__________________' }}@if($document->dikonfirmasi_pada)<br><small>{{ $document->dikonfirmasi_pada->format('d/m/Y H:i') }}</small>@endif</td>
        </tr></tbody>
    </table>
@else
    <table class="delivery-signatures" aria-label="Tanda tangan surat jalan">
        <thead><tr><th scope="col">Diserahkan oleh</th><th scope="col">Diterima oleh</th></tr></thead>
        <tbody><tr>
            <td><strong>Petugas Gudang</strong><span class="signature-space">@if($warehouseSig)<img src="{{ $warehouseSig }}" alt="Tanda tangan Petugas Gudang" style="max-height:46px;max-width:160px;object-fit:contain">@endif</span>Nama: {{ $document->creator?->name ?? '________________' }}@if($document->waktu_kirim)<br><small>{{ $document->waktu_kirim->format('d/m/Y H:i') }}</small>@endif</td>
            <td><strong>Pihak ekspedisi</strong><span class="signature-space">@if($receiverSig)<img src="{{ $receiverSig }}" alt="Tanda tangan penerima" style="max-height:46px;max-width:160px;object-fit:contain">@endif</span>Nama: {{ $document->diterima_oleh ?: '__________________' }}@if($document->dikonfirmasi_pada)<br><small>{{ $document->dikonfirmasi_pada->format('d/m/Y H:i') }}</small>@endif</td>
        </tr></tbody>
    </table>
@endif
@endif
@endsection

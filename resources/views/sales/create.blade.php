@extends('layouts.app')
@section('title','Buat pesanan')
@section('content')
<a href="{{ route('orders.index') }}" class="back-link"><x-icon name="arrow"/>Kembali ke pesanan</a><div class="page-heading"><div><h1>Buat pesanan baru</h1><p>Satu pesanan untuk pembayaran, produksi, dan pemenuhan barang.</p></div></div>
@if($customers->isEmpty())<div class="alert alert-info">Tambahkan pelanggan terlebih dahulu. <a class="btn-link" href="{{ route('master.create','customers') }}">Tambah pelanggan <x-icon name="arrow"/></a></div>
@endif
<form method="post" action="{{ route('orders.store') }}" data-order-form data-deposit-percent="{{ App\Support\Settings::get('deposit_percent',50) }}"><x-token/>
<div class="form-layout"><div class="form-stack"><section class="form-panel"><div class="form-section-heading"><span class="section-number">01</span><div><h2>Pelanggan &amp; penyerahan</h2><p>Identitas dan alamat disimpan bersama transaksi ini.</p></div></div><div class="type-selector"><label><input type="radio" name="type" value="ready" 
@checked(old('type',request('type','ready'))==='ready')><x-icon name="box"/>Ready Stock</label><label><input type="radio" name="type" value="custom" 
@checked(old('type',request('type'))==='custom')><x-icon name="bag"/>Custom</label></div><div class="form-grid"><x-field label="Pelanggan" name="customer_id" :required="true"><select id="customer_id" name="customer_id" required data-customer-select data-select-search="Cari pelanggan"><option value="">Pilih pelanggan</option>
@foreach($customers as $customer)<option value="{{ $customer->id }}" data-address="{{ $customer->address }}" 
@selected(old('customer_id')==$customer->id)>{{ $customer->name }}</option>
@endforeach</select><a class="btn-link" href="{{ route('master.create','customers') }}">Tambah pelanggan</a></x-field><x-field label="Nama pesanan" name="title" placeholder="Contoh: Kemasan Kedai Kopi" :required="true"/><x-field label="Target selesai" name="due_date" type="date" :value="now()->addDays(7)->toDateString()" :required="true" min="{{ today()->toDateString() }}"/>
@include('sales.shipping-fields')
</div></section>
<section class="form-panel" data-order-type="ready"><div class="form-section-heading"><span class="section-number">02</span><div><h2>Produk &amp; jumlah</h2><p>Harga resmi dan ketersediaan langsung dari persediaan Gudang.</p></div></div><div data-repeater><div data-lines>
@foreach(old('lines',[['item_id'=>request('item_id'),'quantity'=>100]]) as $i=>$line)
<div class="line-row" data-line><x-field label="Produk katalog" name="lines[{{ $i }}][item_id]" :required="true"><select name="lines[{{ $i }}][item_id]" id="lines[{{ $i }}][item_id]" required data-select-search="Cari produk">
@foreach($products as $product)<option value="{{ $product->id }}" data-price="{{ $product->price }}" data-stock="{{ $product->available }}" data-weight="{{ $product->weight_kg ?? 0 }}"
@selected(($line['item_id'] ?? null)==$product->id)>{{ $product->name }}</option>
@endforeach</select><small data-stock-hint></small></x-field><x-field label="Jumlah (pcs)" name="lines[{{ $i }}][quantity]" type="number" :value="$line['quantity']" min="1" max="1000000" :required="true" data-quantity/><button type="button" class="icon-button" data-remove-line aria-label="Hapus produk"><x-icon name="close"/></button></div>
@endforeach</div><button type="button" class="add-row" data-add-line><x-icon name="plus"/>Tambah produk</button><template><div class="line-row" data-line><x-field label="Produk katalog" name="lines[0][item_id]" :required="true"><select name="lines[0][item_id]" id="lines[0][item_id]" required data-select-search="Cari produk">
@foreach($products as $product)<option value="{{ $product->id }}" data-price="{{ $product->price }}" data-stock="{{ $product->available }}" data-weight="{{ $product->weight_kg ?? 0 }}">{{ $product->name }}</option>
@endforeach</select><small data-stock-hint></small></x-field><x-field label="Jumlah (pcs)" name="lines[0][quantity]" type="number" value="1" min="1" max="1000000" :required="true" data-quantity/><button type="button" class="icon-button" data-remove-line aria-label="Hapus produk"><x-icon name="close"/></button></div></template></div></section>
<section class="form-panel" data-order-type="custom">
    <div class="form-section-heading"><span class="section-number">02</span><div><h2>Spesifikasi Custom</h2><p>Desain final dan bukti kesepakatan dicatat setelah draf disimpan.</p></div></div>
    @if(isset($queueSummary))
        <div class="inline-note" style="margin-bottom:16px">
            <strong>Antrean Produksi Bersama:</strong> {{ $queueSummary['total_queue'] }} antrean aktif · perkiraan mulai terdekat {{ $queueSummary['earliest_start']->translatedFormat('d M Y') }} (estimasi siap ± {{ $queueSummary['lead_days'] }} hari setelah DP).
            <a class="btn-link" href="{{ route('production.schedule') }}" style="margin-left:8px">Lihat jadwal produksi</a>
        </div>
    @endif
    <div class="form-grid">
        @include("sales.custom-reference")
        <div class="preset-row" data-custom-presets>
            <button type="button" class="preset-btn" data-preset='{"category":"Tas Kertas","material":"Kraft Paper","grammage":150,"dimensions":"25 × 12 × 32 cm","handle":"Tali kertas pilin","finishing":"Tanpa laminasi","weight_kg":"0.045"}'>Preset: Tas Kertas Kraft</button>
            <button type="button" class="preset-btn" data-preset='{"category":"Box & Kemasan","material":"Karton E-Flute / Duplex","grammage":250,"dimensions":"22 × 22 × 7 cm","handle":"Tanpa tali (tutup box)","finishing":"Die-cut lipat","weight_kg":"0.120"}'>Preset: Box &amp; Kardus</button>
            <button type="button" class="preset-btn" data-preset='{"category":"Spunbond / Furing","material":"Kain Spunbond / Furing","grammage":75,"dimensions":"30 × 10 × 38 cm","handle":"Tali kain press","finishing":"Sablon 1 warna","weight_kg":"0.055"}'>Preset: Tas Kain Spunbond</button>
        </div>
        <x-field label="Kategori produk Custom" name="category"><select name="category" id="custom-category">
            @foreach(App\Models\Item::CATEGORIES as $cat)<option value="{{ $cat }}" @selected(old('category','Tas Kertas')===$cat)>{{ $cat }}</option>@endforeach
        </select></x-field>
        <x-field label="Perkiraan berat / pcs (kg, opsional)" name="weight_kg" type="number" step="0.001" min="0" value="0.045"/>
        <x-field label="Bahan" name="specification[material]" value="Kraft Paper" :required="true"/>
        <x-field label="Gramatur (gsm)" name="specification[grammage]" type="number" value="150" min="50" max="600" :required="true"/>
        <x-field label="Ukuran P × L × T (cm)" name="specification[dimensions]" value="25 × 12 × 32 cm" :required="true"/>
        <x-field label="Cetakan &amp; warna" name="specification[print]" value="Logo 1 warna" :required="true"/>
        <x-field label="Jenis tali" name="specification[handle]" value="Tali kertas pilin" :required="true"/>
        <x-field label="Finishing" name="specification[finishing]" value="Tanpa laminasi" :required="true"/>
        <x-field label="Jumlah (pcs)" name="quantity" type="number" value="500" min="1" max="1000000" :required="true"/>
        <x-field label="Harga kesepakatan / pcs (Rp)" name="unit_price" type="number" :value="App\Support\Settings::get('custom_price',4000)" min="1" :required="true" hint="Mengikuti tarif dan batas negosiasi yang berlaku."/>
    </div>
</section>
<section class="form-panel"><x-field label="Catatan pesanan" name="notes" type="textarea" placeholder="Instruksi atau catatan tambahan (opsional)"/></section></div>
<aside class="form-panel summary-card"><h2>Ringkasan tagihan</h2>
<div class="summary-row"><span>Jumlah produk</span><strong data-total-qty>0 pcs</strong></div>
<div class="summary-row"><span>Estimasi berat total</span><strong data-total-weight>0 kg</strong></div>
<div class="summary-row"><span>Subtotal produk</span><strong data-product-subtotal>Rp0</strong></div>
<div class="summary-row"><span>Ongkos kirim</span><strong data-shipping-fee>Rp0</strong></div>
<div class="summary-row total"><span>Total tagihan</span><strong data-total>Rp0</strong></div>
<div class="summary-row"><span data-deposit-label>Pembayaran penuh</span><strong data-deposit>Rp0</strong></div>
<div class="summary-row" data-balance-row hidden><span>Pelunasan setelah DP minimum</span><strong data-balance>Rp0</strong></div>
@if(isset($queueSummary))
<div class="summary-row"><span>Estimasi antrean produksi</span><strong>{{ $queueSummary['earliest_start']->translatedFormat('d M Y') }}</strong></div>
@endif
<div class="summary-hint">Catat dana yang diterima dan sahkan pesanan pada halaman detail.</div><button class="btn btn-primary btn-block" type="submit" data-testid="pesanan-simpan">Simpan pesanan <x-icon name="arrow"/></button><a class="btn btn-outline btn-block" href="{{ route('orders.index') }}" style="margin-top:10px">Kembali</a></aside></div></form>
@endsection

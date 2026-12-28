
@extends('layouts.app')
@section('title','Buat pesanan')
@section('content')
<a href="{{ route('orders.index') }}" class="back-link"><x-icon name="arrow"/>Kembali ke pesanan</a><div class="page-heading"><div><h1>Buat pesanan baru</h1><p>Satu pesanan untuk pembayaran, produksi, dan pemenuhan barang.</p></div></div>
@if($customers->isEmpty())<div class="alert alert-info">Tambahkan pelanggan terlebih dahulu. <a class="btn-link" href="{{ route('master.create','customers') }}">Tambah pelanggan <x-icon name="arrow"/></a></div>
@endif
<form method="post" action="{{ route('orders.store') }}" data-order-form data-deposit-percent="{{ App\Support\Settings::get('deposit_percent',50) }}"
    data-restored-order="{{ session()->hasOldInput() ? '1' : '0' }}"><x-token/>
<div class="form-layout"><div class="form-stack"><section class="form-panel"><div class="form-section-heading"><span class="section-number">01</span><div><h2>Pelanggan & penyerahan</h2><p>Identitas dan alamat disimpan bersama transaksi ini.</p></div></div><div class="type-selector"><label><input type="radio" name="type" value="ready" 
@checked(old('type',request('type','ready'))==='ready')><x-icon name="box"/>Ready Stock</label><label><input type="radio" name="type" value="custom" 
@checked(old('type',request('type'))==='custom')><x-icon name="bag"/>Custom</label></div><div class="form-grid"><x-field label="Pelanggan" name="customer_id" :required="true"><select id="customer_id" name="customer_id" required data-customer-select data-select-search="Cari pelanggan"><option value="">Pilih pelanggan</option>
@foreach($customers as $customer)<option value="{{ $customer->id }}" data-address="{{ $customer->address }}" 
@selected(old('customer_id')==$customer->id)>{{ $customer->name }}</option>
@endforeach</select><a class="btn-link" href="{{ route('master.create','customers') }}">Tambah pelanggan</a></x-field>
<x-field label="Nama pesanan" name="title" maxlength="150" hint="Terisi dari produk atau pelanggan. Nama dapat disesuaikan."/>
<x-field label="Target selesai" name="due_date" type="date" :value="now()->addDays(7)->toDateString()" :required="true" min="{{ today()->toDateString() }}"/>
@include('sales.shipping-fields')
</div></section>
<section class="form-panel" data-order-type="ready">
    <div class="form-section-heading">
        <span class="section-number">02</span>
        <div><h2>Produk &amp; jumlah</h2><p>Harga dan ketersediaan mengikuti data persediaan perusahaan.</p></div>
    </div>
    <div data-repeater>
        <div data-lines>
            @foreach(old('lines', [['item_id' => request('item_id'), 'quantity' => 1]]) as $index => $line)
                @include('sales.ready-product-line', ['index' => $index, 'line' => $line])
            @endforeach
        </div>
        <button type="button" class="add-row" data-add-line><x-icon name="plus"/>Tambah produk</button>
        <template>@include('sales.ready-product-line', ['index' => 0, 'line' => ['quantity' => 1]])</template>
    </div>
</section>
<section class="form-panel" data-order-type="custom">
    <div class="form-section-heading"><span class="section-number">02</span><div><h2>Spesifikasi Custom</h2><p>Desain final dan bukti kesepakatan dicatat setelah draf disimpan.</p></div></div>
    <div class="form-grid">
        @include('sales.custom-reference')
        <x-field label="Bahan" name="specification[material]" maxlength="150" autocomplete="off" :required="true"/>
        <x-field label="Gramatur (gsm)" name="specification[grammage]" type="number" min="50" max="600" autocomplete="off" :required="true"/>
        <x-field label="Ukuran P × L × T (cm)" name="specification[dimensions]" maxlength="100" autocomplete="off" :required="true"/>
        <x-field label="Cetakan & warna" name="specification[print]" maxlength="200" autocomplete="off" :required="true"/>
        <x-field label="Jenis tali" name="specification[handle]" input-id="custom-handle" :required="true">
            @php($selectedHandle = old('specification.handle'))
            <select id="custom-handle" name="specification[handle]" required data-select-search="Cari jenis tali"
                @error('specification.handle') aria-invalid="true" aria-describedby="custom-handle-error" @enderror>
                <option value="">Pilih jenis tali</option>
                @foreach($handleOptions as $handle)
                    <option value="{{ $handle }}" @selected($selectedHandle === $handle)>{{ $handle }}</option>
                @endforeach
                @if(is_string($selectedHandle) && $selectedHandle !== '' && ! $handleOptions->containsStrict($selectedHandle))
                    <option value="{{ $selectedHandle }}" selected>{{ $selectedHandle }}</option>
                @endif
            </select>
            @if($handleOptions->isEmpty())<small>Jenis tali belum tersedia. Lengkapi master bahan atau standar produk.</small>@endif
        </x-field>
        <x-field label="Finishing" name="specification[finishing]" maxlength="200" autocomplete="off" :required="true"/>
        <x-field label="Jumlah (pcs)" name="quantity" type="number" value="500" min="1" max="1000000" :required="true"/>
        <div>
            <x-field label="Harga kesepakatan / pcs (Rp)" name="unit_price" type="number" :value="$customTariff"
                min="{{ $customPriceMinimum }}" step="1" :required="true"
                :hint="'Batas bawah sesuai kebijakan: '.App\Support\Format::money($customPriceMinimum).'/pcs. Harga di atas tarif standar ('.App\Support\Format::money($customTariff).') diperbolehkan sesuai spesifikasi.'"/>
            <p data-custom-price-error class="field-error" aria-live="polite" hidden></p>
        </div>
    </div>
</section>
<section class="form-panel"><x-field label="Catatan pesanan" name="notes" type="textarea" placeholder="Instruksi atau catatan tambahan (opsional)"/></section></div>
<aside class="form-panel summary-card"><h2>Ringkasan tagihan</h2>
<div class="summary-row"><span>Jumlah produk</span><strong data-total-qty>0 pcs</strong></div>
<div class="summary-row"><span>Subtotal produk</span><strong data-product-subtotal>Rp0</strong></div>
<div class="summary-row"><span>Ongkos kirim</span><strong data-shipping-fee>Rp0</strong></div>
<div class="summary-row total"><span>Total tagihan</span><strong data-total>Rp0</strong></div>
<div class="summary-row"><span data-deposit-label>Pembayaran penuh</span><strong data-deposit>Rp0</strong></div>
<div class="summary-row" data-balance-row hidden><span>Pelunasan setelah DP minimum</span><strong data-balance>Rp0</strong></div>
<div class="summary-hint">Catat dana yang diterima dan sahkan pesanan pada halaman detail.</div><button class="btn btn-primary btn-block" type="submit" data-testid="pesanan-simpan">Simpan pesanan <x-icon name="arrow"/></button><a class="btn btn-outline btn-block" href="{{ route('orders.index') }}" style="margin-top:10px">Kembali</a></aside></div></form>
@include('sales.ready-product-picker')
@endsection

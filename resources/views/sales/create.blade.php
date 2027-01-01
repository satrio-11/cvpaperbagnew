
@extends('layouts.app')
@section('title','Buat pesanan')
@section('content')
<a href="{{ route('orders.index') }}" class="back-link"><x-icon name="arrow"/>Kembali ke pesanan</a><div class="page-heading"><div><h1>Buat pesanan baru</h1><p>Satu pesanan untuk pembayaran, produksi, dan pemenuhan barang.</p></div></div>
@if($customers->isEmpty())<div class="alert alert-info">Tambahkan pelanggan terlebih dahulu. <a class="btn-link" href="{{ route('master.create','customers') }}">Tambah pelanggan <x-icon name="arrow"/></a></div>
@endif
<form method="post" action="{{ route('orders.store') }}" enctype="multipart/form-data" data-order-form data-deposit-percent="{{ App\Support\Settings::get('deposit_percent',50) }}"
    data-restored-order="{{ session()->hasOldInput() ? '1' : '0' }}"><x-token/>
<div class="form-layout"><div class="form-stack"><section class="form-panel"><div class="form-section-heading"><span class="section-number">01</span><div><h2>Pelanggan & penyerahan</h2><p>Identitas dan alamat disimpan bersama transaksi ini.</p></div></div><div class="type-selector"><label><input type="radio" name="type" value="ready" 
@checked(old('type',request('type','ready'))==='ready')><x-icon name="box"/>Ready Stock</label><label><input type="radio" name="type" value="custom" 
@checked(old('type',request('type'))==='custom')><x-icon name="bag"/>Custom</label></div><div class="form-grid"><x-field label="Pelanggan" name="customer_id" :required="true"><select id="customer_id" name="customer_id" required data-customer-select data-select-search="Cari pelanggan"><option value="">Pilih pelanggan</option>
@foreach($customers as $customer)<option value="{{ $customer->id }}" data-address="{{ $customer->address }}" 
@selected(old('customer_id')==$customer->id)>{{ $customer->name }}</option>
@endforeach</select><a class="btn-link" href="{{ route('master.create','customers') }}">Tambah pelanggan</a></x-field>
<x-field label="Nama pesanan" name="title" maxlength="150" hint="Terisi otomatis, dapat diubah."/>
@php
    $dateInputId = 'due_date';
    $dateDefaultCustom = now()->addDays(7)->toDateString();
    $dateDefaultDelivery = now()->addDay()->toDateString();
    $dateUserEdited = old('due_date') !== null || session()->hasOldInput() ? '1' : '0';
    $dateValue = old('due_date');
    $dateInvalid = $errors->has('due_date');
    $dateError = $errors->first('due_date');
    $orderDateField = view('sales.order-date-field', [
        'inputId' => $dateInputId,
        'fixedType' => null,
        'label' => 'Rencana pengambilan',
        'isRequired' => true,
        'value' => $dateValue,
        'defaultCustom' => $dateDefaultCustom,
        'defaultDelivery' => $dateDefaultDelivery,
        'userEdited' => $dateUserEdited,
        'hint' => 'Wajib diisi sesuai pilihan pelanggan.',
        'hasCapacityModal' => ! empty($capacityCalendar['weeks']),
        'error' => $dateInvalid ? $dateError : null,
    ])->render();
@endphp
@include('sales.shipping-fields', ['orderDateField' => $orderDateField])
</div>
</section>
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
    @php
        $selectedMaterial = old('specification.material');
        $selectedGrammage = old('specification.grammage');
        $selectedPrintType = old('specification.print_type');
        $selectedPrintColor = old('specification.print_color');
        $selectedFinishing = old('specification.finishing');
        $allGrammages = collect($materialGrammages)->flatten()->unique()->sort()->values();
        $activeGrammages = is_string($selectedMaterial) && isset($materialGrammages[$selectedMaterial])
            ? $materialGrammages[$selectedMaterial]
            : $allGrammages->all();
    @endphp
    <div class="form-grid" data-custom-spec-grid
        data-material-grammages="{{ json_encode($materialGrammages) }}"
        data-material-type-meta="{{ json_encode($materialTypeMeta ?? []) }}">
        <input type="hidden" name="material_source" value="master">
        @include('sales.custom-reference')
        <x-field label="Kategori produk" name="spec_category_filter" input-id="spec-category">
            <select id="spec-category" data-spec-category>
                <option value="">Semua kategori</option>
                <option value="paper">Paperbag</option>
                <option value="packaging">Box &amp; kemasan</option>
                <option value="fabric">Tas spunbond / kain</option>
            </select>
        </x-field>
        <x-field label="Bahan" name="specification[material]" input-id="spec-material" :required="true">
            <select id="spec-material" name="specification[material]" required data-spec-material
                @error('specification.material') aria-invalid="true" aria-describedby="spec-material-error" @enderror>
                <option value="">Pilih bahan</option>
                @foreach($materialGrammages as $materialName => $gsms)
                    @php
                        $matCat = $materialTypeMeta[$materialName]['category'] ?? 'paper';
                    @endphp
                    <option value="{{ $materialName }}"
                        data-category="{{ $matCat }}"
                        data-uses-handle="{{ $matCat === 'packaging' ? '0' : '1' }}"
                        @selected($selectedMaterial === $materialName)>{{ $materialName }}</option>
                @endforeach
                @if(is_string($selectedMaterial) && $selectedMaterial !== '' && ! array_key_exists($selectedMaterial, $materialGrammages))
                    <option value="{{ $selectedMaterial }}" selected>{{ $selectedMaterial }}</option>
                @endif
            </select>
        </x-field>
        <x-field label="Gramatur (gsm)" name="specification[grammage]" input-id="spec-grammage" :required="true">
            <select id="spec-grammage" name="specification[grammage]" required data-spec-grammage
                @error('specification.grammage') aria-invalid="true" aria-describedby="spec-grammage-error" @enderror>
                <option value="">Pilih gramatur</option>
                @foreach($activeGrammages as $gsm)
                    <option value="{{ $gsm }}" @selected((string) $selectedGrammage === (string) $gsm)>{{ $gsm }} gsm</option>
                @endforeach
                @if($selectedGrammage !== null && $selectedGrammage !== '' && ! in_array((int) $selectedGrammage, array_map('intval', $activeGrammages), true))
                    <option value="{{ $selectedGrammage }}" selected>{{ $selectedGrammage }} gsm</option>
                @endif
            </select>
        </x-field>
        <div class="full-width custom-dim-group">
            <span class="custom-group-label">Ukuran (cm) <span class="required">*</span></span>
            <div class="custom-dim-grid">
                <x-field label="Panjang (cm)" name="specification[length_cm]" input-id="spec-length-cm" type="number" min="0.1" max="500" step="0.1" placeholder="25" autocomplete="off" :required="true"/>
                <x-field label="Lebar (cm)" name="specification[width_cm]" input-id="spec-width-cm" type="number" min="0.1" max="500" step="0.1" placeholder="12" autocomplete="off" :required="true"/>
                <x-field label="Tinggi (cm)" name="specification[height_cm]" input-id="spec-height-cm" type="number" min="0.1" max="500" step="0.1" placeholder="32" autocomplete="off" :required="true"/>
            </div>
        </div>
        <x-field label="Jenis cetakan" name="specification[print_type]" input-id="spec-print-type" :required="true">
            <select id="spec-print-type" name="specification[print_type]" required
                @error('specification.print_type') aria-invalid="true" aria-describedby="spec-print-type-error" @enderror>
                <option value="">Pilih jenis cetakan</option>
                @foreach(\App\Support\CatalogReferenceSpec::DEFAULT_PRINT_TYPES as $printType)
                    <option value="{{ $printType }}" @selected($selectedPrintType === $printType)>{{ $printType }}</option>
                @endforeach
                @if(is_string($selectedPrintType) && $selectedPrintType !== '' && ! in_array($selectedPrintType, \App\Support\CatalogReferenceSpec::DEFAULT_PRINT_TYPES, true))
                    <option value="{{ $selectedPrintType }}" selected>{{ $selectedPrintType }}</option>
                @endif
            </select>
        </x-field>
        <x-field label="Warna cetak" name="specification[print_color]" input-id="spec-print-color">
            <select id="spec-print-color" name="specification[print_color]">
                <option value="">Pilih warna cetak (opsional)</option>
                @foreach(\App\Support\CatalogReferenceSpec::DEFAULT_PRINT_COLORS as $printColor)
                    <option value="{{ $printColor }}" @selected($selectedPrintColor === $printColor)>{{ $printColor }}</option>
                @endforeach
                @if(is_string($selectedPrintColor) && $selectedPrintColor !== '' && ! in_array($selectedPrintColor, \App\Support\CatalogReferenceSpec::DEFAULT_PRINT_COLORS, true))
                    <option value="{{ $selectedPrintColor }}" selected>{{ $selectedPrintColor }}</option>
                @endif
            </select>
        </x-field>
        <div data-custom-handle-field>
            <x-field label="Jenis tali" name="specification[handle]" input-id="custom-handle" :required="true">
                @php
                    $selectedHandle = old('specification.handle');
                @endphp
                <select id="custom-handle" name="specification[handle]" required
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
        </div>
        <div class="field custom-no-handle-note" data-no-handle-note hidden>
            <label>Jenis tali</label>
            <div class="inline-note">Kategori produk ini tidak menggunakan tali (otomatis: Tanpa tali).</div>
        </div>
        <x-field label="Finishing" name="specification[finishing]" input-id="spec-finishing" :required="true">
            <select id="spec-finishing" name="specification[finishing]" required
                @error('specification.finishing') aria-invalid="true" aria-describedby="spec-finishing-error" @enderror>
                <option value="">Pilih finishing</option>
                @foreach($finishings as $finishing)
                    <option value="{{ $finishing }}" @selected($selectedFinishing === $finishing)>{{ $finishing }}</option>
                @endforeach
                @if(is_string($selectedFinishing) && $selectedFinishing !== '' && ! in_array($selectedFinishing, $finishings, true))
                    <option value="{{ $selectedFinishing }}" selected>{{ $selectedFinishing }}</option>
                @endif
            </select>
        </x-field>
        <x-field label="Jumlah (pcs)" name="quantity" type="number" value="500" min="1" max="1000000" :required="true"/>
        <div>
            <x-field label="Harga kesepakatan / pcs (Rp)" name="unit_price" type="number" :value="$customTariff"
                min="{{ $customPriceMinimum }}" step="1" :required="true"
                :hint="'Batas bawah sesuai kebijakan: '.App\Support\Format::money($customPriceMinimum).'/pcs.'"/>
            <p data-custom-price-error class="field-error" aria-live="polite" hidden></p>
        </div>
    </div>
</section>
@include('sales.custom-design-references')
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
@if(! empty($capacityCalendar['weeks']))
    <x-dialog id="dialog-sales-capacity" title="Kapasitas produksi harian" class="dialog-wide">
        @php
            $calPages = array_chunk($capacityCalendar['weeks'], 2);
        @endphp
        <div class="sales-cap-box in-dialog" data-sales-cap-calendar>
            <div class="sales-cap-head">
                <div>
                    <span class="subtext">Beban terpakai / maks. {{ number_format($capacityCalendar['daily_capacity'], 0, ',', '.') }} pcs per hari · klik tanggal kerja untuk mengisi Target selesai.</span>
                </div>
                @if(count($calPages) > 1)
                    <div class="sales-cap-nav" role="group" aria-label="Navigasi minggu kapasitas">
                        <button type="button" class="btn btn-outline btn-sm" data-sales-cap-prev disabled aria-label="2 minggu sebelumnya">‹</button>
                        <span class="subtext" data-sales-cap-range>{{ $calPages[0][0]['days'][0]['day_num'].' '.$calPages[0][0]['days'][0]['month_short'] }} – {{ end($calPages[0][count($calPages[0]) - 1]['days'])['day_num'].' '.end($calPages[0][count($calPages[0]) - 1]['days'])['month_short'] }}</span>
                        <button type="button" class="btn btn-outline btn-sm" data-sales-cap-next aria-label="2 minggu berikutnya">›</button>
                    </div>
                @endif
            </div>
            @foreach($calPages as $pageIdx => $weeksChunk)
                @php
                    $firstDay = $weeksChunk[0]['days'][0];
                    $lastWeekDays = $weeksChunk[count($weeksChunk) - 1]['days'];
                    $lastDay = $lastWeekDays[count($lastWeekDays) - 1];
                    $pageRange = $firstDay['day_num'].' '.$firstDay['month_short'].' – '.$lastDay['day_num'].' '.$lastDay['month_short'];
                @endphp
                <div class="sales-cap-page" data-sales-cap-page="{{ $pageIdx }}" data-range-label="{{ $pageRange }}" @if($pageIdx > 0) hidden @endif>
                    @foreach($weeksChunk as $week)
                        <div class="sales-cap-grid">
                            @foreach($week['days'] as $day)
                                @php
                                    $disabledDay = ! $day['is_working'] || $day['is_past'];
                                @endphp
                                <button type="button"
                                    class="sales-cap-day is-{{ $day['tone'] }} {{ $day['is_today'] ? 'is-today' : '' }} {{ $day['is_past'] ? 'is-past' : '' }}"
                                    data-sales-cap-date="{{ $day['date_string'] }}"
                                    @if($disabledDay) disabled @endif
                                    title="{{ $day['is_working'] ? $day['day_short'].', '.$day['day_num'].' '.$day['month_short'].': '.number_format($day['used_qty'], 0, ',', '.').' / '.number_format($day['daily_capacity'], 0, ',', '.').' pcs' : 'Libur' }}">
                                    <div class="sales-cap-top">
                                        <span>{{ $day['day_short'] }}</span>
                                        @if($day['is_today'])
                                            <span class="week-today-dot">Hari ini</span>
                                        @else
                                            <small>{{ $day['month_short'] }}</small>
                                        @endif
                                    </div>
                                    <strong class="sales-cap-num">{{ $day['day_num'] }}</strong>
                                    @if(! $day['is_working'])
                                        <span class="sales-cap-foot">Libur</span>
                                    @else
                                        <div class="week-cap-bar" aria-hidden="true">
                                            <span class="week-cap-fill is-{{ $day['tone'] }}" style="width:{{ $day['pct'] }}%"></span>
                                        </div>
                                        <span class="sales-cap-foot tabular-nums">{{ number_format($day['used_qty'], 0, ',', '.') }} / {{ number_format($day['daily_capacity'], 0, ',', '.') }}</span>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            @endforeach
            <div class="cap-legend" aria-label="Keterangan warna kapasitas">
                <span><i class="cap-dot is-available"></i>Tersedia</span>
                <span><i class="cap-dot is-busy"></i>Padat ≥80%</span>
                <span><i class="cap-dot is-full"></i>Penuh</span>
                <span><i class="cap-dot is-overtime"></i>Lembur</span>
                <span><i class="cap-dot is-holiday"></i>Libur</span>
            </div>
        </div>
    </x-dialog>
@endif
@endsection

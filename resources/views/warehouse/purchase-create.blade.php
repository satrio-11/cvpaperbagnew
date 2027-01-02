@extends('layouts.app')
@section('title','Beli bahan')
@section('content')
<a class="back-link" href="{{ route('purchases.index') }}"><x-icon name="arrow"/>Kembali ke supplier</a>
<div class="page-heading">
    <div>
        <h1>Beli bahan</h1>
        @if($restockAll)<p>{{ count($lines) }} bahan di bawah minimum sudah terisi sampai target stok. Pilih supplier dan isi harganya.</p>@endif
    </div>
</div>
<form method="post" action="{{ route('purchases.store') }}" class="purchase-create-form" data-purchase-form data-confirm="Ajukan permintaan pembelian ini untuk ditinjau?">
    <x-token/>
    @if(old('recommendation_item_id', $recommendation ? $material->id : null))
        <input type="hidden" name="recommendation_item_id" value="{{ old('recommendation_item_id', $material?->id) }}">
    @endif
    <div class="form-stack">
        @if($recommendation)
            <div class="alert alert-info purchase-rec-strip">
                <x-icon name="box"/>
                <span>
                    <strong>Saran pembelian {{ $material->name }} {{ App\Support\Format::qty($recommendation['suggested']) }} {{ $material->unit }}</strong>
                    · Stok bebas {{ App\Support\Format::qty($material->available) }} {{ $material->unit }}
                    @if($recommendation['demand'] > 0) · Kebutuhan SPK {{ App\Support\Format::qty($recommendation['demand']) }} {{ $material->unit }}@endif
                    @if($recommendation['pending'] > 0) · Pengajuan aktif {{ App\Support\Format::qty($recommendation['pending']) }} {{ $material->unit }}@endif
                    @if($recommendation['ordered'] > 0) · PO aktif {{ App\Support\Format::qty($recommendation['ordered']) }} {{ $material->unit }}@endif
                    @if($recommendation['deadline_gap'] > 0) · <strong class="text-red">Periksa tenggat SPK</strong>@endif
                </span>
            </div>
        @endif

        @if($errors->has('operation'))
            <div class="alert alert-danger" role="alert">{{ $errors->first('operation') }}</div>
        @endif

        <section class="form-panel">
            <div class="form-section-heading"><div><h2>Informasi pembelian</h2></div></div>
            <div class="purchase-header-grid">
                <x-field label="Supplier" name="supplier_id" :required="true">
                    <select name="supplier_id" id="supplier_id" required>
                        <option value="">Pilih supplier</option>
                        @foreach($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected(old('supplier_id', $supplierId) == $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                    @can('warehouse.manage')<a class="btn-link" href="{{ route('master.create', 'suppliers') }}">Tambah supplier</a>@endcan
                </x-field>
                <x-field label="Perkiraan tiba" name="expected_date" type="date" :value="today()->addDays(3)->toDateString()" :required="true"/>
                <x-field label="Kanal pengiriman PO" name="channel">
                    <select name="channel" id="channel">
                        @foreach(['WhatsApp', 'Email', 'Tatap muka'] as $channel)
                            <option @selected(old('channel') === $channel)>{{ $channel }}</option>
                        @endforeach
                    </select>
                </x-field>
            </div>
            <div class="section-gap">
                <x-field label="Catatan (opsional)" name="reason" type="textarea" rows="2" placeholder="Mis. kebutuhan mendesak atau alasan tambahan bila pasokan aktif sudah tersedia" :value="old('reason')"/>
            </div>
        </section>

        <section class="form-panel">
            <div class="form-section-heading"><div><h2>Bahan yang dipesan</h2></div></div>
            <div data-repeater>
                <div data-lines>
                    @foreach(old('lines', $lines) as $i => $line)
                        <div class="line-row purchase-row" data-line>
                            <div class="purchase-col-item">
                                <x-field label="Bahan dan satuan" name="lines[{{ $i }}][item_id]" :required="true">
                                    <select name="lines[{{ $i }}][item_id]" id="lines[{{ $i }}][item_id]" required>
                                        <option value="">Pilih bahan</option>
                                        @foreach($materials as $m)
                                            <option value="{{ $m->id }}" @selected(($line['item_id'] ?? null) == $m->id)>{{ $m->name }} ({{ $m->unit }})</option>
                                        @endforeach
                                    </select>
                                </x-field>
                            </div>
                            <div class="purchase-col-qty">
                                <x-field label="Jumlah" name="lines[{{ $i }}][quantity]" type="number" :value="$line['quantity'] ?? null" min="0.001" step="0.001" :required="true" data-po-qty/>
                            </div>
                            <div class="purchase-col-price">
                                <x-field label="Harga satuan (Rp)" name="lines[{{ $i }}][unit_price]" type="number" :value="$line['unit_price'] ?? null" min="1" placeholder="0" :required="true" data-po-price/>
                            </div>
                            <div class="purchase-col-subtotal">
                                <span class="purchase-subtotal-label">Subtotal</span>
                                <strong class="purchase-subtotal-value tabular-nums" data-po-subtotal>Rp0</strong>
                            </div>
                            <button type="button" class="icon-button purchase-line-remove" data-remove-line aria-label="Hapus bahan"><x-icon name="close"/></button>
                        </div>
                    @endforeach
                </div>
                <button type="button" class="add-row" data-add-line><x-icon name="plus"/>Tambah bahan</button>
                <template>
                    <div class="line-row purchase-row" data-line>
                        <div class="purchase-col-item">
                            <x-field label="Bahan dan satuan" name="lines[0][item_id]" :required="true">
                                <select name="lines[0][item_id]" id="lines[0][item_id]" required>
                                    <option value="">Pilih bahan</option>
                                    @foreach($materials as $m)
                                        <option value="{{ $m->id }}">{{ $m->name }} ({{ $m->unit }})</option>
                                    @endforeach
                                </select>
                            </x-field>
                        </div>
                        <div class="purchase-col-qty">
                            <x-field label="Jumlah" name="lines[0][quantity]" type="number" min="0.001" step="0.001" :required="true" data-po-qty/>
                        </div>
                        <div class="purchase-col-price">
                            <x-field label="Harga satuan (Rp)" name="lines[0][unit_price]" type="number" min="1" placeholder="0" :required="true" data-po-price/>
                        </div>
                        <div class="purchase-col-subtotal">
                            <span class="purchase-subtotal-label">Subtotal</span>
                            <strong class="purchase-subtotal-value tabular-nums" data-po-subtotal>Rp0</strong>
                        </div>
                        <button type="button" class="icon-button purchase-line-remove" data-remove-line aria-label="Hapus bahan"><x-icon name="close"/></button>
                    </div>
                </template>
            </div>
            <div class="purchase-total-bar">
                <span>Total pembelian</span>
                <strong class="tabular-nums" data-po-total>Rp0</strong>
            </div>
        </section>

        <div class="form-actions">
            <a class="btn btn-outline" href="{{ route('purchases.index') }}">Batal</a>
            <button class="btn btn-primary">Ajukan permintaan <x-icon name="arrow"/></button>
        </div>
    </div>
</form>
@endsection

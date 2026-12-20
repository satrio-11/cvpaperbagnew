@extends('layouts.app')
@section('title','Buat pengadaan')
@section('content')
<a class="back-link" href="{{ route('purchases.index') }}"><x-icon name="arrow"/>Kembali ke pengadaan</a>
<div class="page-heading"><div><h1>Ajukan permintaan barang</h1><p>Catat kebutuhan bahan untuk ditinjau oleh Asisten Pimpinan.</p></div></div>
<form method="post" action="{{ route('purchases.store') }}" data-confirm="Ajukan permintaan barang ini untuk ditinjau?">
    <x-token/>
    @if(old('recommendation_item_id',$recommendation ? $material->id : null))
        <input type="hidden" name="recommendation_item_id" value="{{ old('recommendation_item_id',$material?->id) }}">
    @endif
    <div class="form-layout">
        <div class="form-stack">
            @if($recommendation)
                <div class="alert alert-info"><x-icon name="box"/><span>
                    Saran pembelian {{ $material->name }} {{ App\Support\Format::qty($recommendation['suggested']) }} {{ $material->unit }}.
                    @if($recommendation['pending'] > 0)Pengajuan aktif {{ App\Support\Format::qty($recommendation['pending']) }} {{ $material->unit }}. @endif
                    @if($recommendation['ordered'] > 0)PO aktif {{ App\Support\Format::qty($recommendation['ordered']) }} {{ $material->unit }}. @endif
                    @if($recommendation['deadline_gap'] > 0)Periksa jadwal kedatangan terhadap tenggat SPK. @endif
                </span></div>
            @endif
            <section class="form-panel">
                <div class="form-section-heading"><div><h2>Supplier dan kebutuhan</h2></div></div>
                <div class="form-grid">
                    <x-field label="Supplier" name="supplier_id" :required="true">
                        <select name="supplier_id" id="supplier_id" required data-select-search="Cari supplier">
                            <option value="">Pilih supplier</option>
                            @foreach($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected(old('supplier_id',$material?->supplier_id)==$supplier->id)>{{ $supplier->name }}</option>@endforeach
                        </select>
                        @can('warehouse.manage')<a class="btn-link" href="{{ route('master.create','suppliers') }}">Tambah supplier</a>@endcan
                    </x-field>
                    <x-field label="Perkiraan tiba" name="expected_date" type="date" :value="today()->addDays(3)->toDateString()" :required="true"/>
                    <x-field label="Sumber SPK (opsional)" name="work_order_id">
                        <select name="work_order_id" id="work_order_id" data-select-search="Cari nomor SPK"><option value="">Kebutuhan stok / manual</option>
                            @foreach($works as $w)<option value="{{ $w->id }}" @selected(old('work_order_id',$work)==$w->id)>{{ $w->number }}</option>@endforeach
                        </select>
                    </x-field>
                    <x-field label="Kanal pengiriman PO" name="channel">
                        <select name="channel" id="channel">@foreach(['WhatsApp','Email','Tatap muka'] as $channel)<option @selected(old('channel')===$channel)>{{ $channel }}</option>@endforeach</select>
                    </x-field>
                </div>
                <x-field label="Alasan / referensi kebutuhan" name="reason" type="textarea" :value="$reason" :required="true"/>
                <details class="accordion" @if($errors->hasAny(['operation','supply_override']) || old('supply_override')) open @endif>
                    <summary>Alasan pengajuan tambahan</summary>
                    <div class="accordion-content">
                        <x-field label="Pertimbangan ketika pasokan aktif sudah tersedia" name="supply_override" type="textarea" minlength="10" maxlength="2000"/>
                        <p class="inline-note">Isi ketika jumlah melampaui saran dengan PO atau pengajuan aktif, atau ketika saran sudah berubah menjadi nol.</p>
                    </div>
                </details>
            </section>
            <section class="form-panel">
                <div class="form-section-heading"><div><h2>Bahan yang dipesan</h2><p>Jumlah yang lolos pemeriksaan mengurangi sisa kewajiban supplier.</p></div></div>
                <div data-repeater><div data-lines>
                    @foreach(old('lines',[['item_id'=>$material?->id,'quantity'=>$quantity,'unit_price'=>null]]) as $i=>$line)
                        <div class="line-row purchase-row" data-line>
                            <x-field label="Bahan dan satuan" name="lines[{{ $i }}][item_id]">
                                <select name="lines[{{ $i }}][item_id]" id="lines[{{ $i }}][item_id]" required data-select-search="Cari bahan"><option value="">Pilih bahan</option>
                                    @foreach($materials as $m)<option value="{{ $m->id }}" @selected(($line['item_id'] ?? null)==$m->id)>{{ $m->name }} ({{ $m->unit }})</option>@endforeach
                                </select>
                            </x-field>
                            <x-field label="Jumlah" name="lines[{{ $i }}][quantity]" type="number" :value="$line['quantity'] ?? null" min="0.001" step="0.001" :required="true"/>
                            <x-field label="Harga satuan (Rp)" name="lines[{{ $i }}][unit_price]" type="number" :value="$line['unit_price'] ?? null" min="1" :required="true"/>
                            <button type="button" class="icon-button" data-remove-line aria-label="Hapus bahan"><x-icon name="close"/></button>
                        </div>
                    @endforeach
                </div>
                <button type="button" class="add-row" data-add-line><x-icon name="plus"/>Tambah bahan</button>
                <template>
                    <div class="line-row purchase-row" data-line>
                        <x-field label="Bahan dan satuan" name="lines[0][item_id]">
                            <select name="lines[0][item_id]" id="lines[0][item_id]" required data-select-search="Cari bahan"><option value="">Pilih bahan</option>
                                @foreach($materials as $m)<option value="{{ $m->id }}">{{ $m->name }} ({{ $m->unit }})</option>@endforeach
                            </select>
                        </x-field>
                        <x-field label="Jumlah" name="lines[0][quantity]" type="number" min="0.001" step="0.001" :required="true"/>
                        <x-field label="Harga satuan (Rp)" name="lines[0][unit_price]" type="number" min="1" :required="true"/>
                        <button type="button" class="icon-button" data-remove-line aria-label="Hapus bahan"><x-icon name="close"/></button>
                    </div>
                </template></div>
            </section>
        </div>
        <aside class="form-panel summary-card">
            <h2>Dari permintaan ke stok</h2>
            <div class="timeline">
                <div class="timeline-item"><span class="timeline-dot"></span><div><strong>Persetujuan Asisten</strong><p>Asisten memutuskan permintaan dan mencatat pengiriman PO ke supplier.</p></div></div>
                <div class="timeline-item"><span class="timeline-dot"></span><div><strong>Penerimaan Gudang</strong><p>Petugas mencatat jumlah lolos dan ditolak. Jumlah lolos masuk ke stok.</p></div></div>
            </div>
            <a class="btn btn-outline btn-block" href="{{ route('purchases.index') }}">Batal</a>
            <button class="btn btn-primary btn-block section-gap">Ajukan permintaan <x-icon name="arrow"/></button>
        </aside>
    </div>
</form>
@endsection

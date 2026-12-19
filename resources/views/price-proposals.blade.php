@extends('layouts.app')
@section('title', 'Pengajuan harga')
@section('content')
<div class="page-heading"><div><h1>Pengajuan harga</h1><p>Harga baru berlaku setelah Pimpinan menyetujui pengajuan.</p></div></div>

@can('price-proposals.create')
<form class="form-panel section-gap" method="post" action="{{ route('price-proposals.store') }}">
    <x-token/>
    <div class="compact-form">
        <x-field label="Produk atau tarif" name="item_id">
            <select id="item_id" name="item_id">
                <option value="">Tarif dasar Custom · {{ App\Support\Format::money(App\Support\Settings::get('custom_price',4000)) }}</option>
                @foreach($products as $product)
                <option value="{{ $product->id }}" @selected(old('item_id') == $product->id)>{{ $product->name }} · {{ App\Support\Format::money($product->price) }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Usulan harga / pcs (Rp)" name="price" type="number" min="1" max="100000000" :required="true"/>
        <div class="full-width"><x-field label="Alasan perubahan" name="reason" type="textarea" :required="true"/></div>
        <div><button class="btn btn-primary">Ajukan ke Pimpinan</button></div>
    </div>
</form>
@endcan

<div class="work-list section-gap">
@forelse($proposals as $proposal)
    <section class="form-panel">
        <div class="work-card-top">
            <div>
                <h3>{{ $proposal->item?->name ?? 'Tarif dasar Custom' }}</h3>
                <p class="subtext">{{ $proposal->author->name }} · {{ $proposal->created_at->format('d/m/Y H:i') }}</p>
            </div>
            <x-badge :value="['pending'=>'Menunggu keputusan','approved'=>'Disetujui','rejected'=>'Ditolak'][$proposal->status]"/>
        </div>
        <div class="summary-row"><span>Harga acuan</span><strong>{{ App\Support\Format::money($proposal->previous_price) }} / pcs</strong></div>
        <div class="summary-row"><span>Harga usulan</span><strong>{{ App\Support\Format::money($proposal->proposed_price) }} / pcs</strong></div>
        <p class="inline-note section-gap">{{ $proposal->reason }}</p>
        @if($proposal->reviewer)
        <p class="section-gap">{{ $proposal->reviewer->name }} · {{ $proposal->decision_note }}</p>
        @endif
        @can('price-proposals.decide')
        @if($proposal->status === 'pending')
        <form class="section-gap" method="post" action="{{ route('price-proposals.decide',$proposal) }}">
            <x-token/>
            <x-field label="Catatan keputusan" name="note" :required="true"/>
            <div class="heading-actions section-gap">
                <button class="btn btn-primary" name="decision" value="accept">Setujui harga</button>
                <button class="btn btn-outline" name="decision" value="reject">Tolak usulan</button>
            </div>
        </form>
        @endif
        @endcan
    </section>
@empty
    <section class="panel"><x-empty title="Belum ada pengajuan harga" description="Usulan harga yang diajukan Asisten Pimpinan akan muncul di sini."/></section>
@endforelse
</div>
{{ $proposals->links() }}
@endsection

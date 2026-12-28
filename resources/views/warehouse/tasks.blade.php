
@extends('layouts.app')
@section('title', ['in'=>'Barang masuk','out'=>'Barang keluar','returns'=>'Retur pelanggan'][$group])
@section('content')
<div class="page-heading"><div><h1>@yield('title')</h1><p>Konfirmasi pergerakan barang berdasarkan pesanan, SPK, atau PO sumber.</p></div>
@if($group === 'in')<div class="heading-actions">
    <a class="btn btn-outline" href="{{ route('purchases.index') }}"><x-icon name="truck"/>Penerimaan supplier</a>
    <a class="btn btn-outline" href="{{ route('warehouse.tasks',['group'=>'out']) }}#pengiriman"><x-icon name="bag"/>Pesanan pelanggan</a>
</div>@endif
</div>
<nav class="tabs panel section-gap" aria-label="Pekerjaan gudang">
@foreach(['in'=>'Barang masuk','out'=>'Barang keluar','returns'=>'Retur pelanggan'] as $tab=>$label)
<a class="tab {{ $group===$tab ? 'active' : '' }}" href="{{ route('warehouse.tasks',$tab==='in' ? [] : ['group'=>$tab]) }}">{{ $label }}</a>
@endforeach
</nav>
<div class="summary-strip section-gap">
    @if($group === 'in')
        <div class="summary-kpi"><small>Hasil Produksi (STH)</small><strong>{{ $outputs->count() }} SPK</strong><span class="subtext">Lolos final menunggu terima fisik</span></div>
        <div class="summary-kpi"><small>Sisa Material (SRB)</small><strong>{{ $materialReturns->count() }} dok.</strong><span class="subtext">Pengembalian sisa bahan layak</span></div>
        <div class="summary-kpi"><small>Rekonsiliasi SPK</small><strong>{{ $returns->count() }} item</strong><span class="subtext">Selisih bahan siap ditinjau</span></div>
    @elseif($group === 'out')
        <div class="summary-kpi"><small>Pesanan Pelanggan</small><strong>{{ $orders->count() }} SO</strong><span class="subtext">Pesanan teralokasi siap keluar</span></div>
        <div class="summary-kpi"><small>Bahan SPK Menunggu</small><strong>{{ $materials->count() }} baris</strong><span class="subtext">Kebutuhan awal &amp; tambahan SPK</span></div>
    @else
        <div class="summary-kpi"><small>Riwayat Penyerahan</small><strong>{{ $orders->total() }} SO</strong><span class="subtext">Surat jalan yang dapat diretur</span></div>
    @endif
</div>
@if($group === 'out')
<section class="panel section-gap" id="pengiriman">
    <div class="panel-header"><div><h2>Penyerahan pesanan pelanggan</h2><p>Ready Stock muncul setelah Penjualan mengesahkan pesanan. Pesanan siap diserahkan tampil lebih dahulu.</p></div></div>
    <x-filter-bar :action="route('warehouse.tasks').'#pengiriman'" :reset="request()->filled('q') ? route('warehouse.tasks',['group'=>'out']).'#pengiriman' : null" :count="$orders->count().' pesanan'" label="Cari pesanan untuk diserahkan">
        <input type="hidden" name="group" value="out">
        <x-search-input label="Nomor pesanan atau pelanggan" placeholder="Nomor atau pelanggan" :value="request('q')"/>
    </x-filter-bar>
    <div class="table-wrap"><table class="outbound-order-table" role="table">
        <thead role="rowgroup"><tr role="row"><th role="columnheader">Pesanan / produk</th><th role="columnheader">Pelanggan</th><th role="columnheader" class="text-right">Teralokasi</th><th role="columnheader">Status penyerahan</th><th role="columnheader">Metode</th><th role="columnheader" class="text-right">Tindakan</th></tr></thead>
        <tbody role="rowgroup">
        @forelse($orders as $order)
            @php
                $readyToShip = $order->outstanding === 0 && $order->available_to_ship > 0;
                $inTransit = $order->shipments->contains(fn ($shipment) => $shipment->awaiting_receipt);
                $detail = route('orders.show',['order'=>$order,'list'=>['group'=>'out'] + request()->only('q')]);
            @endphp
            <tr role="row" class="outbound-order">
                <td role="cell"><a class="document-link" href="{{ $detail }}#pengiriman">{{ $order->number }}</a><span class="subtext">{{ $order->lines->pluck('name')->join(', ') }}</span></td>
                <td role="cell" class="outbound-customer">{{ $order->customer_name }}</td>
                <td role="cell" class="text-right"><span class="outbound-mobile-label">Teralokasi </span>{{ App\Support\Format::qty($order->available_to_ship) }} pcs</td>
                <td role="cell"><x-badge :value="$readyToShip ? 'Siap diserahkan' : ($inTransit ? 'Dikirim' : ($order->outstanding > 0 ? 'Menunggu pelunasan' : 'Menunggu alokasi'))"/>
                    @if($readyToShip && $inTransit)<span class="subtext">Ada pengiriman menunggu penerimaan</span>@endif
                </td>
                <td role="cell">{{ $order->delivery_label }}</td>
                <td role="cell" class="text-right"><a class="btn btn-outline btn-sm" href="{{ $detail }}{{ ! $readyToShip && $inTransit ? '#retur-pelanggan' : '#pengiriman' }}">{{ $readyToShip && auth()->user()->can('sales.ship') ? 'Serahkan pesanan' : 'Lihat status' }}</a></td>
            </tr>
        @empty
            <tr role="row"><td role="cell" colspan="6"><x-empty title="Tidak ada pesanan yang sesuai" :description="request()->filled('q') ? 'Periksa nomor pesanan atau nama pelanggan.' : 'Pesanan muncul setelah disahkan oleh Penjualan.'" icon="bag"/></td></tr>
        @endforelse
        </tbody>
    </table></div>
</section>
<section class="panel section-gap"><div class="panel-header"><div><h2>Serahkan bahan ke produksi</h2><p>Penyerahan dapat dilakukan bertahap sesuai ketersediaan.</p></div><span class="count-pill">{{ $materials->count() }}</span></div><div class="table-wrap"><table><thead><tr><th>SPK</th><th>Bahan</th><th>Kebutuhan / diserahkan</th><th>Tersedia</th><th>Tindakan</th></tr></thead><tbody>
@forelse($materials as $m)<tr><td><a class="document-link" href="{{ route('production.show',$m->workOrder) }}">{{ $m->workOrder->number }}</a></td><td>{{ $m->item->name }}</td><td>{{ App\Support\Format::qty($m->quantity) }} / {{ App\Support\Format::qty($m->issued) }} {{ $m->item->unit }}<span class="subtext">Awal {{ App\Support\Format::qty($m->initial) }} · tambahan {{ App\Support\Format::qty($m->quantity-$m->initial) }}</span></td><td><strong>{{ App\Support\Format::qty($m->item->available) }}</strong></td><td>
@if($m->initial_remaining > 0)
    <span class="subtext">Bahan awal · sisa {{ App\Support\Format::qty($m->initial_remaining) }} {{ $m->item->unit }}</span>
    @include('warehouse.material-issue',['issueUrl'=>route('warehouse.material',[$m,'issue']),'quantity'=>$m->initial_remaining,'item'=>$m->item])
@endif
@foreach($m->additions->filter(fn ($addition) => $addition->remaining > 0) as $addition)
    <div class="table-actions" style="margin-top:6px">
        <button type="button" class="btn btn-outline btn-sm" data-dialog-open="wh-add-dialog-{{ $addition->id }}">
            {{ App\Models\MaterialAddition::REASONS[$addition->reason] }} · {{ App\Support\Format::qty($addition->remaining) }} {{ $m->item->unit }}
        </button>
    </div>
@endforeach
@if($m->item->available < $m->quantity-$m->issued)
<span class="subtext text-red">Kurang {{ App\Support\Format::qty($m->quantity-$m->issued-$m->item->available) }} {{ $m->item->unit }}</span>
@if(($purchasePlans->get($m->item_id)['suggested'] ?? 0) > 0 && auth()->user()->can('purchase.request'))
    <a class="btn-link section-gap" href="{{ route('purchases.create',['item_id'=>$m->item_id,'recommendation'=>1]) }}">Ajukan pembelian <x-icon name="arrow"/></a>
@else
    <a class="btn-link section-gap" href="{{ route('inventory.show',$m->item) }}#rencana-pasokan">Lihat rencana pasokan <x-icon name="arrow"/></a>
@endif
@endif</td></tr>
@empty<tr><td colspan="5"><x-empty title="Tidak ada bahan menunggu penyerahan" description="Kebutuhan bahan muncul dari SPK yang diterbitkan."/></td></tr>
@endforelse</tbody></table></div>
@foreach($materials as $m)
    @foreach($m->additions->filter(fn ($addition) => $addition->remaining > 0) as $addition)
        <x-dialog :id="'wh-add-dialog-'.$addition->id" :title="'Serahkan Bahan Tambahan · '.$m->workOrder->number">
            <div class="form-stack">
                <p class="inline-note">
                    <strong>{{ $m->item->name }}</strong> · {{ App\Models\MaterialAddition::REASONS[$addition->reason] }} · {{ $addition->stage->name }}{{ $addition->qc_submission_id ? ' · QC #'.$addition->qc_submission_id : '' }}
                    @if($addition->notes)<br>{{ $addition->notes }}@endif
                </p>
                @if($m->initial_remaining > 0)
                    <p class="subtext text-red">Serahkan bahan awal terlebih dahulu sebelum mengeluarkan tambahan ini.</p>
                @else
                    @include('warehouse.material-issue',['issueUrl'=>route('warehouse.material.addition',$addition),'quantity'=>$addition->remaining,'item'=>$m->item])
                @endif
            </div>
        </x-dialog>
    @endforeach
@endforeach
</section>
@endif
@if($group === 'in')
<section class="panel" style="margin-bottom:23px"><div class="panel-header"><div><h2>Terima hasil produksi</h2><p>Hanya hasil lolos QC final yang boleh masuk persediaan.</p></div><span class="count-pill">{{ $outputs->count() }}</span></div><div class="table-wrap"><table><thead><tr><th>SPK / produk</th><th>Jenis</th><th>Lolos final</th><th>Sudah diterima</th><th></th></tr></thead><tbody>
@forelse($outputs as $w)<tr><td><a class="document-link" href="{{ route('production.show',$w) }}">{{ $w->number }}</a><span class="subtext">{{ $w->productionRequest->item->name }}</span></td><td>{{ ucfirst($w->productionRequest->type) }}</td><td>{{ $w->final_passed }} pcs</td><td>{{ $w->received }} pcs</td><td><a class="btn btn-primary btn-sm" href="{{ route('production.show',$w) }}">Terima hasil <x-icon name="arrow"/></a></td></tr>
@empty<tr><td colspan="5"><x-empty title="Tidak ada hasil menunggu penerimaan" description="Hasil yang lolos QC final akan muncul di sini." icon="check"/></td></tr>
@endforelse</tbody></table></div></section>
<section class="panel section-gap"><div class="panel-header"><div><h2>Pengembalian sisa bahan (SRB) dari Produksi</h2><p>Stok Gudang baru bertambah setelah petugas mencatat konfirmasi fisik pada dokumen SRB.</p></div><span class="count-pill">{{ $materialReturns->count() }}</span></div><div class="table-wrap"><table><thead><tr><th>Dokumen SRB / SPK</th><th>Pengaju</th><th>Bahan &amp; sisa diajukan</th><th></th></tr></thead><tbody>
@forelse($materialReturns as $srb)
<tr><td><a class="document-link" href="{{ route('returns.show',$srb) }}">{{ $srb->number }}</a><span class="subtext">{{ $srb->workOrder->number }}</span></td><td>{{ $srb->creator->name }}</td><td>@foreach($srb->lines->where('remaining','>',0) as $srbLine)<span class="subtext">{{ $srbLine->requirement->item->name }} · {{ App\Support\Format::qty($srbLine->remaining) }} {{ $srbLine->requirement->item->unit }}</span>@endforeach</td><td><a class="btn btn-primary btn-sm" href="{{ route('returns.show',$srb) }}">Konfirmasi terima</a></td></tr>
@empty<tr><td colspan="4"><x-empty title="Tidak ada SRB menunggu konfirmasi" description="Dokumen SRB dari Produksi/Operator akan muncul di sini."/></td></tr>
@endforelse</tbody></table></div></section>
<section class="panel"><div class="panel-header"><h2>Penerimaan kembali sisa bahan SPK (rekonsiliasi)</h2></div><div class="table-wrap">
<table><thead><tr><th>SPK</th><th>Bahan</th><th>Selisih pencatatan</th><th></th></tr></thead><tbody>
@forelse($returns as $material)
<tr><td>{{ $material->workOrder->number }}</td><td>{{ $material->item->name }}</td><td>{{ App\Support\Format::qty($material->unreconciled) }} {{ $material->item->unit }}</td><td><a class="btn-link" href="{{ route('production.show',$material->workOrder) }}#realisasi-bahan">Buka penyelesaian SPK</a></td></tr>
@empty<tr><td colspan="4"><x-empty title="Belum ada sisa bahan untuk ditinjau" description="SPK yang sudah menyerahkan hasil dengan selisih bahan tampil di sini."/></td></tr>
@endforelse</tbody></table></div></section>
@endif

@if($group === 'returns')
<section class="panel section-gap"><div class="panel-header"><h2>Pesanan dengan riwayat penyerahan</h2></div><div class="table-wrap"><table><thead><tr><th>Pesanan</th><th>Pelanggan</th><th>Surat jalan</th><th></th></tr></thead><tbody>
@forelse($orders as $order)
<tr><td>{{ $order->number }}</td><td>{{ $order->customer_name }}</td><td>{{ $order->shipments->pluck('number')->join(', ') }}</td><td><a class="btn-link" href="{{ route('orders.show',$order) }}#retur-pelanggan">Lihat penyerahan dan retur</a></td></tr>
@empty<tr><td colspan="4"><x-empty title="Belum ada penyerahan" description="Dokumen penyerahan yang dapat dirujuk untuk retur tampil di sini."/></td></tr>
@endforelse</tbody></table></div>{{ $orders->links() }}</section>
@endif
@endsection

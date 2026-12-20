
@extends('layouts.app')
@section('title', ['in'=>'Barang masuk','out'=>'Barang keluar','returns'=>'Retur pelanggan'][$group])
@section('content')
<div class="page-heading"><div><h1>@yield('title')</h1><p>Konfirmasi pergerakan barang berdasarkan pesanan, SPK, atau PO sumber.</p></div>
@if($group === 'in')<a class="btn btn-outline" href="{{ route('purchases.index') }}"><x-icon name="truck"/>Penerimaan supplier</a>@endif
</div>
<nav class="tabs panel section-gap" aria-label="Pekerjaan gudang">
@foreach(['in'=>'Barang masuk','out'=>'Barang keluar','returns'=>'Retur pelanggan'] as $tab=>$label)
<a class="tab {{ $group===$tab ? 'active' : '' }}" href="{{ route('warehouse.tasks',$tab==='in' ? [] : ['group'=>$tab]) }}">{{ $label }}</a>
@endforeach
</nav>
@if($group === 'out')
<section class="panel" style="margin-bottom:23px"><div class="panel-header"><div><h2>Serahkan bahan ke produksi</h2><p>Penyerahan dapat dilakukan bertahap sesuai ketersediaan.</p></div><span class="count-pill">{{ $materials->count() }}</span></div><div class="table-wrap"><table><thead><tr><th>SPK</th><th>Bahan</th><th>Kebutuhan / diserahkan</th><th>Tersedia</th><th>Tindakan</th></tr></thead><tbody>
@forelse($materials as $m)<tr><td><a class="document-link" href="{{ route('production.show',$m->workOrder) }}">{{ $m->workOrder->number }}</a></td><td>{{ $m->item->name }}</td><td>{{ App\Support\Format::qty($m->quantity) }} / {{ App\Support\Format::qty($m->issued) }} {{ $m->item->unit }}</td><td><strong>{{ App\Support\Format::qty($m->item->available) }}</strong></td><td><form method="post" action="{{ route('warehouse.material',[$m,'issue']) }}" class="heading-actions" data-confirm="Konfirmasi bahan fisik telah diserahkan ke produksi?"><x-token/><input class="input" style="width:100px" type="number" step="0.001" name="quantity" min="0.001" value="{{ $m->quantity-$m->issued }}" aria-label="Jumlah diserahkan" required><button class="btn btn-primary btn-sm">Serahkan</button></form>
@if($m->item->available < $m->quantity-$m->issued)
<span class="subtext text-red">Kurang {{ App\Support\Format::qty($m->quantity-$m->issued-$m->item->available) }} {{ $m->item->unit }}</span>
@if(($purchasePlans->get($m->item_id)['suggested'] ?? 0) > 0 && auth()->user()->can('purchase.request'))
    <a class="btn-link section-gap" href="{{ route('purchases.create',['item_id'=>$m->item_id,'recommendation'=>1]) }}">Ajukan pembelian <x-icon name="arrow"/></a>
@else
    <a class="btn-link section-gap" href="{{ route('inventory.show',$m->item) }}#rencana-pasokan">Lihat rencana pasokan <x-icon name="arrow"/></a>
@endif
@endif</td></tr>
@empty<tr><td colspan="5"><x-empty title="Tidak ada bahan menunggu penyerahan" description="Kebutuhan bahan muncul dari SPK yang diterbitkan."/></td></tr>
@endforelse</tbody></table></div></section>
@endif
@if($group === 'in')
<section class="panel" style="margin-bottom:23px"><div class="panel-header"><div><h2>Terima hasil produksi</h2><p>Hanya hasil lolos QC final yang boleh masuk persediaan.</p></div><span class="count-pill">{{ $outputs->count() }}</span></div><div class="table-wrap"><table><thead><tr><th>SPK / produk</th><th>Jenis</th><th>Lolos final</th><th>Sudah diterima</th><th></th></tr></thead><tbody>
@forelse($outputs as $w)<tr><td><a class="document-link" href="{{ route('production.show',$w) }}">{{ $w->number }}</a><span class="subtext">{{ $w->productionRequest->item->name }}</span></td><td>{{ ucfirst($w->productionRequest->type) }}</td><td>{{ $w->final_passed }} pcs</td><td>{{ $w->received }} pcs</td><td><a class="btn btn-primary btn-sm" href="{{ route('production.show',$w) }}">Terima hasil <x-icon name="arrow"/></a></td></tr>
@empty<tr><td colspan="5"><x-empty title="Tidak ada hasil menunggu penerimaan" description="Hasil yang lolos QC final akan muncul di sini." icon="check"/></td></tr>
@endforelse</tbody></table></div></section>
<section class="panel"><div class="panel-header"><h2>Penerimaan kembali sisa bahan SPK</h2></div><div class="table-wrap">
<table><thead><tr><th>SPK</th><th>Bahan</th><th>Selisih pencatatan</th><th></th></tr></thead><tbody>
@forelse($returns as $material)
<tr><td>{{ $material->workOrder->number }}</td><td>{{ $material->item->name }}</td><td>{{ App\Support\Format::qty($material->unreconciled) }} {{ $material->item->unit }}</td><td><a class="btn-link" href="{{ route('production.show',$material->workOrder) }}#realisasi-bahan">Buka penyelesaian SPK</a></td></tr>
@empty<tr><td colspan="4"><x-empty title="Belum ada sisa bahan untuk ditinjau" description="SPK yang sudah menyerahkan hasil dengan selisih bahan tampil di sini."/></td></tr>
@endforelse</tbody></table></div></section>
@endif
@if($group === 'out')
<section class="panel" id="pengiriman"><div class="panel-header"><div><h2>Penyerahan pesanan pelanggan</h2><p>Pesanan yang lunas dan memiliki barang teralokasi ditampilkan lebih dahulu.</p></div><span class="count-pill">{{ $orders->count() }}</span></div><div class="table-wrap"><table><thead><tr><th>Pesanan / produk</th><th>Pelanggan</th><th>Teralokasi untuk dikirim</th><th>Pembayaran</th><th>Metode</th><th></th></tr></thead><tbody>
@forelse($orders as $order)<tr><td><a class="document-link" href="{{ route('orders.show',$order) }}">{{ $order->number }}</a><span class="subtext">{{ $order->lines->pluck('name')->join(', ') }}</span></td><td>{{ $order->customer_name }}</td><td>{{ $order->available_to_ship }} pcs</td><td><x-badge :value="$order->outstanding===0 ? 'Lunas':'Menunggu pelunasan'" :tone="$order->outstanding===0 ? 'green':'yellow'"/></td><td>{{ $order->delivery_method==='pickup' ? 'Diambil' : 'Dikirim' }}</td><td><a class="btn btn-outline btn-sm" href="{{ route('orders.show',$order) }}#pengiriman">{{ $order->outstanding===0 && $order->available_to_ship > 0 ? 'Serahkan pesanan' : 'Lihat status' }}</a></td></tr>
@empty<tr><td colspan="5"><x-empty title="Belum ada pesanan untuk disiapkan" description="Pesanan yang disahkan Penjualan akan muncul di sini." icon="bag"/></td></tr>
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

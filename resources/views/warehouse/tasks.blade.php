
@extends('layouts.app')
@section('title','Pekerjaan gudang')
@section('content')
<div class="page-heading"><div><h1>Pekerjaan gudang</h1><p>Konfirmasi pergerakan barang berdasarkan dokumen sumber yang sama.</p></div><a class="btn btn-outline" href="{{ route('purchases.index') }}"><x-icon name="truck"/>Penerimaan supplier</a></div>
<section class="panel" style="margin-bottom:23px"><div class="panel-header"><div><h2>Serahkan bahan ke produksi</h2><p>Penyerahan dapat dilakukan bertahap sesuai ketersediaan.</p></div><span class="count-pill">{{ $materials->count() }}</span></div><div class="table-wrap"><table><thead><tr><th>SPK</th><th>Bahan</th><th>Kebutuhan / diserahkan</th><th>Tersedia</th><th>Tindakan</th></tr></thead><tbody>
@forelse($materials as $m)<tr><td><a class="document-link" href="{{ route('production.show',$m->workOrder) }}">{{ $m->workOrder->number }}</a></td><td>{{ $m->item->name }}</td><td>{{ App\Support\Format::qty($m->quantity) }} / {{ App\Support\Format::qty($m->issued) }} {{ $m->item->unit }}</td><td><strong>{{ App\Support\Format::qty($m->item->available) }}</strong></td><td><form method="post" action="{{ route('warehouse.material',[$m,'issue']) }}" class="heading-actions" data-confirm="Konfirmasi bahan fisik telah diserahkan ke produksi?"><x-token/><input class="input" style="width:100px" type="number" step="0.001" name="quantity" min="0.001" value="{{ $m->quantity-$m->issued }}" aria-label="Jumlah diserahkan" required><button class="btn btn-primary btn-sm">Serahkan</button></form>
@if($m->item->available < $m->quantity-$m->issued)
@can('warehouse.manage')<a class="btn-link" style="margin-top:9px" href="{{ route('purchases.create',['work_order_id'=>$m->work_order_id,'item_id'=>$m->item_id,'quantity'=>max(1,$m->quantity-$m->issued-$m->item->available)]) }}">Beli kekurangan <x-icon name="arrow"/></a>
@endcan
@endif</td></tr>
@empty<tr><td colspan="5"><x-empty title="Tidak ada bahan menunggu penyerahan" description="Kebutuhan bahan muncul dari SPK yang diterbitkan."/></td></tr>
@endforelse</tbody></table></div></section>
<section class="panel" style="margin-bottom:23px"><div class="panel-header"><div><h2>Terima hasil produksi</h2><p>Hanya hasil lolos QC final yang boleh masuk persediaan.</p></div><span class="count-pill">{{ $outputs->count() }}</span></div><div class="table-wrap"><table><thead><tr><th>SPK / produk</th><th>Jenis</th><th>Lolos final</th><th>Sudah diterima</th><th></th></tr></thead><tbody>
@forelse($outputs as $w)<tr><td><a class="document-link" href="{{ route('production.show',$w) }}">{{ $w->number }}</a><span class="subtext">{{ $w->productionRequest->item->name }}</span></td><td>{{ ucfirst($w->productionRequest->type) }}</td><td>{{ $w->final_passed }} pcs</td><td>{{ $w->received }} pcs</td><td><a class="btn btn-primary btn-sm" href="{{ route('production.show',$w) }}">Terima hasil <x-icon name="arrow"/></a></td></tr>
@empty<tr><td colspan="5"><x-empty title="Tidak ada hasil menunggu penerimaan" description="Hasil yang lolos QC final akan muncul di sini." icon="check"/></td></tr>
@endforelse</tbody></table></div></section>
<section class="panel"><div class="panel-header"><div><h2>Siapkan & serahkan pesanan</h2><p>Barang bisa disiapkan lebih awal. Pengeluaran wajib menunggu pelunasan.</p></div><span class="count-pill">{{ $orders->count() }}</span></div><div class="table-wrap"><table><thead><tr><th>Pesanan</th><th>Pelanggan</th><th>Kesiapan</th><th>Pembayaran</th><th></th></tr></thead><tbody>
@forelse($orders as $order)<tr><td><a class="document-link" href="{{ route('orders.show',$order) }}">{{ $order->number }}</a><span class="subtext">{{ $order->title }}</span></td><td>{{ $order->customer_name }}</td><td><x-badge :value="$order->label"/></td><td><x-badge :value="$order->outstanding===0 ? 'Lunas':'Menunggu pelunasan'" :tone="$order->outstanding===0 ? 'green':'yellow'"/></td><td><a class="btn btn-outline btn-sm" href="{{ route('orders.show',$order) }}">Buka pemenuhan</a></td></tr>
@empty<tr><td colspan="5"><x-empty title="Belum ada pesanan untuk disiapkan" description="Pesanan yang disahkan Penjualan akan muncul di sini." icon="bag"/></td></tr>
@endforelse</tbody></table></div></section>
@endsection

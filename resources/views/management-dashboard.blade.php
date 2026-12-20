@extends('layouts.app')
@section('title','Ringkasan')
@section('content')
<div class="page-heading"><h1>{{ auth()->user()->can('purchase.approve') ? 'Pekerjaan Asisten Pimpinan' : 'Ringkasan Pimpinan' }}</h1></div>
<section class="panel" id="priorities">
    <div class="panel-header"><h2>{{ auth()->user()->can('purchase.approve') ? 'Pengadaan dan produksi' : 'Status operasional' }}</h2></div>
    <div class="table-wrap"><table><thead><tr><th>Pekerjaan</th><th>Jumlah</th><th></th></tr></thead><tbody>
    <tr><td>Permintaan pengadaan menunggu keputusan</td><td>{{ $pendingPurchases }}</td><td><a class="btn-link" href="{{ auth()->user()->can('purchase.approve') ? route('purchases.index',['status'=>'requested']) : route('reports',['module'=>'procurement']) }}">Lihat pengadaan</a></td></tr>
    <tr><td>PO siap dikirim ke supplier</td><td>{{ $approvedPurchases }}</td><td><a class="btn-link" href="{{ auth()->user()->can('purchase.approve') ? route('purchases.index',['status'=>'supplier']) : route('reports',['module'=>'procurement']) }}">Lihat PO</a></td></tr>
    <tr><td>SPK aktif</td><td>{{ $activeWorks }}</td><td><a class="btn-link" href="{{ route('reports',['module'=>'production']) }}">Lihat produksi</a></td></tr>
    </tbody></table></div>
</section>
<div class="heading-actions section-gap">
    <a class="btn btn-outline" href="{{ route('reports',['module'=>'sales']) }}">Laporan penjualan</a>
    <a class="btn btn-outline" href="{{ route('reports',['module'=>'payments']) }}">Laporan pembayaran</a>
    <a class="btn btn-outline" href="{{ route('reports',['module'=>'production']) }}">Laporan produksi</a>
    <a class="btn btn-outline" href="{{ route('reports',['module'=>'warehouse']) }}">Laporan gudang</a>
</div>
@endsection

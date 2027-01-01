@extends('layouts.app')
@section('title','Ringkasan')
@section('content')
@php
    $isAssistant = $role === 'assistant';
@endphp
<div class="page-heading">
    <div>
        <h1>{{ $isAssistant ? 'Pekerjaan Asisten Pimpinan' : 'Ringkasan Pimpinan' }}</h1>
        <p>{{ $isAssistant ? 'Persetujuan pengadaan, pengiriman PO supplier, harga, dan pemantauan pembayaran.' : 'Pemantauan terpadu penjualan, pembayaran, produksi, mutu QC, dan persediaan.' }}</p>
    </div>
    <span class="date-pill"><x-icon name="calendar"/>{{ now()->translatedFormat('l, d M Y') }}</span>
</div>

@if($isAssistant)
    <div class="stats-grid dashboard-metrics">
        <a href="{{ route('purchases.index', ['status' => 'requested']) }}" class="stat-card">
            <div class="stat-top"><span>Pengadaan tunggu keputusan</span><span class="stat-icon tone-yellow"><x-icon name="clipboard"/></span></div>
            <strong class="stat-number">{{ $pendingPurchases }}</strong>
            <span class="stat-note">Nilai {{ \App\Support\Format::money($pendingPurchasesValue) }}</span>
        </a>
        <a href="{{ route('purchases.index', ['status' => 'supplier']) }}" class="stat-card">
            <div class="stat-top"><span>PO siap dikirim supplier</span><span class="stat-icon tone-blue"><x-icon name="truck"/></span></div>
            <strong class="stat-number">{{ $approvedPurchases }}</strong>
            <span class="stat-note">Menunggu pencatatan kirim PO</span>
        </a>
        <a href="{{ route('payments.index') }}" class="stat-card">
            <div class="stat-top"><span>Penerimaan bersih bulan ini</span><span class="stat-icon tone-green"><x-icon name="wallet"/></span></div>
            <strong class="stat-number">{{ \App\Support\Format::money($monthNetReceipts) }}</strong>
            <span class="stat-note">{{ $pendingPaymentProofs }} bukti menunggu konfirmasi Sales</span>
        </a>
        <a href="{{ route('pricing.index') }}" class="stat-card">
            <div class="stat-top"><span>Pengajuan harga menunggu</span><span class="stat-icon tone-purple"><x-icon name="tag"/></span></div>
            <strong class="stat-number">{{ $pendingPriceProposals }}</strong>
            <span class="stat-note">Menunggu persetujuan Pimpinan</span>
        </a>
    </div>
@else
    <div class="stats-grid dashboard-metrics is-five">
        <a href="{{ route('reports', ['module' => 'sales']) }}" class="stat-card">
            <div class="stat-top"><span>Penjualan bulan ini</span><span class="stat-icon tone-green"><x-icon name="bag"/></span></div>
            <strong class="stat-number">{{ $monthSalesCount }}</strong>
            <span class="stat-note">Nilai {{ \App\Support\Format::money($monthSalesTotal) }}</span>
        </a>
        <a href="{{ route('reports', ['module' => 'payments']) }}" class="stat-card">
            <div class="stat-top"><span>Piutang aktif</span><span class="stat-icon tone-yellow"><x-icon name="wallet"/></span></div>
            <strong class="stat-number">{{ \App\Support\Format::money($openReceivables) }}</strong>
            <span class="stat-note">Masuk bersih bln ini {{ \App\Support\Format::money($monthNetReceipts) }}</span>
        </a>
        <a href="{{ route('reports', ['module' => 'production']) }}" class="stat-card">
            <div class="stat-top"><span>Produksi aktif</span><span class="stat-icon tone-blue"><x-icon name="factory"/></span></div>
            <strong class="stat-number">{{ $activeWorks }}</strong>
            <span class="stat-note">{{ $overdueWorks > 0 ? $overdueWorks.' SPK melewati tenggat' : 'Berjalan & menunggu bahan' }}</span>
        </a>
        <a href="{{ route('reports', ['module' => 'efficiency']) }}" class="stat-card">
            <div class="stat-top"><span>First-Pass Yield QC (bln ini)</span><span class="stat-icon tone-purple"><x-icon name="check"/></span></div>
            <strong class="stat-number">{{ $fpyLabel }}</strong>
            <span class="stat-note">{{ $monthRework }} rework · {{ $monthScrap }} rusak</span>
        </a>
        <a href="{{ route('reports', ['module' => 'inventory']) }}" class="stat-card">
            <div class="stat-top"><span>Bahan stok rendah</span><span class="stat-icon tone-red"><x-icon name="box"/></span></div>
            <strong class="stat-number">{{ $lowMaterials }}</strong>
            <span class="stat-note">{{ $openSentPurchases }} PO aktif di supplier</span>
        </a>
    </div>
@endif

<section class="panel section-gap" id="priorities">
    <div class="panel-header">
        <h2>{{ $isAssistant ? 'Pengadaan dan pemantauan operasional' : 'Status operasional' }}</h2>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Area pemantauan</th>
                    <th>Ringkasan aktual</th>
                    <th class="text-right">Tindakan</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Permintaan pengadaan menunggu keputusan</td>
                    <td><strong>{{ $pendingPurchases }} pengajuan</strong> ({{ \App\Support\Format::money($pendingPurchasesValue) }})</td>
                    <td class="text-right"><a class="btn-link" href="{{ $isAssistant ? route('purchases.index', ['status' => 'requested']) : route('reports', ['module' => 'procurement']) }}">Lihat pengadaan</a></td>
                </tr>
                <tr>
                    <td>PO siap dikirim ke supplier</td>
                    <td><strong>{{ $approvedPurchases }} PO</strong> · {{ $openSentPurchases }} PO sedang berjalan</td>
                    <td class="text-right"><a class="btn-link" href="{{ $isAssistant ? route('purchases.index', ['status' => 'supplier']) : route('reports', ['module' => 'procurement']) }}">Lihat PO</a></td>
                </tr>
                <tr>
                    <td>Penjualan &amp; piutang berjalan</td>
                    <td>Penjualan bln ini <strong>{{ $monthSalesCount }} pesanan</strong> · Sisa piutang <strong>{{ \App\Support\Format::money($openReceivables) }}</strong></td>
                    <td class="text-right"><a class="btn-link" href="{{ $isAssistant ? route('payments.index') : route('reports', ['module' => 'payments']) }}">{{ $isAssistant ? 'Pantau pembayaran' : 'Laporan pembayaran' }}</a></td>
                </tr>
                <tr>
                    <td>Produksi aktif &amp; mutu QC bulan ini</td>
                    <td><strong>{{ $activeWorks }} SPK aktif</strong> ({{ $overdueWorks }} terlambat) · FPY QC {{ $fpyLabel }}</td>
                    <td class="text-right"><a class="btn-link" href="{{ route('reports', ['module' => 'efficiency']) }}">Efisiensi &amp; QC</a></td>
                </tr>
            </tbody>
        </table>
    </div>
</section>

<div class="heading-actions section-gap" style="flex-wrap:wrap">
    <a class="btn btn-outline" href="{{ route('reports', ['module' => 'sales']) }}">Laporan penjualan</a>
    <a class="btn btn-outline" href="{{ route('reports', ['module' => 'payments']) }}">Laporan pembayaran</a>
    <a class="btn btn-outline" href="{{ route('reports', ['module' => 'production']) }}">Laporan produksi</a>
    <a class="btn btn-outline" href="{{ route('reports', ['module' => 'efficiency']) }}">Laporan efisiensi &amp; QC</a>
    <a class="btn btn-outline" href="{{ route('reports', ['module' => 'warehouse']) }}">Laporan mutasi gudang</a>
    <a class="btn btn-outline" href="{{ route('reports', ['module' => 'inventory']) }}">Laporan saldo &amp; stok</a>
    <a class="btn btn-outline" href="{{ route('reports', ['module' => 'procurement']) }}">Laporan pengadaan</a>
</div>
@endsection

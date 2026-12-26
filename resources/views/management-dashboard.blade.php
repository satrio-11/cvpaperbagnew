@extends('layouts.app')
@section('title','Ringkasan')
@section('content')
@php($isAssistant = auth()->user()->can('purchase.approve'))
<div class="page-heading">
    <div>
        <h1>{{ $isAssistant ? 'Pekerjaan Asisten Pimpinan' : 'Ringkasan Pimpinan' }}</h1>
        <p>{{ App\Support\Settings::get('company_name', 'CV Paperbag Abadi') }} · Pemantauan penjualan, kas, pengadaan, dan produksi</p>
    </div>
    <div class="heading-actions">
        <span class="date-pill"><x-icon name="calendar"/>{{ now()->translatedFormat('l, d M Y') }}</span>
        <a class="btn btn-primary" href="{{ route('reports',['module'=>'sales']) }}"><x-icon name="chart"/>Buka laporan</a>
    </div>
</div>

<div class="stats-grid">
    <a href="{{ route('reports',['module'=>'sales']) }}" class="stat-card">
        <div class="stat-top"><span>Omzet bulan ini</span><span class="stat-icon tone-blue"><x-icon name="wallet"/></span></div>
        <strong class="stat-number">{{ App\Support\Format::short($monthOrders->sum('total')) }}</strong>
        <span class="stat-note">{{ $monthOrders->count() }} pesanan disahkan</span>
    </a>
    <a href="{{ route('reports',['module'=>'payments']) }}" class="stat-card">
        <div class="stat-top"><span>Piutang berjalan</span><span class="stat-icon tone-yellow"><x-icon name="clock"/></span></div>
        <strong class="stat-number">{{ App\Support\Format::short($openReceivables) }}</strong>
        <span class="stat-note">{{ $pendingPayments }} bukti pembayaran pending</span>
    </a>
    <a href="{{ $isAssistant ? route('purchases.index',['status'=>'requested']) : route('reports',['module'=>'procurement']) }}" class="stat-card">
        <div class="stat-top"><span>Pengadaan aktif</span><span class="stat-icon tone-purple"><x-icon name="truck"/></span></div>
        <strong class="stat-number">{{ $pendingPurchases + $openPurchases }}</strong>
        <span class="stat-note">{{ $pendingPurchases }} menunggu keputusan · {{ $approvedPurchases }} siap kirim</span>
    </a>
    <a href="{{ route('reports',['module'=>'inventory']) }}" class="stat-card">
        <div class="stat-top"><span>SPK &amp; bahan kritis</span><span class="stat-icon tone-green"><x-icon name="factory"/></span></div>
        <strong class="stat-number">{{ $activeWorks }} / {{ $criticalMaterials }}</strong>
        <span class="stat-note">{{ $activeWorks }} SPK aktif · {{ $criticalMaterials }} bahan di bawah batas</span>
    </a>
</div>

<div class="dashboard-grid">
    <section class="panel">
        <div class="panel-header">
            <div><h2>Tren penjualan 7 hari</h2><p>Nilai pesanan yang disahkan dalam sepekan terakhir</p></div>
            <span class="chart-legend"><span></span>Penjualan sah</span>
        </div>
        @php($max = max(1, collect($chart)->max('amount')))
        <div class="chart-container">
            <div class="bar-chart" role="img" aria-label="Grafik tren penjualan tujuh hari terakhir">
                <div class="chart-y"><span>{{ App\Support\Format::short($max) }}</span><span>{{ App\Support\Format::short($max/2) }}</span><span>Rp0</span></div>
                <div class="chart-columns">
                    @foreach($chart as $day)
                        <div class="chart-column" title="{{ $day['label'] }}: {{ App\Support\Format::money($day['amount']) }}">
                            <div class="chart-bar" style="height:{{ max(2, $day['amount']/$max*96) }}%"></div>
                            <span>{{ $day['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
        <div class="chart-summary"><strong>{{ App\Support\Format::money(collect($chart)->sum('amount')) }}</strong><small>Total penjualan sah 7 hari terakhir</small></div>
    </section>

    <section class="panel" id="priorities">
        <div class="panel-header"><h2>{{ $isAssistant ? 'Antrean keputusan' : 'Status operasional' }}</h2></div>
        <div class="table-wrap"><table><thead><tr><th>Pekerjaan</th><th>Jumlah</th><th></th></tr></thead><tbody>
        <tr><td>Permintaan pengadaan menunggu keputusan</td><td><strong>{{ $pendingPurchases }}</strong></td><td><a class="btn-link" href="{{ $isAssistant ? route('purchases.index',['status'=>'requested']) : route('reports',['module'=>'procurement']) }}">Lihat pengadaan</a></td></tr>
        <tr><td>PO siap dikirim ke supplier</td><td><strong>{{ $approvedPurchases }}</strong></td><td><a class="btn-link" href="{{ $isAssistant ? route('purchases.index',['status'=>'supplier']) : route('reports',['module'=>'procurement']) }}">Lihat PO</a></td></tr>
        <tr><td>SPK aktif berjalan</td><td><strong>{{ $activeWorks }}</strong></td><td><a class="btn-link" href="{{ route('reports',['module'=>'production']) }}">Lihat produksi</a></td></tr>
        <tr><td>Bukti pembayaran menunggu verifikasi</td><td><strong>{{ $pendingPayments }}</strong></td><td><a class="btn-link" href="{{ $isAssistant ? route('payments.index',['status'=>'pending']) : route('reports',['module'=>'payments']) }}">Lihat pembayaran</a></td></tr>
        </tbody></table></div>
    </section>
</div>

<div class="dashboard-grid">
    <section class="panel">
        <div class="panel-header"><div><h2>Jadwal produksi berjalan</h2><p>Antrean produksi terencana dan tanggal siap bahan</p></div><a class="btn-link" href="{{ route('reports',['module'=>'production']) }}">Laporan produksi <x-icon name="arrow"/></a></div>
        <div class="table-wrap"><table><thead><tr><th>Pekerjaan</th><th>Jenis</th><th>Mulai – selesai</th><th>Status</th></tr></thead><tbody>
        @forelse($upcomingSchedules as $slot)
            <tr>
                <td><strong>{{ $slot->title }}</strong><span class="subtext">Bahan siap: {{ $slot->material_due_date?->format('d/m/Y') ?? '—' }}</span></td>
                <td>{{ ucfirst($slot->schedule_type) }}</td>
                <td>{{ $slot->planned_start->format('d/m') }} – {{ $slot->planned_end->format('d/m/Y') }}</td>
                <td><x-badge :value="$slot->label"/></td>
            </tr>
        @empty
            <tr><td colspan="4"><x-empty title="Belum ada jadwal produksi" description="Jadwal tampil otomatis saat SPK diterbitkan."/></td></tr>
        @endforelse
        </tbody></table></div>
    </section>

    <section class="panel">
        <div class="panel-header"><h2>Aktivitas lintas modul</h2><span class="tag">AUDIT TERBARU</span></div>
        <div class="panel-body"><x-timeline :events="$recentEvents"/></div>
    </section>
</div>

<div class="heading-actions section-gap">
    <a class="btn btn-outline" href="{{ route('reports',['module'=>'sales']) }}">Laporan penjualan &amp; margin</a>
    <a class="btn btn-outline" href="{{ route('reports',['module'=>'payments']) }}">Laporan pembayaran</a>
    <a class="btn btn-outline" href="{{ route('reports',['module'=>'production']) }}">Laporan produksi</a>
    <a class="btn btn-outline" href="{{ route('reports',['module'=>'warehouse']) }}">Laporan gudang</a>
    <a class="btn btn-outline" href="{{ route('reports',['module'=>'inventory']) }}">Stok &amp; persediaan</a>
</div>
@endsection

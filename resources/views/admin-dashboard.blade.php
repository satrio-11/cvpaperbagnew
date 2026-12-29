@extends('layouts.app')
@section('title','Ringkasan sistem')
@section('content')
<div class="page-heading">
    <div>
        <h1>Ringkasan Admin Sistem</h1>
        <p>Pengelolaan akun, peran, data produk standar, dan identitas perusahaan.</p>
    </div>
    <span class="date-pill"><x-icon name="calendar"/>{{ now()->translatedFormat('l, d M Y') }}</span>
</div>

<div class="stats-grid dashboard-metrics">
    <a href="{{ route('master.index', 'users') }}" class="stat-card">
        <div class="stat-top"><span>Pengguna aktif</span><span class="stat-icon tone-blue"><x-icon name="users"/></span></div>
        <strong class="stat-number">{{ $activeUsers }}</strong>
        <span class="stat-note">{{ $inactiveUsers }} nonaktif · {{ $roleCounts->count() }} peran</span>
    </a>
    <a href="{{ route('master.index', 'products') }}" class="stat-card">
        <div class="stat-top"><span>Produk standar aktif</span><span class="stat-icon tone-green"><x-icon name="bag"/></span></div>
        <strong class="stat-number">{{ $activeProducts }}</strong>
        <span class="stat-note">{{ $inactiveProducts }} nonaktif · {{ $importedProducts }} produk katalog sumber</span>
    </a>
    <a href="{{ route('settings') }}" class="stat-card">
        <div class="stat-top"><span>Identitas dokumen</span><span class="stat-icon tone-purple"><x-icon name="settings"/></span></div>
        <strong class="stat-number" style="font-size:1.15rem;line-height:1.3">{{ $companyName }}</strong>
        <span class="stat-note">{{ $companyAddress !== '' ? 'Alamat kop surat terisi' : 'Lengkapi alamat perusahaan' }}</span>
    </a>
    <a href="{{ route('catalog.import') }}" class="stat-card">
        <div class="stat-top"><span>Kondisi sistem</span><span class="stat-icon tone-yellow"><x-icon name="box"/></span></div>
        <strong class="stat-number" style="font-size:1.15rem;line-height:1.3">PHP {{ PHP_VERSION }}</strong>
        <span class="stat-note">Database {{ strtoupper(config('database.default')) }} · {{ app()->environment() }}</span>
    </a>
</div>

<div class="dashboard-grid">
    <section class="panel">
        <div class="panel-header">
            <div>
                <h2>Distribusi pengguna per peran</h2>
                <p>Matriks akses operasional dan administratif sesuai peran aktif</p>
            </div>
            <a class="btn-link" href="{{ route('master.index', 'users') }}">Kelola pengguna <x-icon name="arrow"/></a>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Peran</th>
                        <th class="text-right">Aktif</th>
                        <th class="text-right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($roleCounts as $row)
                        <tr>
                            <td><strong>{{ $row['label'] }}</strong></td>
                            <td class="text-right tabular-nums">{{ $row['active'] }}</td>
                            <td class="text-right tabular-nums">{{ $row['total'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <div class="panel-header">
            <h2>Aktivitas konfigurasi terbaru</h2>
        </div>
        <div class="panel-body">
            <x-timeline :events="$recentEvents"/>
        </div>
    </section>
</div>
@endsection

<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#182a42"><title>
@yield('title','Ringkasan') · Paperbag Abadi</title><link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml"><link rel="stylesheet" href="{{ asset('assets/app.css') }}"><script src="{{ asset('assets/app.js') }}?v={{ filemtime(public_path('assets/app.js')) }}" defer></script><x-readable-assets/></head>
@php
    $sectionLabel = match (true) {
        request()->routeIs('orders.*', 'catalog') || request()->is('master/customers*') => 'Penjualan',
        request()->routeIs('production.*', 'schedule.*', 'quality.*', 'bom.*') => 'Produksi',
        request()->routeIs('transfers.*', 'returns.*') => auth()->user()->can('warehouse.view') ? 'Gudang' : 'Produksi',
        request()->routeIs('inventory.*', 'purchases.*', 'warehouse.*') || request()->is('master/suppliers*', 'master/materials*') => 'Gudang',
        default => null,
    };
@endphp
<body class="workspace-body"><a href="#main" class="skip-link">Langsung ke konten</a><div class="sidebar-overlay" data-sidebar-close></div>
<aside id="workspace-sidebar" class="sidebar" aria-label="Navigasi utama">
    <a href="{{ route('dashboard') }}" class="brand" aria-label="CV Paperbag Abadi"><span class="brand-symbol"><x-icon name="bag"/></span><span>paperbag<span class="brand-abadi">ABADI<span class="brand-dot">.</span></span></span></a>
    <nav class="sidebar-nav">
    <p class="nav-label">UTAMA</p>
    <a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}"><x-icon name="grid"/>Ringkasan<span class="active-dot"></span></a>
@can('sales.view')
    <p class="nav-label">PENJUALAN</p>
    <a class="nav-link {{ request()->routeIs('orders.*') ? 'active' : '' }}" href="{{ route('orders.index') }}"><x-icon name="bag"/>Pesanan</a>
    <a class="nav-link {{ request()->routeIs('catalog') || request()->is('master/products*') ? 'active' : '' }}" href="{{ route('catalog') }}"><x-icon name="box"/>Katalog produk</a>

@can('sales.manage')<a class="nav-link {{ request()->is('master/customers*') ? 'active' : '' }}" href="{{ route('master.index','customers') }}"><x-icon name="users"/>Pelanggan</a>
@endcan
@endcan
@can('production.view')
    <p class="nav-label">PRODUKSI</p>
    @if(auth()->user()->role === 'qc')
        <a class="nav-link {{ request()->routeIs('quality.*') && ! request()->boolean('history') ? 'active' : '' }}" href="{{ route('quality.index') }}"><x-icon name="check"/>Pemeriksaan QC</a>
        <a class="nav-link {{ request()->routeIs('quality.*') && request()->boolean('history') ? 'active' : '' }}" href="{{ route('quality.index', ['history' => 1]) }}"><x-icon name="clipboard"/>Riwayat QC</a>
    @elseif(auth()->user()->role === 'operator')
        <a class="nav-link {{ request()->routeIs('production.*', 'returns.*') && ! request()->routeIs('production.history') && request('dari') !== 'riwayat' ? 'active' : '' }}" href="{{ route('production.index') }}"><x-icon name="factory"/>Pekerjaan saya</a>
        <a class="nav-link {{ request()->routeIs('transfers.*') ? 'active' : '' }}" href="{{ route('transfers.index') }}"><x-icon name="clipboard"/>Penerimaan bahan</a>
        <a class="nav-link {{ request()->routeIs('production.history') || request('dari') === 'riwayat' ? 'active' : '' }}" href="{{ route('production.history') }}"><x-icon name="clock"/>Riwayat pekerjaan</a>
    @else
        <a class="nav-link {{ request()->routeIs('production.*', 'schedule.*') && ! request()->routeIs('production.history') && request('dari') !== 'riwayat' ? 'active' : '' }}" href="{{ route('production.index') }}"><x-icon name="factory"/>SPK &amp; pekerjaan</a>
        @can('transfers.view')
            <a class="nav-link {{ request()->routeIs('transfers.*') ? 'active' : '' }}" href="{{ route('transfers.index') }}"><x-icon name="clipboard"/>Serah terima bahan</a>
            <a class="nav-link {{ request()->routeIs('returns.*') ? 'active' : '' }}" href="{{ route('returns.index') }}"><x-icon name="box"/>Pengembalian bahan</a>
        @endcan
        @can('production.history')
            <a class="nav-link {{ request()->routeIs('production.history') || request('dari') === 'riwayat' ? 'active' : '' }}" href="{{ route('production.history') }}"><x-icon name="clock"/>Riwayat pekerjaan</a>
        @endcan
    @endif
@endcan
@can('warehouse.view')
    <p class="nav-label">GUDANG</p>
    <a class="nav-link {{ request()->routeIs('inventory.*') ? 'active' : '' }}" href="{{ route('inventory.index') }}"><x-icon name="box"/>Persediaan</a>
    @can('warehouse.manage')
        <a class="nav-link {{ request()->routeIs('purchases.*') || request()->is('master/suppliers*') ? 'active' : '' }}" href="{{ route('purchases.index') }}"><x-icon name="truck"/>Supplier</a>
    @endcan
    <a class="nav-link {{ (request()->routeIs('warehouse.tasks') && in_array(request('group', 'in'), ['in', 'returns'], true)) || request()->routeIs('returns.show') || (request()->routeIs('purchases.*') && auth()->user()->cannot('warehouse.manage')) ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'in']) }}"><x-icon name="clipboard"/>Barang masuk</a>
    <a class="nav-link {{ (request()->routeIs('warehouse.tasks') && request('group') === 'out') || request()->routeIs('warehouse.deliveries.*', 'transfers.show') ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'out']) }}"><x-icon name="truck"/>Barang keluar</a>
    @if(auth()->user()->can('reports.view') && auth()->user()->role === 'warehouse')
        <a class="nav-link {{ request()->routeIs('reports') ? 'active' : '' }}" href="{{ route('reports', ['module' => 'inventory']) }}"><x-icon name="chart"/>Laporan gudang</a>
    @endif
@endcan
@canany(['payments.view','settings.manage','prices.view','purchase.approve'])
    <p class="nav-label">MANAJEMEN</p>
@else
    @if(auth()->user()->can('reports.view') && auth()->user()->role !== 'warehouse')
        <p class="nav-label">MANAJEMEN</p>
    @endif
@endcanany

@if(auth()->user()->can('reports.view') && auth()->user()->role !== 'warehouse')
    <a class="nav-link {{ request()->routeIs('reports') ? 'active' : '' }}" href="{{ route('reports') }}"><x-icon name="chart"/>Laporan</a>
@endif

@can('payments.view')<a class="nav-link {{ request()->routeIs('payments.*') ? 'active' : '' }}" href="{{ route('payments.index') }}"><x-icon name="wallet"/>Pantauan pembayaran</a>
@endcan

@can('prices.view')
<a class="nav-link {{ request()->routeIs('pricing.*') ? 'active' : '' }}" href="{{ route('pricing.index') }}"><x-icon name="tag"/>Pengajuan harga</a>
@endcan
@can('purchase.approve')
<a class="nav-link {{ request()->routeIs('purchases.*') ? 'active' : '' }}" href="{{ route('purchases.index') }}"><x-icon name="truck"/>Supplier</a>
@endcan

@can('settings.manage')
<a class="nav-link {{ request()->routeIs('settings*') ? 'active' : '' }}" href="{{ route('settings') }}"><x-icon name="settings"/>Pengaturan</a>
<a class="nav-link {{ request()->is('master/products*') ? 'active' : '' }}" href="{{ route('master.index','products') }}"><x-icon name="bag"/>Data produk</a>
@can('products.manage')<a class="nav-link {{ request()->routeIs('catalog.import*') ? 'active' : '' }}" href="{{ route('catalog.import') }}"><x-icon name="box"/>Impor katalog</a>@endcan
<a class="nav-link {{ request()->is('master/users*') ? 'active' : '' }}" href="{{ route('master.index','users') }}"><x-icon name="users"/>Pengguna &amp; peran</a>
@endcan
    </nav>
    <div class="sidebar-bottom">
        <div class="sidebar-user">
            <span class="avatar">{{ mb_substr(auth()->user()->name,0,1) }}</span>
            <div class="sidebar-user-meta">
                <strong>{{ auth()->user()->name }}</strong>
                <small>{{ App\Support\Access::ROLES[auth()->user()->role] }}</small>
            </div>
        </div>
        <div class="sidebar-user-actions">
            <details class="sidebar-profile-menu" data-reading-preferences>
                <summary class="sidebar-action-btn" title="Pengaturan tampilan" aria-label="Pengaturan tampilan"><x-icon name="settings"/><span>Pengaturan</span></summary>
                <div class="sidebar-profile-popover">
                    <span class="sidebar-popover-label">Ukuran tulisan</span>
                    <div class="reading-tools" role="group" aria-label="Pengaturan ukuran tulisan">
                        <button type="button" data-reading-smaller aria-label="Perkecil tulisan">A−</button>
                        <output data-reading-value aria-live="polite" aria-label="Ukuran tulisan saat ini dalam piksel">18</output>
                        <button type="button" data-reading-larger aria-label="Perbesar tulisan">A+</button>
                    </div>
                    @can('settings.manage')
                        <a class="sidebar-popover-link" href="{{ route('settings') }}"><x-icon name="settings"/>Pengaturan sistem</a>
                    @endcan
                </div>
            </details>
            <form method="post" action="{{ route('logout') }}">
                @csrf
                <button class="sidebar-action-btn" title="Keluar" aria-label="Keluar"><x-icon name="logout"/><span>Keluar</span></button>
            </form>
        </div>
    </div>
</aside>
<div class="app-shell"><header class="topbar"><div class="topbar-left"><button type="button" class="icon-button mobile-menu" data-sidebar-toggle aria-label="Buka navigasi" aria-controls="workspace-sidebar" aria-expanded="false"><x-icon name="menu"/></button><span class="breadcrumb">@if($sectionLabel)<span class="breadcrumb-root">{{ $sectionLabel }}</span><x-icon name="chevron"/>@endif<strong>
@yield('title','Ringkasan')</strong></span></div><div class="topbar-right">
@can('workspace.search')
@unless(request()->routeIs('search'))
<form class="global-search" action="{{ route('search') }}" method="get" role="search" aria-label="Pencarian workspace">
    <x-search-input label="Cari dokumen atau item" placeholder="Cari di aplikasi" minlength="2" required data-workspace-search>
        <kbd aria-hidden="true">/</kbd>
    </x-search-input>
</form>
<a class="icon-button mobile-search" href="{{ route('search') }}" data-mobile-search aria-label="Cari dokumen atau item"><x-icon name="search"/></a>
@endunless
<span class="topbar-divider"></span>
@endcan
<button type="button" class="icon-button notification {{ ($unreadNotificationCount ?? 0) > 0 ? 'has-unread' : '' }}" data-dialog-open="notifikasi-panel" aria-label="Notifikasi antardivisi ({{ $unreadNotificationCount ?? 0 }} belum dibaca)"><x-icon name="bell"/>@if(($unreadNotificationCount ?? 0) > 0)<span class="notif-count">{{ $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount }}</span>@endif</button>
</div></header>
<main id="main" class="main-content">
@yield('content')
<footer class="page-footer"><span>© {{ date('Y') }} CV Paperbag Abadi</span><span>ISCP <span>·</span> Integrated Supply Chain Platform</span></footer></main></div>
<x-dialog id="notifikasi-panel" title="Notifikasi antardivisi">
    @if(($headerNotifications ?? collect())->isNotEmpty())
        @if(($unreadNotificationCount ?? 0) > 0)
            <div class="notif-toolbar">
                <span class="subtext">{{ $unreadNotificationCount }} notifikasi belum dibaca</span>
                <form method="post" action="{{ route('notifications.read-all') }}">@csrf
                    <button type="submit" class="btn btn-outline btn-sm">Tandai semua dibaca</button>
                </form>
            </div>
        @endif
        <ul class="notif-list">
            @foreach($headerNotifications as $notif)
                <li class="notif-item {{ $notif->read_at === null ? 'is-unread' : '' }}">
                    <div class="notif-item-body">
                        <strong>{{ $notif->title }}</strong>
                        <p>{{ $notif->message }}</p>
                        <small>{{ $notif->created_at?->diffForHumans() }}</small>
                    </div>
                    <div class="notif-item-actions">
                        <a class="btn btn-primary btn-sm" href="{{ route('notifications.open', $notif) }}">Buka</a>
                        @if($notif->read_at === null)
                            <form method="post" action="{{ route('notifications.read', $notif) }}">@csrf
                                <button type="submit" class="btn btn-outline btn-sm">Dibaca</button>
                            </form>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    @else
        <x-empty title="Belum ada notifikasi" description="Peristiwa lintas divisi muncul otomatis saat ada pengesahan Custom, SPK baru, kiriman bahan, antrean QC, serah hasil, pengembalian bahan, atau Surat Jalan." icon="bell"/>
    @endif
</x-dialog>
<x-flash-messages/>
@stack('scripts')
</body></html>

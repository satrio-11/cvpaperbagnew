<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#182a42"><title>
@yield('title','Ringkasan') · Paperbag Abadi</title><link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml"><link rel="stylesheet" href="{{ asset('assets/app.css') }}"><script src="{{ asset('assets/app.js') }}?v={{ filemtime(public_path('assets/app.js')) }}" defer></script><x-readable-assets/></head>
<body class="workspace-body"><a href="#main" class="skip-link">Langsung ke konten</a><div class="sidebar-overlay" data-sidebar-close></div>
<aside id="workspace-sidebar" class="sidebar" aria-label="Navigasi utama">
    <a href="{{ route('dashboard') }}" class="brand" aria-label="CV Paperbag Abadi"><span class="brand-symbol"><x-icon name="bag"/></span><span>paperbag<span class="brand-abadi">ABADI<span class="brand-dot">.</span></span></span></a>
    <nav class="sidebar-nav">
    <p class="nav-label">UTAMA</p>
@cannot('settings.manage')
    <a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}"><x-icon name="grid"/>Ringkasan<span class="active-dot"></span></a>
@endcannot
@can('schedule.view')<a class="nav-link {{ request()->routeIs('schedule.*') ? 'active' : '' }}" href="{{ route('schedule.index') }}"><x-icon name="calendar"/>Jadwal produksi</a>@endcan
@can('transfers.view')<a class="nav-link {{ request()->routeIs('transfers.*') ? 'active' : '' }}" href="{{ route('transfers.index') }}"><x-icon name="clipboard"/>Serah terima bahan</a><a class="nav-link {{ request()->routeIs('returns.*') ? 'active' : '' }}" href="{{ route('returns.index') }}"><x-icon name="box"/>Pengembalian bahan</a>@endcan
@can('products.manage')<a class="nav-link {{ request()->routeIs('catalog.import*') ? 'active' : '' }}" href="{{ route('catalog.import') }}"><x-icon name="box"/>Impor katalog</a>@endcan

@can('sales.view')
    <p class="nav-label">PENJUALAN</p>
    <a class="nav-link {{ request()->routeIs('orders.*') ? 'active' : '' }}" href="{{ route('orders.index') }}"><x-icon name="bag"/>Pesanan</a>
    <a class="nav-link {{ request()->routeIs('catalog') || request()->is('master/products*') ? 'active' : '' }}" href="{{ route('catalog') }}"><x-icon name="box"/>Katalog produk</a>

@can('sales.manage')<a class="nav-link {{ request()->is('master/customers*') ? 'active' : '' }}" href="{{ route('master.index','customers') }}"><x-icon name="users"/>Pelanggan</a>
@endcan
@endcan
@can('production.view')
    <p class="nav-label">PRODUKSI</p>
    <a class="nav-link {{ request()->routeIs('production.*') && (!auth()->user()->can('production.operate') || request('status') !== 'closed') ? 'active' : '' }}" href="{{ route('production.index') }}"><x-icon name="factory"/>{{ auth()->user()->can('production.operate') ? 'SPK saya' : 'SPK & pekerjaan' }}</a>
@can('production.manage')
    <a class="nav-link" href="{{ route('production.index') }}#needs"><x-icon name="clipboard"/>Kebutuhan produksi</a>
    <a class="nav-link {{ request()->routeIs('bom.*') ? 'active' : '' }}" href="{{ route('bom.index') }}"><x-icon name="clipboard"/>Standar bahan (BOM)</a>
@endcan
@can('production.operate')
    <a class="nav-link {{ request()->routeIs('production.index') && request('status') === 'closed' ? 'active' : '' }}" href="{{ route('production.index',['status'=>'closed']) }}"><x-icon name="clipboard"/>Riwayat pekerjaan</a>
@endcan

@can('quality.manage')<a class="nav-link {{ request()->routeIs('quality.*') ? 'active' : '' }}" href="{{ route('quality.index') }}"><x-icon name="check"/>Pemeriksaan QC</a>
@endcan
@endcan
@can('warehouse.view')
    <p class="nav-label">GUDANG</p>
    <a class="nav-link {{ request()->routeIs('inventory.*') ? 'active' : '' }}" href="{{ route('inventory.index') }}"><x-icon name="box"/>Persediaan</a>

@can('warehouse.manage')<a class="nav-link {{ request()->routeIs('purchases.*') ? 'active' : '' }}" href="{{ route('purchases.index') }}"><x-icon name="truck"/>Pengadaan</a>
@endcan

@can('warehouse.execute')
<a class="nav-link {{ request()->routeIs('warehouse.tasks') && request('group','in') === 'in' ? 'active' : '' }}" href="{{ route('warehouse.tasks') }}"><x-icon name="clipboard"/>Barang masuk</a>
<a class="nav-link {{ request()->routeIs('warehouse.tasks') && request('group') === 'out' ? 'active' : '' }}" href="{{ route('warehouse.tasks',['group'=>'out']) }}"><x-icon name="truck"/>Barang keluar</a>
<a class="nav-link {{ request()->routeIs('warehouse.tasks') && request('group') === 'returns' ? 'active' : '' }}" href="{{ route('warehouse.tasks',['group'=>'returns']) }}"><x-icon name="box"/>Retur pelanggan</a>
@endcan
@endcan
@canany(['reports.view','payments.view','settings.manage','prices.manage','purchase.approve'])
    <p class="nav-label">WORKSPACE</p>
@endcanany

@can('reports.view')<a class="nav-link {{ request()->routeIs('reports') ? 'active' : '' }}" href="{{ route('reports') }}"><x-icon name="chart"/>Laporan</a>
@endcan

@can('payments.view')<a class="nav-link {{ request()->routeIs('payments.*') ? 'active' : '' }}" href="{{ route('payments.index') }}"><x-icon name="wallet"/>Pantauan pembayaran</a>
@endcan

@can('prices.manage')
<a class="nav-link {{ request()->routeIs('pricing.*') ? 'active' : '' }}" href="{{ route('pricing.index') }}"><x-icon name="tag"/>Pengaturan harga</a>
@endcan
@can('purchase.approve')
<a class="nav-link {{ request()->routeIs('purchases.*') ? 'active' : '' }}" href="{{ route('purchases.index') }}"><x-icon name="truck"/>Pengadaan</a>
@endcan

@can('settings.manage')
<a class="nav-link {{ request()->routeIs('settings*') ? 'active' : '' }}" href="{{ route('settings') }}"><x-icon name="settings"/>Pengaturan</a>
<a class="nav-link {{ request()->is('master/products*') ? 'active' : '' }}" href="{{ route('master.index','products') }}"><x-icon name="bag"/>Data produk</a>
<a class="nav-link {{ request()->is('master/users*') ? 'active' : '' }}" href="{{ route('master.index','users') }}"><x-icon name="users"/>Pengguna &amp; peran</a>
@endcan
    </nav>
    <div class="sidebar-bottom"><x-reading-tools/><div class="sidebar-user"><span class="avatar">{{ mb_substr(auth()->user()->name,0,1) }}</span><div><strong>{{ auth()->user()->name }}</strong><small>{{ App\Support\Access::ROLES[auth()->user()->role] }}</small></div><form method="post" action="{{ route('logout') }}">
@csrf<button class="logout-btn" title="Keluar" aria-label="Keluar"><x-icon name="logout"/></button></form></div></div>
</aside>
<div class="app-shell"><header class="topbar"><div class="topbar-left"><button type="button" class="icon-button mobile-menu" data-sidebar-toggle aria-label="Buka navigasi" aria-controls="workspace-sidebar" aria-expanded="false"><x-icon name="menu"/></button><span class="breadcrumb"><span class="breadcrumb-root">Ruang kerja</span><x-icon name="chevron"/><strong>
@yield('title','Ringkasan')</strong></span></div><div class="topbar-right">
@if(config('app.demo_mode'))
<span class="workspace-demo-note" role="note"><span class="demo-indicator"></span>Mode demo</span>
@endif
@can('workspace.search')
@unless(request()->routeIs('search'))
<form class="global-search" action="{{ route('search') }}" method="get" role="search" aria-label="Pencarian workspace">
    <x-search-input label="Cari dokumen atau item" placeholder="Cari di aplikasi" minlength="2" required data-workspace-search>
        <kbd aria-hidden="true">/</kbd>
    </x-search-input>
</form>
<a class="icon-button mobile-search" href="{{ route('search') }}" data-mobile-search aria-label="Cari dokumen atau item"><x-icon name="search"/></a>
@endunless
<a class="icon-button notification" href="{{ route('dashboard') }}#priorities" aria-label="Pekerjaan yang perlu perhatian"><x-icon name="bell"/><span></span></a>
<span class="topbar-divider"></span>
@endcan
<div class="topbar-user"><span class="avatar avatar-small">{{ mb_substr(auth()->user()->name,0,1) }}</span><span class="topbar-user-role">{{ App\Support\Access::ROLES[auth()->user()->role] }}</span></div></div></header>
<main id="main" class="main-content">
@yield('content')
<footer class="page-footer"><span>© {{ date('Y') }} CV Paperbag Abadi</span><span>ISCP <span>·</span> Integrated Supply Chain Platform</span></footer></main></div>
<x-flash-messages/>
@stack('scripts')
</body></html>

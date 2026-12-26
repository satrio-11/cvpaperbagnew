<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Masuk · Paperbag Abadi</title><link rel="icon" href="{{ asset('favicon.svg') }}"><link rel="stylesheet" href="{{ asset('assets/app.css') }}"><script src="{{ asset('assets/app.js') }}" defer></script></head><body class="login-body">
<section class="login-story"><a href="{{ route('login') }}" class="brand"><span class="brand-symbol"><x-icon name="bag"/></span><span>paperbag<span class="brand-abadi">ABADI<span class="brand-dot">.</span></span></span></a><div class="login-story-content"><span class="eyebrow light">INTEGRATED SUPPLY CHAIN PLATFORM · TASKAINMURAH.COM</span><h1>Dari desain menjadi<br>kemasan. Dari pesanan<br>hingga pelanggan.</h1><p>Paperbag, Box Kemasan, dan Tas Kain Spunbond terintegrasi antara Penjualan, Produksi, dan Gudang dalam satu sistem terpusat.</p><div class="login-bags"><x-bag color="cream" category="Spunbond / Furing"/><x-bag color="kraft" category="Tas Kertas"/><x-bag color="navy" category="Box & Kemasan"/></div><div class="login-modules"><span>01 <strong>Penjualan</strong></span><x-icon name="arrow"/><span>02 <strong>Produksi</strong></span><x-icon name="arrow"/><span>03 <strong>Gudang</strong></span></div></div><small>CV Paperbag Abadi · Jl. Ring Road Utara No. 88, Sleman, Yogyakarta.</small></section>
<main class="login-main"><div class="login-card"><span class="login-label"><span class="online-dot"></span> WORKSPACE OPERASIONAL</span><h2>Selamat datang kembali.</h2><p class="muted">Masuk untuk melanjutkan pekerjaan Anda hari ini.</p>
@if($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>
@endif
<form method="post" action="{{ route('login.store') }}">
@csrf
<x-field label="Alamat email" name="email" type="email" placeholder="nama@paperbag.test" autocomplete="username" :required="true" data-testid="login-email"/>
<x-field label="Kata sandi" name="password" type="password" placeholder="Masukkan kata sandi" autocomplete="current-password" :required="true" data-testid="login-password"/>
<label class="checkbox"><input type="checkbox" name="remember" value="1"> Ingat saya di perangkat ini</label><button class="btn btn-primary btn-block" type="submit" data-testid="login-submit">Masuk ke workspace <x-icon name="arrow"/></button></form>
@if(app()->environment('local','testing') && config('app.demo_mode'))
<div class="demo-login"><div class="section-heading"><strong>Jelajahi akun demo</strong><span class="tag">LINGKUNGAN LOKAL</span></div><p>Pilih peran untuk mengisi kredensial, lalu tekan Masuk.</p><select id="demo-role" aria-label="Pilih akun demo"><option value="">Pilih peran operasional...</option>
@foreach(App\Support\Access::ROLES as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>
@endforeach</select><small>Data dan kebijakan dalam demo adalah simulasi.</small></div>
@endif
<div class="login-note"><x-icon name="check"/><span>Akses sesuai peran. Setiap tindakan tercatat.</span></div></div><small class="login-copyright">© {{ date('Y') }} CV Paperbag Abadi · ISCP</small></main></body></html>

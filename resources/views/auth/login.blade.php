<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Masuk · Paperbag Abadi</title><link rel="icon" href="{{ asset('favicon.svg') }}"><link rel="stylesheet" href="{{ asset('assets/app.css') }}"><script src="{{ asset('assets/app.js') }}" defer></script><x-readable-assets/></head><body class="login-body">
<section class="login-story">
    <a href="{{ route('login') }}" class="brand"><span class="brand-symbol"><x-icon name="bag"/></span><span>paperbag<span class="brand-abadi">ABADI<span class="brand-dot">.</span></span></span></a>
    <div class="login-story-content">
        <h2>Dari ide menjadi karya. Dari pesanan hingga pelanggan.</h2>
        <p>Penjualan, produksi, dan gudang terhubung dalam satu ruang kerja yang lebih sederhana.</p>
        <div class="login-bags" aria-hidden="true"><x-bag color="cream"/><x-bag color="kraft"/><x-bag color="navy"/></div>
    </div>
</section>
<main class="login-main"><x-reading-tools/><div class="login-card"><h1>Selamat datang kembali.</h1><p class="muted">Masuk untuk melanjutkan pekerjaan Anda hari ini.</p>
@if($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>
@endif
<form method="post" action="{{ route('login.store') }}">
@csrf
<x-field label="Alamat email" name="email" type="email" placeholder="nama@paperbag.test" autocomplete="username" :required="true" data-testid="login-email"/>
<x-field label="Kata sandi" name="password" type="password" placeholder="Masukkan kata sandi" autocomplete="current-password" :required="true" data-testid="login-password"/>
<label class="checkbox"><input type="checkbox" name="remember" value="1"> Ingat saya di perangkat ini</label><button class="btn btn-primary btn-block" type="submit" data-testid="login-submit">Masuk ke aplikasi <x-icon name="arrow"/></button></form>
@if(app()->environment('local','testing') && config('app.demo_mode'))
<div class="demo-login"><div class="section-heading"><strong>Jelajahi akun demo</strong><span class="tag">LINGKUNGAN LOKAL</span></div><p>Pilih peran untuk mengisi kredensial, lalu tekan Masuk.</p><select id="demo-role" aria-label="Pilih akun demo"><option value="">Pilih peran operasional...</option>
@foreach(App\Support\Access::ROLES as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>
@endforeach</select><small>Data dan kebijakan dalam demo adalah simulasi.</small></div>
@endif
<div class="login-note"><x-icon name="check"/><span>Akses sesuai peran. Setiap tindakan tercatat.</span></div></div><small class="login-copyright">© {{ date('Y') }} CV Paperbag Abadi · ISCP</small></main></body></html>

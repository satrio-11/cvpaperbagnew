<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Masuk · Paperbag Abadi</title><link rel="icon" href="{{ asset('favicon.svg') }}"><link rel="stylesheet" href="{{ asset('assets/app.css') }}"><script src="{{ asset('assets/app.js') }}" defer></script><x-readable-assets/></head><body class="login-body">
<section class="login-story">
    <a href="{{ route('login') }}" class="brand"><span class="brand-symbol"><x-icon name="bag"/></span><span>paperbag<span class="brand-abadi">ABADI<span class="brand-dot">.</span></span></span></a>
    <div class="login-story-content">
        <h2>Ruang kerja operasional</h2>
        <p>Penjualan, produksi, dan gudang CV Paperbag Abadi.</p>
        <div class="login-bags" aria-hidden="true"><x-bag color="cream"/><x-bag color="kraft"/><x-bag color="navy"/></div>
    </div>
</section>
<main class="login-main"><div class="login-card"><h1>Masuk ke akun</h1>
@if($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>
@endif
<form method="post" action="{{ route('login.store') }}">
@csrf
<x-field label="Alamat email" name="email" type="email" placeholder="nama@paperbag.test" autocomplete="username" :required="true" data-testid="login-email"/>
<x-field label="Kata sandi" name="password" type="password" placeholder="Masukkan kata sandi" autocomplete="current-password" :required="true" data-testid="login-password"/>
<label class="checkbox"><input type="checkbox" name="remember" value="1"> Ingat saya di perangkat ini</label><button class="btn btn-primary btn-block" type="submit" data-testid="login-submit">Masuk ke aplikasi <x-icon name="arrow"/></button></form>
@if($quickAccessEnabled)
<details class="quick-access-panel">
    <summary>Akses Cepat Peran</summary>
    <div class="quick-access-body">
        <x-field label="Peran" name="quick_role" inputId="quick-role-select">
            <select id="quick-role-select" data-quick-role data-empty="true" autocomplete="off" aria-describedby="quick-role-status">
                <option value="" selected disabled hidden>Pilih peran</option>
                @foreach($quickRoles as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
        </x-field>
        <small id="quick-role-status" class="quick-access-status" role="status" aria-live="polite" hidden></small>
    </div>
</details>
@endif
</div><footer class="login-footer"><x-reading-tools/><small class="login-copyright">© {{ date('Y') }} CV Paperbag Abadi</small></footer></main></body></html>

<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>
@yield('code') · Paperbag Abadi</title><link rel="icon" href="{{ asset('favicon.svg') }}"><link rel="stylesheet" href="{{ asset('assets/app.css') }}"><x-readable-assets/></head><body class="error-body"><main class="form-panel error-card"><span class="stat-icon tone-yellow" style="margin:0 auto 22px"><x-icon name="help"/></span><span class="eyebrow muted" style="display:block;margin-bottom:12px">PAPERBAG ABADI ·
@yield('code')</span><h1>
@yield('heading')</h1><p class="muted">
@yield('message')</p><a class="btn btn-primary" href="{{ auth()->check() ? route('dashboard') : route('login') }}">{{ auth()->check() ? 'Kembali ke ringkasan' : 'Ke halaman masuk' }} <x-icon name="arrow"/></a><x-reading-tools/></main></body></html>

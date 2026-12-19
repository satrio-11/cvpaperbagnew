<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>
@yield('code') · Paperbag Abadi</title><link rel="icon" href="{{ asset('favicon.svg') }}"><link rel="stylesheet" href="{{ asset('assets/app.css') }}"></head><body style="min-height:100vh;display:grid;place-items:center;padding:30px"><main class="form-panel" style="max-width:490px;text-align:center;padding:40px"><span class="stat-icon tone-yellow" style="margin:0 auto 22px"><x-icon name="help"/></span><span class="eyebrow muted" style="display:block;margin-bottom:12px">PAPERBAG ABADI · 
@yield('code')</span><h1 style="font-size:24px">
@yield('heading')</h1><p class="muted" style="margin:17px 0 25px;font-size:13px">
@yield('message')</p><a class="btn btn-primary" href="{{ auth()->check() ? route('dashboard') : route('login') }}">{{ auth()->check() ? 'Kembali ke ringkasan' : 'Ke halaman masuk' }} <x-icon name="arrow"/></a></main></body></html>

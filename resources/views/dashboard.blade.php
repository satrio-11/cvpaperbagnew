
@extends('layouts.app')
@section('title','Ringkasan')
@section('content')
<div class="page-heading"><div><h1>Ringkasan operasional</h1><p>Seluruh proses terhubung. Setiap pekerjaan lebih terarah.</p></div><div class="heading-actions"><span class="date-pill"><x-icon name="calendar"/>{{ now()->translatedFormat('l, d M Y') }}</span>
@can('sales.manage')<a class="btn btn-primary" href="{{ route('orders.create') }}"><x-icon name="plus"/>Buat pesanan</a>
@endcan</div></div>
<section class="welcome-banner"><div class="welcome-text"><div class="welcome-greeting"><span>✦</span> Selamat {{ now()->hour < 11 ? 'pagi' : (now()->hour < 15 ? 'siang' : (now()->hour < 18 ? 'sore' : 'malam')) }}, {{ explode(' ',auth()->user()->name)[0] }}.</div><h2>Kerja lebih sederhana.<br>Hasil lebih berarti.</h2><p>Pantau pesanan, jaga kualitas produksi, dan pastikan setiap barang sampai pada tujuannya.</p><a class="welcome-link" href="#priorities">Lihat pekerjaan hari ini <x-icon name="arrow"/></a></div><div class="welcome-art"><x-bag color="cream"/><x-bag color="kraft"/></div><span class="hero-label">MADE WITH CARE. MANAGED WITH CLARITY.</span></section>
<div class="stats-grid">
@foreach($cards as $card)<a href="{{ $card['href'] }}" class="stat-card"><div class="stat-top"><span>{{ $card['label'] }}</span><span class="stat-icon tone-{{ $card['tone'] }}"><x-icon :name="$card['icon']"/></span></div><strong class="stat-number">{{ $card['value'] }}</strong><span class="stat-note">{{ $card['note'] }}</span></a>
@endforeach</div>
<div class="dashboard-grid"><section class="panel">
@if(in_array($role,['sales','leader']))
<div class="panel-header"><div><h2>Aktivitas penjualan</h2><p>Nilai pesanan sah dalam 7 hari terakhir</p></div><span class="chart-legend"><span></span>Penjualan</span></div>
@php($max=max(1,collect($chart)->max('amount')))
<div class="chart-container"><div class="bar-chart" role="img" aria-label="Grafik nilai pesanan yang disahkan selama tujuh hari terakhir"><div class="chart-y"><span>{{ App\Support\Format::short($max) }}</span><span>{{ App\Support\Format::short($max/2) }}</span><span>Rp0</span></div><div class="chart-columns">
@foreach($chart as $day)<div class="chart-column" title="{{ $day['label'] }}: {{ App\Support\Format::money($day['amount']) }}"><div class="chart-bar" style="height:{{ max(1,$day['amount']/$max*96) }}%"></div><span>{{ $day['label'] }}</span></div>
@endforeach</div></div></div><div class="chart-summary"><strong>{{ App\Support\Format::money(collect($chart)->sum('amount')) }}</strong><small>Total penjualan sah 7 hari terakhir</small></div>
@else
<div class="panel-header"><div><h2>{{ auth()->user()->can('warehouse.execute') ? 'Penerimaan hasil produksi' : 'Progres pekerjaan' }}</h2><p>Hasil lolos QC final terhadap target SPK</p></div><a class="btn-link" href="{{ auth()->user()->can('warehouse.execute') ? route('warehouse.tasks') : route('production.index') }}">Lihat pekerjaan <x-icon name="arrow"/></a></div><div class="chart-work">
@forelse($works->take(4) as $work)<a class="chart-work-item" href="{{ route('production.show',$work) }}" style="display:block"><div><strong>{{ $work->number }}</strong><span>{{ $work->final_passed }} / {{ $work->quantity }} pcs</span></div><div class="progress-track"><div class="progress-fill" style="width:{{ min(100,$work->final_passed/$work->quantity*100) }}%"></div></div></a>
@empty<x-empty title="Belum ada SPK aktif" description="SPK yang diterbitkan akan muncul di sini."/>
@endforelse</div>
@endif</section>
<section class="panel" id="priorities"><div class="panel-header"><h2 class="panel-title-icon"><x-icon name="clock"/>Perlu perhatian</h2><span class="count-pill">{{ count($priorities) }}</span></div><div class="priority-list">
@forelse($priorities as $priority)<a class="priority-item" href="{{ $priority['href'] }}"><span class="stat-icon tone-{{ $priority['tone'] }}"><x-icon :name="$priority['icon']"/></span><div><strong>{{ $priority['title'] }}</strong><p>{{ $priority['description'] }}</p></div><x-icon name="chevron"/></a>
@empty<x-empty title="Semua tertangani" description="Tidak ada pekerjaan mendesak saat ini." icon="check"/>
@endforelse</div><div class="priority-footer"><x-icon name="help"/>Diperbarui dari transaksi dan persediaan saat ini</div></section></div>
<div class="dashboard-grid">
@canany(['sales.view','warehouse.execute'])
<section class="panel"><div class="panel-header"><div><h2>{{ auth()->user()->can('sales.view') ? 'Pesanan terbaru' : 'Pemenuhan pesanan terbaru' }}</h2></div><a href="{{ auth()->user()->can('sales.view') ? route('orders.index') : route('warehouse.tasks') }}" class="btn-link">Lihat daftar <x-icon name="arrow"/></a></div><div class="table-wrap"><table><thead><tr><th>Pesanan</th><th>Jenis</th>
@can('sales.private')<th>Total</th>
@endcan<th>Status</th><th></th></tr></thead><tbody>
@forelse($recent as $order)<tr><td><a class="document-link" href="{{ route('orders.show',$order) }}">{{ $order->number }}</a><span class="subtext">{{ Str::limit($order->title,26) }}</span></td><td><span class="type-label">{{ $order->type==='custom' ? 'Custom' : 'Ready Stock' }}</span></td>
@can('sales.private')<td><strong>{{ App\Support\Format::money($order->total) }}</strong></td>
@endcan<td><x-badge :value="$order->label"/></td><td><a class="icon-button" href="{{ route('orders.show',$order) }}" aria-label="Buka {{ $order->number }}"><x-icon name="chevron"/></a></td></tr>
@empty<tr><td colspan="5"><x-empty title="Mulai dari pesanan pertama" description="Pesanan yang dicatat akan terhubung ke produksi dan gudang."/></td></tr>
@endforelse</tbody></table></div><div class="table-footer"><span>Menampilkan {{ $recent->count() }} pesanan terbaru</span><span>Data tersimpan terpusat</span></div></section>
@endcanany
<section class="panel"><div class="panel-header"><h2>Aktivitas terbaru</h2><span class="tag">RIWAYAT SISTEM</span></div><div class="panel-body"><x-timeline :events="$events"/></div></section></div>
@endsection

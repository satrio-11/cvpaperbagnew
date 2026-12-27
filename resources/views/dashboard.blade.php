
@extends('layouts.app')
@section('title','Ringkasan')
@section('content')
<div class="page-heading"><h1>Ringkasan operasional</h1><div class="heading-actions"><span class="date-pill"><x-icon name="calendar"/>{{ now()->translatedFormat('l, d M Y') }}</span>
@can('sales.manage')<a class="btn btn-primary" href="{{ route('orders.create') }}"><x-icon name="plus"/>Buat pesanan</a>
@endcan</div></div>
<div class="stats-grid">
@foreach($cards as $card)<a href="{{ $card['href'] }}" class="stat-card"><div class="stat-top"><span>{{ $card['label'] }}</span><span class="stat-icon tone-{{ $card['tone'] }}"><x-icon :name="$card['icon']"/></span></div><strong class="stat-number">{{ $card['value'] }}</strong><span class="stat-note">{{ $card['note'] }}</span></a>
@endforeach</div>
<div class="dashboard-grid"><section class="panel">
@if($role==='sales')
@include('dashboard.recent-orders-body')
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
@if($role==='sales')
<section class="panel">@include('dashboard.sales-chart')</section>
@else
@include('dashboard.recent-orders')
@endif
@endcanany
<section class="panel"><div class="panel-header"><h2>Aktivitas terbaru</h2><span class="tag">RIWAYAT SISTEM</span></div><div class="panel-body"><x-timeline :events="$events"/></div></section></div>
@endsection

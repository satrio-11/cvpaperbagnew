
@extends('layouts.app')
@section('title','Ringkasan')
@section('content')
<div class="page-heading"><h1>Ringkasan operasional</h1><div class="heading-actions"><span class="date-pill"><x-icon name="calendar"/>{{ now()->translatedFormat('l, d M Y') }}</span>
@can('sales.manage')<a class="btn btn-primary" href="{{ route('orders.create') }}"><x-icon name="plus"/>Buat pesanan</a>
@endcan</div></div>
<div @class(['stats-grid dashboard-metrics', 'is-five' => count($cards) === 5])>
@foreach($cards as $card)<a href="{{ $card['href'] }}" class="stat-card"><div class="stat-top"><span>{{ $card['label'] }}</span><span class="stat-icon tone-{{ $card['tone'] }}"><x-icon :name="$card['icon']"/></span></div><strong class="stat-number">{{ $card['value'] }}</strong><span class="stat-note">{{ $card['note'] }}</span></a>
@endforeach</div>
<div class="dashboard-grid"><section class="panel">
@if($role==='sales')
@include('dashboard.sales-chart')
@else
<div class="panel-header"><div><h2>{{ auth()->user()->can('warehouse.view') ? 'Penerimaan hasil produksi' : 'Progres pekerjaan' }}</h2><p>Hasil lolos QC final terhadap target SPK</p></div><a class="btn-link" href="{{ auth()->user()->can('warehouse.view') ? route('warehouse.tasks', ['group' => 'in', 'tab' => 'produksi']) : ($role === 'qc' ? route('quality.index') : route('production.index')) }}">{{ $role === 'qc' ? 'Lihat antrean QC' : 'Lihat pekerjaan' }} <x-icon name="arrow"/></a></div><div class="chart-work">
@forelse($works->take(4) as $work)<a class="chart-work-item" href="{{ route('production.show',$work) }}" style="display:block"><div><strong>{{ $work->number }}</strong><span>Lolos QC {{ $work->final_passed }} · Menunggu terima {{ max(0, $work->final_passed - $work->received) }} · Diterima {{ $work->received }} / {{ $work->quantity }} pcs</span></div><div class="progress-track"><div class="progress-fill" style="width:{{ min(100,$work->received/$work->quantity*100) }}%"></div></div></a>
@empty<x-empty title="Belum ada SPK aktif" description="SPK yang diterbitkan akan muncul di sini."/>
@endforelse</div>
@endif</section>
<section class="panel" id="priorities"><div class="panel-header"><h2 class="panel-title-icon"><x-icon name="clock"/>Perlu perhatian</h2><span class="count-pill">{{ count($priorities) }}</span></div><div class="priority-list">
@forelse($priorities as $priority)<a class="priority-item" href="{{ $priority['href'] }}"><span class="stat-icon tone-{{ $priority['tone'] }}"><x-icon :name="$priority['icon']"/></span><div><strong>{{ $priority['title'] }}</strong><p>{{ $priority['description'] }}</p></div><x-icon name="chevron"/></a>
@empty<x-empty title="Semua tertangani" description="Tidak ada pekerjaan mendesak saat ini." icon="check"/>
@endforelse</div></section></div>
<div @class(['dashboard-grid', 'is-single' => ! auth()->user()->canAny(['sales.view', 'warehouse.execute'])])>
@canany(['sales.view','warehouse.execute'])
@include('dashboard.recent-orders')
@endcanany
<section class="panel"><div class="panel-header"><h2>Aktivitas terbaru</h2></div><div class="panel-body"><x-timeline :events="$events"/></div></section></div>
@endsection

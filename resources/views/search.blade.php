
@extends('layouts.app')
@section('title','Pencarian')
@section('content')
<div class="page-heading"><h1>Pencarian</h1></div>
<section class="panel filter-panel">
    <x-filter-bar :action="route('search')" label="Pencarian workspace" submit="Cari">
        <x-search-input label="Cari dokumen atau item" :value="$term" minlength="2" required data-workspace-search/>
    </x-filter-bar>
</section>
@if($term !== null && empty($results))
<section class="panel"><x-empty title="Tidak ada hasil" :description="'Tidak ada dokumen atau item yang cocok dengan “'.$term.'”.'" icon="search"/></section>
@endif
<div class="detail-stack">
@foreach($results as $group)
<section class="panel"><div class="panel-header"><h2>{{ $group['label'] }}</h2><span class="count-pill">{{ $group['rows']->count() }}</span></div><div class="panel-body">
@foreach($group['rows'] as $row)
<a class="priority-item" href="{{ route($group['route'], $group['route'] === 'catalog' ? ['q' => $row->name] : $row) }}">
    <span class="stat-icon tone-blue"><x-icon :name="$group['icon']"/></span>
    <div><strong>{{ $row->number ?? $row->code }}</strong><p>{{ $row->title ?? $row->name ?? '' }}</p></div>
    <x-icon name="chevron"/>
</a>
@endforeach</div></section>
@endforeach</div>
@endsection

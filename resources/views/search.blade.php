
@extends('layouts.app')
@section('title','Pencarian')
@section('content')
<div class="page-heading"><div><h1>Hasil pencarian</h1><p>Pencarian “{{ request('q') }}” pada dokumen dan item yang relevan.</p></div></div><div class="detail-stack">
@foreach($results as $group)
<section class="panel"><div class="panel-header"><h2>{{ $group['label'] }}</h2><span class="count-pill">{{ $group['rows']->count() }}</span></div><div class="panel-body">
@forelse($group['rows'] as $row)
<a class="priority-item" href="{{ route($group['route'], $group['route'] === 'catalog' ? ['q' => $row->name] : $row) }}">
    <span class="stat-icon tone-blue"><x-icon :name="$group['icon']"/></span>
    <div><strong>{{ $row->number ?? $row->code }}</strong><p>{{ $row->title ?? $row->name ?? '' }}</p></div>
    <x-icon name="chevron"/>
</a>
@empty<p class="muted"><small>Tidak ada hasil yang sesuai.</small></p>
@endforelse</div></section>
@endforeach</div>
@endsection


@extends('layouts.app')
@section('title','Laporan')
@section('content')
@php($labels=App\Support\Access::REPORTS)
<div class="page-heading">
    <h1>Laporan operasional</h1>
    <div class="heading-actions">
        <a class="btn btn-outline" href="{{ route('reports',['module'=>$module,'from'=>$from,'to'=>$to,'type'=>$type,'print'=>1]) }}" target="_blank"><x-icon name="print"/>Cetak / PDF</a>
        <a class="btn btn-outline" href="{{ route('reports',['module'=>$module,'from'=>$from,'to'=>$to,'type'=>$type,'export'=>'csv']) }}"><x-icon name="download"/>Ekspor CSV</a>
        <a class="btn btn-primary" href="{{ route('reports',['module'=>$module,'from'=>$from,'to'=>$to,'type'=>$type,'export'=>'xlsx']) }}"><x-icon name="download"/>Ekspor Excel (.xlsx)</a>
    </div>
</div>
<section class="panel filter-panel"><nav class="tabs" aria-label="Jenis laporan">
@foreach($modules as $key)
<a class="tab {{ $module===$key ? 'active':'' }}" href="{{ route('reports',['module'=>$key,'from'=>$from,'to'=>$to,'type'=>$type]) }}">{{ $labels[$key] }}</a>
@endforeach</nav>
<x-filter-bar :action="route('reports')" :reset="request()->anyFilled(['from','to','type']) ? route('reports',['module'=>$module]) : null" label="Filter laporan">
<input type="hidden" name="module" value="{{ $module }}">
<label class="filter-field"><span>Dari</span><input type="date" name="from" value="{{ $from }}" required></label>
<label class="filter-field"><span>Sampai</span><input type="date" name="to" value="{{ $to }}" required></label>
@if(in_array($module,['sales','payments'],true))
<select name="type" aria-label="Jenis pesanan">
<option value="">Semua pesanan</option>
<option value="ready" @selected($type==='ready')>Ready Stock</option>
<option value="custom" @selected($type==='custom')>Custom</option>
</select>
@endif
</x-filter-bar>
</section>
<div class="metric-row">
@foreach($data['summary'] as $key=>$value)<div class="metric"><small>{{ $key }}</small><strong>{{ $value }}</strong></div>
@endforeach</div><div class="inline-note"><strong>Dasar perhitungan</strong> {{ $data['basis'] }}</div><section class="panel section-gap"><div class="panel-header"><h2>Rincian {{ strtolower($labels[$module]) }}</h2><span class="filter-count">{{ $data['rows']->count() }} baris</span></div><div class="table-wrap"><table><thead><tr>
@foreach($data['columns'] as $column)<th>{{ $column }}</th>
@endforeach</tr></thead><tbody>
@forelse($data['rows'] as $row)<tr>
@foreach($row as $cell)<td>
    @if($module === 'inventory' && $loop->last)<x-badge :value="$cell"/>
    @else{{ $cell }}
    @endif
</td>
@endforeach</tr>
@empty<tr><td colspan="{{ count($data['columns']) }}"><x-empty title="Tidak ada transaksi pada periode ini" description="Coba rentang tanggal lain." icon="chart"/></td></tr>
@endforelse</tbody></table></div></section>
@endsection

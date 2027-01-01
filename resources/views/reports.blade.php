@extends('layouts.app')
@section('title','Laporan')
@section('content')
@php
    $labels = App\Support\Access::REPORTS;
    $summaryCount = count($data['summary']);
    $metricGridClass = match ($summaryCount) {
        2 => 'is-two',
        3 => 'is-three',
        4 => 'is-four',
        6 => 'is-three',
        default => 'is-four',
    };
    $moneyCols = $data['money_cols'] ?? [];
    $rightCols = $data['right_cols'] ?? [];
    $rows = isset($paginator) ? $paginator : $data['rows'];
@endphp
<div class="page-heading">
    <h1>Laporan operasional</h1>
    <div class="report-export-group" role="group" aria-label="Ekspor laporan">
        <a class="btn btn-outline btn-sm" href="{{ route('reports',['module'=>$module,'from'=>$from,'to'=>$to,'type'=>$type,'print'=>1]) }}" target="_blank"><x-icon name="print"/>Cetak / PDF</a>
        <a class="btn btn-outline btn-sm" href="{{ route('reports',['module'=>$module,'from'=>$from,'to'=>$to,'type'=>$type,'export'=>'csv']) }}"><x-icon name="download"/>Ekspor CSV</a>
    </div>
</div>

<section class="panel filter-panel">
    <nav class="tabs" aria-label="Jenis laporan">
        @foreach($modules as $key)
            <a class="tab {{ $module===$key ? 'active':'' }}" href="{{ route('reports',['module'=>$key,'from'=>$from,'to'=>$to,'type'=>$type]) }}">{{ $labels[$key] }}</a>
        @endforeach
    </nav>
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

<div class="metric-row report-metrics {{ $metricGridClass }}">
    @foreach($data['summary'] as $key=>$value)
        <div class="metric">
            <small>{{ $key }}</small>
            <strong class="tabular-nums">{{ $value }}</strong>
        </div>
    @endforeach
</div>

<section class="panel section-gap">
    <div class="panel-header">
        <h2>Rincian {{ strtolower($labels[$module]) }}</h2>
        <span class="filter-count">{{ $data['rows']->count() }} baris</span>
    </div>
    <div class="table-wrap">
        <table class="report-table">
            <thead>
                <tr>
                    @foreach($data['columns'] as $idx => $column)
                        <th @class(['text-right' => in_array($idx, $rightCols, true)])>{{ $column }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                    <tr>
                        @foreach($row as $idx => $cell)
                            <td @class(['text-right tabular-nums' => in_array($idx, $rightCols, true)])>
                                @if($module === 'inventory' && $loop->last)
                                    <x-badge :value="$cell"/>
                                @elseif(in_array($idx, $moneyCols, true) && is_numeric($cell))
                                    {{ App\Support\Format::money((int) $cell) }}
                                @else
                                    {{ $cell }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ count($data['columns']) }}"><x-empty title="Tidak ada transaksi pada periode ini" description="Coba rentang tanggal lain." icon="chart"/></td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if(isset($paginator) && $paginator->hasPages())
        {{ $paginator->links() }}
    @endif
</section>
@endsection

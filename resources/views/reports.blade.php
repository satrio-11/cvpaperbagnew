
@extends('layouts.app')
@section('title','Laporan')
@section('content')
@php($labels=App\Support\Access::REPORTS)
<div class="page-heading"><div><h1>Laporan operasional</h1><p>Angka yang bisa ditelusuri ke transaksi sumber dan periode yang jelas.</p></div><div class="heading-actions"><a class="btn btn-outline" href="{{ route('reports',array_merge(request()->query(),['module'=>$module,'from'=>$from,'to'=>$to,'print'=>1])) }}" target="_blank"><x-icon name="print"/>Cetak / PDF</a><a class="btn btn-primary" href="{{ route('reports',['module'=>$module,'from'=>$from,'to'=>$to,'type'=>$type,'export'=>'csv']) }}"><x-icon name="download"/>Ekspor CSV</a></div></div><section class="panel" style="margin-bottom:23px"><nav class="tabs">
@foreach($modules as $key)
<a class="tab {{ $module===$key ? 'active':'' }}" href="{{ route('reports',['module'=>$key,'from'=>$from,'to'=>$to,'type'=>$type]) }}">{{ $labels[$key] }}</a>
@endforeach</nav><div class="toolbar"><form class="filters"><input type="hidden" name="module" value="{{ $module }}"><label for="from" class="muted"><small>Dari</small></label><input id="from" type="date" name="from" value="{{ $from }}" required><label for="to" class="muted"><small>Sampai</small></label><input id="to" type="date" name="to" value="{{ $to }}" required>@if(in_array($module,['sales','payments'],true))
<label for="type" class="muted">Jenis</label>
<select name="type" id="type">
<option value="">Semua pesanan</option>
<option value="ready" @selected($type==='ready')>Ready Stock</option>
<option value="custom" @selected($type==='custom')>Custom</option>
</select>
@endif
<button class="btn btn-primary btn-sm">Tampilkan</button></form></div></section><div class="metric-row">
@foreach($data['summary'] as $key=>$value)<div class="metric"><small>{{ $key }}</small><strong>{{ $value }}</strong></div>
@endforeach</div><div class="inline-note" style="margin-bottom:22px"><strong>Dasar perhitungan:</strong> {{ $data['basis'] }}</div><section class="panel"><div class="panel-header"><h2>Rincian {{ strtolower($labels[$module]) }}</h2><span class="tag">{{ $data['rows']->count() }} BARIS</span></div><div class="table-wrap"><table><thead><tr>
@foreach($data['columns'] as $column)<th>{{ $column }}</th>
@endforeach</tr></thead><tbody>
@forelse($data['rows'] as $row)<tr>
@foreach($row as $cell)<td>{{ $cell }}</td>
@endforeach</tr>
@empty<tr><td colspan="{{ count($data['columns']) }}"><x-empty title="Tidak ada transaksi pada periode ini" description="Coba rentang tanggal lain." icon="chart"/></td></tr>
@endforelse</tbody></table></div></section>
@endsection

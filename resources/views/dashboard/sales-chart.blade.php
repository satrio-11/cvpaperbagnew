<div class="panel-header"><div><h2>Aktivitas penjualan</h2><p>Nilai pesanan sah dalam 7 hari terakhir</p></div><span class="chart-legend"><span></span>Penjualan</span></div>
@php($max=max(1,collect($chart)->max('amount')))
<div class="chart-container"><div class="bar-chart" role="img" aria-label="Grafik nilai pesanan yang disahkan selama tujuh hari terakhir"><div class="chart-y"><span>{{ App\Support\Format::short($max) }}</span><span>{{ App\Support\Format::short($max/2) }}</span><span>Rp0</span></div><div class="chart-columns">
@foreach($chart as $day)<div class="chart-column" title="{{ $day['label'] }}: {{ App\Support\Format::money($day['amount']) }}"><div class="chart-bar" style="height:{{ max(1,$day['amount']/$max*96) }}%"></div><span>{{ $day['label'] }}</span></div>
@endforeach</div></div></div><div class="chart-summary"><strong>{{ App\Support\Format::money(collect($chart)->sum('amount')) }}</strong><small>Total penjualan sah 7 hari terakhir</small></div>

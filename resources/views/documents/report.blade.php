
@extends('documents.layout')
@section('document-title','Laporan '.['sales'=>'Penjualan','production'=>'Produksi','warehouse'=>'Gudang'][$module])
@section('document-number',$from.' s.d. '.$to)
@section('sheet-class','report-sheet')
@section('body')
<div class="summary">
@foreach($data['summary'] as $label=>$value)<div><span class="label">{{ $label }}</span><strong>{{ $value }}</strong></div>
@endforeach</div><div class="note">{{ $data['basis'] }}</div><table><thead><tr>
@foreach($data['columns'] as $column)<th>{{ $column }}</th>
@endforeach</tr></thead><tbody>
@forelse($data['rows'] as $row)<tr>
@foreach($row as $cell)<td>{{ $cell }}</td>
@endforeach</tr>
@empty<tr><td colspan="{{ count($data['columns']) }}">Tidak ada transaksi pada periode ini.</td></tr>
@endforelse</tbody></table>
@endsection

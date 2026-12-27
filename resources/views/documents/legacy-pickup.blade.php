@extends('documents.layout')
@section('document-title','Arsip bukti pengambilan')
@section('document-number',$document->number)
@section('body')
<p>Pesanan <strong>{{ $document->order->number }}</strong> · Versi {{ $document->order_version }}</p>
<p>Pembeli <strong>{{ $document->order->buyer_name }}</strong> · Pengambil <strong>{{ $document->recipient }}</strong></p>
<p>Lokasi {{ $document->location }} · Terbit {{ $document->created_at->format('d/m/Y H:i') }} oleh {{ $document->creator->name }}</p>
@if($document->voided_at)<p>Dibatalkan {{ $document->voided_at->format('d/m/Y H:i') }}</p>@endif
<table><thead><tr><th>Barang</th><th>Jumlah pada otorisasi</th></tr></thead><tbody>
@foreach($document->lines as $line)<tr><td>{{ $line['name'] }}</td><td>{{ $line['quantity'] }} pcs</td></tr>@endforeach
</tbody></table>
@endsection

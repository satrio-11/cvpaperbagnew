@extends('documents.layout')
@section('document-title',$transfer->operatorIsReceiver() ? ($transfer->sent_at ? 'Bukti Serah Terima Bahan' : 'Perintah Pengeluaran Bahan') : 'Bukti Serah Terima Produksi')
@section('document-number',$transfer->number)
@section('document-back',route('production.show',$transfer->work).'#serah-terima-'.$transfer->id)
@section('body')
@php($work = $transfer->work)
@php($unit = $transfer->material?->item->unit ?? 'pcs')
@php($source = $work->productionRequest)
@php($item = $transfer->material?->item ?? $source->item)
<div class="meta">
    <div><span class="label">SPK dan tujuan</span><strong>{{ $work->number }}</strong>
        <p>{{ App\Models\WorkTransfer::KINDS[$transfer->kind] }} · {{ $transfer->operatorIsReceiver() ? 'Gudang ke Produksi' : 'Produksi ke Gudang' }}<br>Operator {{ $work->operator->name }}</p>
        <p>{{ $source->orderLine?->order?->number ?? $source->number }} · {{ $source->type === 'custom' ? 'Custom' : 'Restock' }}</p>
    </div>
    <div><span class="label">Status dokumen</span><strong>{{ $transfer->label }}</strong>
        <p>Mulai produksi {{ $work->start_date->format('d/m/Y') }}<br>
        Bahan siap {{ $work->start_date->copy()->subDays((int) App\Support\Settings::get('material_ready_days', 1))->format('d/m/Y') }}
        @if($transfer->sent_at)<br>Keluar {{ $transfer->sent_at->format('d/m/Y H:i') }}@endif</p>
    </div>
</div>
<table>
    <thead><tr><th>Barang</th><th class="right">Diminta</th><th class="right">Disiapkan</th><th class="right">Keluar</th><th class="right">Diterima baik</th><th class="right">Sisa</th></tr></thead>
    <tbody><tr><td>{{ $item->code }} · {{ $item->name }}</td>
        <td class="right">{{ App\Support\Format::qty($transfer->addition?->quantity ?? $transfer->material?->initial ?? $transfer->quantity) }} {{ $unit }}</td>
        <td class="right">{{ App\Support\Format::qty($transfer->quantity) }} {{ $unit }}</td>
        <td class="right">{{ $transfer->sent_at ? App\Support\Format::qty($transfer->quantity) : 0 }} {{ $unit }}</td>
        <td class="right">{{ App\Support\Format::qty($transfer->received) }} {{ $unit }}</td>
        <td class="right">{{ $transfer->cancelled_at ? 0 : App\Support\Format::qty($transfer->remaining) }} {{ $unit }}</td>
    </tr></tbody>
</table>
<table><thead><tr><th>Waktu</th><th>Petugas</th><th>Kejadian</th><th>Jumlah</th></tr></thead>
    <tbody>@foreach($transfer->events as $event)
        <tr><td>{{ $event->created_at->format('d/m/Y H:i') }}</td><td>{{ $event->actor->name }}</td>
            <td>{{ App\Models\WorkTransfer::EVENTS[$event->action] }}<small>{{ $event->notes }}</small></td>
            <td>{{ App\Support\Format::qty($event->quantity) }} {{ $unit }}</td></tr>
    @endforeach</tbody>
</table>
<div class="signatures"><div>{{ $transfer->operatorIsReceiver() ? 'Petugas Gudang' : 'Petugas Produksi' }}<strong>{{ $transfer->events->firstWhere('action','send')?->actor->name ?? ' ' }}</strong></div>
    <div>Penerima<strong>{{ $transfer->events->last(fn ($event) => in_array($event->action,['receive','received_partial'],true))?->actor->name ?? ' ' }}</strong></div></div>
@endsection

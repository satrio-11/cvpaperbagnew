@extends('layouts.app')
@section('title','Pantauan pembayaran')
@section('content')
<div class="page-heading">
    <div>
        <h1>Pantauan pembayaran</h1>
        <p>Penerimaan dana, bukti tertunda, dan refund dari semua pesanan.</p>
    </div>
</div>
<div class="metric-row report-metrics is-three">
    <div class="metric"><small>Menunggu konfirmasi</small><strong>{{ $summary['pending'] ?? 0 }}</strong></div>
    <div class="metric"><small>Sudah dikonfirmasi</small><strong>{{ $summary['verified'] ?? 0 }}</strong></div>
    <div class="metric"><small>Ditolak</small><strong>{{ $summary['rejected'] ?? 0 }}</strong></div>
</div>
<section class="panel filter-panel">
    <x-filter-bar :action="route('payments.index')" :reset="request()->anyFilled(['q','status']) ? route('payments.index') : null" :count="$payments->total().' pembayaran'" label="Filter pembayaran">
        <x-search-input label="Cari nomor pesanan" :value="request('q')"/>
        <select name="status" aria-label="Status pembayaran">
            <option value="">Semua status</option>
            @foreach(App\Models\Payment::STATUSES as $value=>$label)
            <option value="{{ $value }}" @selected(request('status')===$value)>{{ $label }}</option>
            @endforeach
        </select>
    </x-filter-bar>
</section>
<div class="work-list">
@forelse($payments as $payment)
    <section class="form-panel payment-card" id="pembayaran-{{ $payment->id }}">
        <div class="work-card-top">
            <div>
                @can('order.read',$payment->order)<a class="document-link" href="{{ route('orders.show',$payment->order) }}">{{ $payment->order->number }}</a>
                @else<strong>{{ $payment->order->number }}</strong>@endcan
                <h3>{{ $payment->order->customer_name }} · {{ $payment->kind === 'refund' ? 'Refund' : 'Penerimaan' }}</h3>
                <p class="subtext">Dicatat oleh {{ $payment->creator->name }} · {{ $payment->created_at->format('d/m/Y H:i') }}</p>
            </div>
            <div class="payment-amount">
                <strong>{{ App\Support\Format::money($payment->amount) }}</strong>
                <x-badge :value="$payment->status_label"/>
            </div>
        </div>
        <div class="payment-monitor-meta">
            <span>{{ $payment->method === 'cash' ? 'Tunai' : 'Transfer' }} · {{ $payment->reference }}</span>
            <span>Total tagihan: {{ App\Support\Format::money($payment->order->total) }}@if($payment->order->ongkos_kirim > 0) (termasuk ongkir {{ App\Support\Format::money($payment->order->ongkos_kirim) }})@endif</span>
            <span>Pembayaran bersih: {{ App\Support\Format::money($payment->order->paid) }}@if($payment->order->status !== 'cancelled') · Sisa {{ App\Support\Format::money($payment->order->outstanding) }}@endif</span>
        </div>
        @if($payment->notes)<p class="subtext section-gap">{{ $payment->notes }}</p>@endif
        @if($payment->proof_path)<div class="heading-actions section-gap"><a class="btn-link" href="{{ route('attachments.show',['payment',$payment->id,'preview'=>1]) }}" target="_blank" rel="noopener">Lihat bukti</a><a class="btn-link" href="{{ route('attachments.show',['payment',$payment->id]) }}"><x-icon name="download"/>Unduh bukti</a></div>@endif
        @if($payment->verifier)
            <p class="{{ $payment->decision_note ? 'inline-note' : 'subtext' }} section-gap">
                {{ $payment->status === 'rejected' ? 'Ditolak oleh' : 'Dikonfirmasi oleh' }} {{ $payment->verifier->name }}
                @if($payment->verified_at) · {{ $payment->verified_at->format('d/m/Y H:i') }} @endif
                @if($payment->decision_note)<br>{{ $payment->decision_note }}@endif
            </p>
        @endif
    </section>
@empty
    <section class="panel"><x-empty title="Pembayaran tidak ditemukan" description="Ubah filter atau tunggu pencatatan dari Penjualan."/></section>
@endforelse
</div>
{{ $payments->links() }}
@endsection

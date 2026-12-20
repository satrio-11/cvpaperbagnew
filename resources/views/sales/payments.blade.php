@extends('layouts.app')
@section('title', auth()->user()->can('payments.verify') ? 'Pembayaran' : 'Riwayat pembayaran')
@section('content')
<div class="page-heading"><h1>@yield('title')</h1></div>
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
                <p class="subtext">{{ $payment->creator->name }} · {{ $payment->created_at->format('d/m/Y H:i') }}</p>
            </div>
            <div class="payment-amount">
                <strong>{{ App\Support\Format::money($payment->amount) }}</strong>
                <x-badge :value="$payment->status_label"/>
            </div>
        </div>
        <p class="payment-reference">{{ $payment->method === 'cash' ? 'Tunai' : 'Transfer' }} · {{ $payment->reference }}</p>
        <p class="subtext">{{ $payment->notes }}</p>
        <p class="subtext">Total tagihan {{ App\Support\Format::money($payment->order->total) }}
            @if($payment->order->ongkos_kirim > 0) · Ongkir {{ App\Support\Format::money($payment->order->ongkos_kirim) }} @endif
        </p>
        <p class="subtext">Pembayaran bersih {{ App\Support\Format::money($payment->order->paid) }}
            @if($payment->order->status !== 'cancelled') · Sisa tagihan {{ App\Support\Format::money($payment->order->outstanding) }} @endif
        </p>
        @if($payment->proof_path)<a class="btn-link section-gap" href="{{ route('attachments.show',['payment',$payment->id]) }}"><x-icon name="download"/>Unduh bukti pembayaran</a>@endif
        @if($payment->verifier)
            <p class="inline-note payment-reference">
                {{ $payment->status === 'rejected' ? 'Ditolak oleh' : 'Dikonfirmasi oleh' }} {{ $payment->verifier->name }}
                @if($payment->verified_at) · {{ $payment->verified_at->format('d/m/Y H:i') }} @endif
                @if($payment->decision_note)<br>{{ $payment->decision_note }}@endif
            </p>
        @endif
        @can('payments.verify')
        @if($payment->status === 'pending')
            <form class="section-gap" method="post" action="{{ route('payments.verify',$payment) }}">
                <x-token/>
                <x-field label="Catatan keputusan (wajib untuk penolakan)" name="note" type="textarea" :input-id="'note-'.$payment->id"/>
                <div class="heading-actions section-gap">
                    <button class="btn btn-primary" name="decision" value="accept">{{ $payment->kind === 'refund' ? 'Konfirmasi refund aktual' : 'Konfirmasi dana diterima' }}</button>
                    <button class="btn btn-danger" name="decision" value="reject">Tolak bukti</button>
                </div>
            </form>
        @endif
        @endcan
    </section>
@empty
    <section class="panel"><x-empty title="Pembayaran tidak ditemukan" description="Ubah filter atau tunggu pencatatan dari Penjualan."/></section>
@endforelse
</div>
{{ $payments->links() }}
@endsection

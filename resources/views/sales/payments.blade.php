@extends('layouts.app')
@section('title', auth()->user()->can('payments.verify') ? 'Verifikasi pembayaran' : 'Pembayaran')
@section('content')
<div class="page-heading"><div><h1>@yield('title')</h1><p>Periksa status DP, pelunasan, dan pengembalian dana pelanggan.</p></div></div>
<section class="panel">
    <div class="toolbar"><form class="filters">
        <input name="q" value="{{ request('q') }}" placeholder="Nomor pesanan" aria-label="Nomor pesanan" maxlength="100">
        <select name="status" aria-label="Status pembayaran">
            @foreach(['pending'=>'Menunggu verifikasi','verified'=>'Terverifikasi','rejected'=>'Ditolak'] as $value=>$label)
            <option value="{{ $value }}" @selected(request('status','pending')===$value)>{{ $label }}</option>
            @endforeach
        </select>
        <button class="btn btn-outline btn-sm">Terapkan</button>
    </form><span class="count-pill">{{ $payments->total() }}</span></div>
</section>
<div class="work-list section-gap">
@forelse($payments as $payment)
    <section class="form-panel">
        <div class="work-card-top">
            <div>
                @can('order.read',$payment->order)<a class="document-link" href="{{ route('orders.show',$payment->order) }}">{{ $payment->order->number }}</a>
                @else<strong>{{ $payment->order->number }}</strong>@endcan
                <h3>{{ $payment->order->customer_name }} · {{ $payment->kind === 'refund' ? 'Refund' : 'Penerimaan' }}</h3>
                <p class="subtext">{{ $payment->creator->name }} · {{ $payment->created_at->format('d/m/Y H:i') }}</p>
            </div>
            <strong>{{ App\Support\Format::money($payment->amount) }}</strong>
        </div>
        <p class="section-gap">{{ $payment->method === 'cash' ? 'Tunai' : 'Transfer' }} · {{ $payment->reference }}</p>
        <p class="subtext">{{ $payment->notes }}</p>
        <p class="subtext">Terverifikasi {{ App\Support\Format::money($payment->order->paid) }} · Sisa tagihan {{ App\Support\Format::money($payment->order->outstanding) }}</p>
        @if($payment->proof_path)<a class="btn-link section-gap" href="{{ route('attachments.show',['payment',$payment->id]) }}"><x-icon name="download"/>Unduh bukti pembayaran</a>@endif
        @if($payment->verifier)<p class="inline-note section-gap">{{ $payment->verifier->name }} @if($payment->decision_note) · {{ $payment->decision_note }} @endif</p>@endif
        @can('payments.verify')
        @if($payment->status === 'pending')
            <form class="section-gap" method="post" action="{{ route('payments.verify',$payment) }}">
                <x-token/>
                <x-field label="Catatan keputusan (wajib untuk penolakan)" name="note" type="textarea" :input-id="'note-'.$payment->id"/>
                <div class="heading-actions section-gap">
                    <button class="btn btn-primary" name="decision" value="accept">Verifikasi pembayaran</button>
                    <button class="btn btn-outline" name="decision" value="reject">Tolak</button>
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

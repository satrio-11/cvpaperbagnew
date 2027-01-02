@php($orderRevisions = $order->revisions->reject(fn ($revision) => ($revision->proposal['jenis'] ?? null) === 'pengiriman')->values())
@if($orderRevisions->isNotEmpty())
<section class="panel">
    <div class="panel-header"><h2>Riwayat revisi pesanan</h2></div>
    <div class="panel-body">
        @foreach($orderRevisions as $revision)
            <div class="inline-note" style="margin-bottom:15px">
                <strong>Revisi {{ $loop->iteration }} · {{ $revision->created_at->format('d/m/Y H:i') }}</strong>
                <p>{{ $revision->reason }}</p>
                @can('sales.private')
                    @isset($revision->proposal['sebelum']['total'], $revision->proposal['sesudah']['total'])
                        <p>Total tagihan {{ App\Support\Format::money($revision->proposal['sebelum']['total']) }} menjadi {{ App\Support\Format::money($revision->proposal['sesudah']['total']) }}.</p>
                    @endisset
                @endcan
            </div>
        @endforeach
    </div>
</section>
@endif

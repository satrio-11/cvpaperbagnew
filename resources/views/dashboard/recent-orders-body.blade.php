<div class="panel-header">
    <div><h2>{{ auth()->user()->can('sales.view') ? 'Pesanan terbaru' : 'Pemenuhan pesanan terbaru' }}</h2></div>
    <a href="{{ auth()->user()->can('sales.view') ? route('orders.index') : route('warehouse.tasks', ['group' => 'out', 'tab' => 'pelanggan']) }}" class="btn-link">Lihat daftar <x-icon name="arrow"/></a>
</div>
<div class="table-wrap">
    <table class="recent-orders-table">
        <thead>
            <tr>
                <th>Pesanan</th>
                @can('sales.private')<th class="text-right">Total</th>@endcan
                <th class="text-right">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($recent as $order)
                <tr>
                    <td class="recent-order-col">
                        <div class="recent-order-head">
                            <a class="document-link" href="{{ route('orders.show', $order) }}">{{ $order->number }}</a>
                            <span class="type-label">{{ $order->type === 'custom' ? 'Custom' : 'Ready Stock' }}</span>
                        </div>
                        <span class="subtext recent-order-title" title="{{ $order->title }}">{{ $order->title }}</span>
                    </td>
                    @can('sales.private')
                        <td class="text-right tabular-nums"><strong>{{ App\Support\Format::money($order->total) }}</strong></td>
                    @endcan
                    <td class="text-right"><x-badge :value="$order->label"/></td>
                </tr>
            @empty
                <tr><td colspan="3"><x-empty title="Mulai dari pesanan pertama" description="Pesanan yang dicatat akan terhubung ke produksi dan gudang."/></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="table-footer"><span>Menampilkan {{ $recent->count() }} pesanan terbaru</span><span>Data tersimpan terpusat</span></div>
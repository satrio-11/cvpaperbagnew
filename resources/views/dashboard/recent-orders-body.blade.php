<div class="panel-header"><div><h2>{{ auth()->user()->can('sales.view') ? 'Pesanan terbaru' : 'Pemenuhan pesanan terbaru' }}</h2></div><a href="{{ auth()->user()->can('sales.view') ? route('orders.index') : route('warehouse.tasks') }}" class="btn-link">Lihat daftar <x-icon name="arrow"/></a></div><div class="table-wrap"><table><thead><tr><th>Pesanan</th><th>Jenis</th>
@can('sales.private')<th>Total</th>
@endcan<th>Status</th><th></th></tr></thead><tbody>
@forelse($recent as $order)<tr><td><a class="document-link" href="{{ route('orders.show',$order) }}">{{ $order->number }}</a><span class="subtext">{{ Str::limit($order->title,26) }}</span></td><td><span class="type-label">{{ $order->type==='custom' ? 'Custom' : 'Ready Stock' }}</span></td>
@can('sales.private')<td><strong>{{ App\Support\Format::money($order->total) }}</strong></td>
@endcan<td><x-badge :value="$order->label"/></td><td><a class="icon-button" href="{{ route('orders.show',$order) }}" aria-label="Buka {{ $order->number }}"><x-icon name="chevron"/></a></td></tr>
@empty<tr><td colspan="5"><x-empty title="Mulai dari pesanan pertama" description="Pesanan yang dicatat akan terhubung ke produksi dan gudang."/></td></tr>
@endforelse</tbody></table></div><div class="table-footer"><span>Menampilkan {{ $recent->count() }} pesanan terbaru</span><span>Data tersimpan terpusat</span></div>
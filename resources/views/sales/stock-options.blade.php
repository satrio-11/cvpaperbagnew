
@can('sales.manage')
@if($order->type==='ready' && $order->status==='draft')
<details class="accordion"><summary>Ubah jumlah / tunggu restock</summary><div class="accordion-content">
<p class="inline-note" style="margin-bottom:17px">Pembayaran yang sudah diterima tetap tercatat. Jika jumlah dikurangi, selesaikan kelebihan uang melalui refund.</p>
<form method="post" action="{{ route('orders.action',[$order,'adjust-ready']) }}"><x-token/>
@foreach($order->lines as $i=>$line)<input type="hidden" name="lines[{{ $i }}][line_id]" value="{{ $line->id }}"><x-field :label="$line->name.' (pcs)'" name="lines[{{ $i }}][quantity]" type="number" :value="$line->quantity" min="1" max="1000000" :required="true"/><p class="subtext" style="margin-bottom:14px">Stok tersedia {{ App\Support\Format::qty($line->item->available) }} pcs.</p>
@endforeach
<x-field label="Keputusan pelanggan / alasan perubahan" name="reason" :required="true"/><button class="btn btn-primary btn-block" style="margin-top:14px">Simpan jumlah baru</button></form>
<form method="post" action="{{ route('orders.action',[$order,'wait-stock']) }}" class="section-gap"><x-token/><x-field label="Catatan pilihan menunggu restock" name="reason" :value="$order->waiting_stock ? 'Pelanggan tetap menunggu ketersediaan stok' : ''" :required="true"/><button class="btn btn-outline btn-block" style="margin-top:14px">Catat pilihan menunggu restock</button></form>
</div></details>
@endif
@endcan

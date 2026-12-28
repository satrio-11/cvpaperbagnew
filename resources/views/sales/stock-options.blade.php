@can('sales.manage')
@if($order->type==='ready' && $order->status==='draft')
    <button type="button" class="btn btn-outline btn-sm" data-dialog-open="dialog-stock-options">Ubah jumlah / tunggu restock</button>
    <x-dialog id="dialog-stock-options" title="Penyesuaian Ready Stock · {{ $order->number }}">
        <div class="form-stack">
            <p class="inline-note">Pembayaran yang sudah diterima tetap tercatat. Jika jumlah dikurangi, selesaikan kelebihan uang melalui refund.</p>
            <form method="post" action="{{ route('orders.action',[$order,'adjust-ready']) }}" class="form-stack">
                <x-token/>
                <input type="hidden" name="_dialog" value="dialog-stock-options">
                @foreach($order->lines as $i=>$line)
                    <input type="hidden" name="lines[{{ $i }}][line_id]" value="{{ $line->id }}">
                    <x-field :label="$line->name.' (pcs)'" name="lines[{{ $i }}][quantity]" type="number" :value="$line->quantity" min="1" max="1000000" dialog="dialog-stock-options" :required="true"/>
                    <p class="subtext">Stok tersedia {{ App\Support\Format::qty($line->item->available) }} pcs.</p>
                @endforeach
                <x-field label="Keputusan pelanggan / alasan perubahan" name="reason" dialog="dialog-stock-options" :required="true"/>
                <button class="btn btn-primary">Simpan jumlah baru</button>
            </form>
            <form method="post" action="{{ route('orders.action',[$order,'wait-stock']) }}" class="form-stack section-gap" style="padding-top:12px;border-top:1px solid var(--line)">
                <x-token/>
                <input type="hidden" name="_dialog" value="dialog-stock-options">
                <x-field label="Catatan pilihan menunggu restock" name="reason" :value="$order->waiting_stock ? 'Pelanggan tetap menunggu ketersediaan stok' : ''" dialog="dialog-stock-options" :required="true"/>
                <button class="btn btn-outline">Catat pilihan menunggu restock</button>
            </form>
        </div>
    </x-dialog>
@endif
@endcan

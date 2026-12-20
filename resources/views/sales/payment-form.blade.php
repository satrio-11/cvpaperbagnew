@php($isRefund = $kind === 'refund')
@php($canRecordAndConfirm = ! $isRefund && $order->type === 'ready' && $order->status === 'draft' && ! $order->can_confirm && $order->lines->every(fn ($line) => $line->item->available >= $line->quantity))
<details class="accordion" @unless($isRefund) id="catat-pembayaran" @endunless @if(old('kind') === $kind || (! $isRefund && $order->outstanding > 0 && ! old('kind'))) open @endif>
    <summary>{{ $isRefund ? 'Catat pengembalian dana' : 'Catat pembayaran' }}</summary>
    <form class="accordion-content" method="post" enctype="multipart/form-data" action="{{ route('orders.action',[$order,'payment']) }}">
        <x-token/>
        <input type="hidden" name="kind" value="{{ $kind }}">
        @if($canRecordAndConfirm)
            <input type="hidden" name="confirmation_token" value="{{ Illuminate\Support\Str::uuid() }}">
        @endif
        <x-field label="Nominal (Rp)" name="amount" type="number" min="1" :max="$isRefund ? $order->paid : 100000000000"
            :value="$canRecordAndConfirm ? $order->outstanding : null"
            :input-id="$kind.'-amount'" :required="true"/>
        <x-field label="Metode" name="method" :input-id="$kind.'-method'">
            <select name="method" id="{{ $kind }}-method">
                <option value="transfer" @selected(old('method')==='transfer')>Transfer bank</option>
                <option value="cash" @selected(old('method')==='cash')>Tunai</option>
            </select>
        </x-field>
        <x-field :label="$isRefund ? 'Referensi pengembalian' : 'Referensi bank atau nota tunai'" name="reference"
            :input-id="$kind.'-reference'" minlength="3" maxlength="150" :required="true"/>
        <x-field label="Bukti pendukung (opsional)" name="proof" type="file" :input-id="$kind.'-proof'" accept=".jpg,.jpeg,.png,.pdf"/>
        <x-field :label="$isRefund ? 'Alasan pengembalian' : 'Catatan penerimaan (opsional)'" name="notes" type="textarea"
            :input-id="$kind.'-notes'" :required="$isRefund"/>
        <p class="subtext">
            {{ $isRefund ? 'Catat setelah dana benar-benar dikembalikan. Maksimum '.App\Support\Format::money($order->paid).'.'
                : 'Catat sebagai diterima setelah memeriksa uang tunai atau memastikan dana transfer sudah masuk.' }}
        </p>
        <div class="payment-form-actions section-gap">
            @if($isRefund)
                <button class="btn btn-primary" name="intent" value="received">Catat refund yang telah dilakukan</button>
            @else
                @if($canRecordAndConfirm)
                    <button class="btn btn-primary" name="intent" value="confirm_order">Catat pembayaran &amp; sahkan</button>
                    <button class="btn btn-outline" name="intent" value="received">Catat pembayaran saja</button>
                @else
                    <button class="btn btn-primary" name="intent" value="received">Catat pembayaran diterima</button>
                @endif
                <button class="btn btn-outline" name="intent" value="pending">Simpan bukti sementara</button>
            @endif
        </div>
    </form>
</details>

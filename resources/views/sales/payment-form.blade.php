@php($isRefund = $kind === 'refund')
@php($canRecordAndConfirm = ! $isRefund && $order->type === 'ready' && $order->status === 'draft' && ! $order->can_confirm && $order->lines->every(fn ($line) => $line->item->available >= $line->quantity))
@php($dialogId = $isRefund ? 'catat-refund' : 'catat-pembayaran')
@php($actionLabel = $isRefund ? 'Catat pengembalian dana' : 'Catat pembayaran')
<button type="button" @class(['btn','btn-danger'=>$isRefund,'btn-primary'=>! $isRefund && $order->outstanding > 0,'btn-outline'=>! $isRefund && $order->outstanding === 0])
    data-dialog-open="{{ $dialogId }}" aria-haspopup="dialog">{{ $actionLabel }}</button>
<x-dialog :id="$dialogId" :title="$actionLabel" class="dialog-wide">
    <div class="evidence-split">
        <form method="post" enctype="multipart/form-data" class="evidence-main" action="{{ route('orders.action',[$order,'payment']) }}">
            <x-token/>
            <input type="hidden" name="_dialog" value="{{ $dialogId }}">
            <input type="hidden" name="kind" value="{{ $kind }}">
            @if($canRecordAndConfirm)
                <input type="hidden" name="confirmation_token" value="{{ Illuminate\Support\Str::uuid() }}">
            @endif
            <div class="form-grid">
                <x-field :dialog="$dialogId" label="Nominal (Rp)" name="amount" type="number" min="1" :max="$isRefund ? $order->paid : 100000000000"
                    :value="$canRecordAndConfirm ? $order->outstanding : null" :input-id="$kind.'-amount'" :required="true" autofocus/>
                <x-field :dialog="$dialogId" label="Metode" name="method" :input-id="$kind.'-method'">
                    <select name="method" id="{{ $kind }}-method" @if(old('_dialog') === $dialogId && $errors->has('method')) aria-invalid="true" aria-describedby="{{ $kind }}-method-error" @endif>
                        <option value="transfer" @selected(old('_dialog') === $dialogId && old('method')==='transfer')>Transfer bank</option>
                        <option value="cash" @selected(old('_dialog') === $dialogId && old('method')==='cash')>Tunai</option>
                    </select>
                </x-field>
                <x-field :dialog="$dialogId" :label="$isRefund ? 'Referensi pengembalian' : 'Referensi bank atau nota tunai'" name="reference"
                    :input-id="$kind.'-reference'" minlength="3" maxlength="150" :required="true"/>
                <x-field :dialog="$dialogId" label="Bukti pendukung (opsional)" name="proof" type="file" :input-id="$kind.'-proof'" accept=".jpg,.jpeg,.png,.pdf"/>
                <div class="full-width"><x-field :dialog="$dialogId" :label="$isRefund ? 'Alasan pengembalian' : 'Catatan penerimaan (opsional)'" name="notes" type="textarea"
                    :input-id="$kind.'-notes'" :required="$isRefund"/></div>
            </div>
            <p class="subtext">
                {{ $isRefund ? 'Catat setelah dana benar-benar dikembalikan. Maksimum '.App\Support\Format::money($order->paid).'.'
                    : 'Catat sebagai diterima setelah memeriksa uang tunai atau memastikan dana transfer sudah masuk.' }}
            </p>
            @if(old('_dialog') === $dialogId) @error('operation')<p class="field-error">{{ $message }}</p>@enderror @endif
            <x-dialog-actions>
                @if($isRefund)
                    <button class="btn btn-danger" name="intent" value="received">Catat refund aktual</button>
                @elseif($canRecordAndConfirm)
                    <button class="btn btn-primary" name="intent" value="confirm_order">Catat pembayaran &amp; sahkan</button>
                @else
                    <button class="btn btn-primary" name="intent" value="received">Catat pembayaran diterima</button>
                @endif
            </x-dialog-actions>
            @unless($isRefund)
                <div class="heading-actions section-gap">
                    @if($canRecordAndConfirm)<button class="btn btn-outline btn-sm" name="intent" value="received">Catat pembayaran saja</button>@endif
                    <button class="btn btn-outline btn-sm" name="intent" value="pending">Simpan bukti sementara</button>
                </div>
            @endunless
        </form>
        <x-evidence-panel
            :title="$isRefund ? 'Pratinjau bukti refund' : 'Pratinjau &amp; contoh bukti bayar'"
            :liveUploadFor="$kind.'-proof'"
            :sampleKind="$isRefund ? null : 'pembayaran'"
        />
    </div>
</x-dialog>

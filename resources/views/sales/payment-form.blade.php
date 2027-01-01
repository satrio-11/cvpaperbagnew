@php
    $isRefund = $kind === 'refund';
    $isSettlement = ! $isRefund && $order->type === 'custom' && $order->paid > 0 && $order->outstanding > 0 && $order->paid >= $order->confirmation_amount;
    $dialogId = $isRefund ? 'catat-refund' : 'catat-pembayaran';
    $actionLabel = $isRefund ? 'Catat pengembalian dana' : ($isSettlement ? 'Catat pelunasan' : 'Catat pembayaran');
    $remainingDp = $order->type === 'custom' ? max(0, $order->confirmation_amount - $order->paid) : 0;
    $defaultAmount = $isRefund
        ? $order->paid
        : ($order->type === 'custom' && $remainingDp > 0 ? $remainingDp : $order->outstanding);
    $sampleEnabled = ! $isRefund && App\Support\SamplePaymentProof::enabled();
    $sampleUrl = $sampleEnabled ? route('orders.sample-payment-proof', $order) : null;
    $awaitingAgreement = ! $isRefund && $order->type === 'custom' && $order->status === 'draft' && ! $order->current_agreement;
    $btnClass = $isRefund ? 'btn-danger' : ($awaitingAgreement ? 'btn-outline' : 'btn-primary');
    $maxAmount = $isRefund ? $order->paid : max(1, $order->outstanding);
    $showButton = $isRefund || $order->outstanding > 0;
@endphp
@if($showButton)
<button type="button" class="btn {{ $btnClass }}"
    data-dialog-open="{{ $dialogId }}" aria-haspopup="dialog">{{ $actionLabel }}</button>
<x-dialog :id="$dialogId" :title="$actionLabel" class="dialog-payment">
    <form method="post" enctype="multipart/form-data" class="payment-modal-form" action="{{ route('orders.action', [$order, 'payment']) }}" data-payment-form="{{ $kind }}" @if($sampleUrl) data-sample-proof-url="{{ $sampleUrl }}" @endif data-order-number="{{ $order->number }}">
        <x-token/>
        <input type="hidden" name="_dialog" value="{{ $dialogId }}">
        <input type="hidden" name="kind" value="{{ $kind }}">
        <input type="hidden" name="intent" value="received">
        <input type="hidden" name="confirmation_token" value="{{ Illuminate\Support\Str::uuid() }}">
        <input type="hidden" name="use_sample_proof" value="0" data-use-sample-proof>

        <div class="payment-summary-strip" aria-label="Ringkasan tagihan">
            <div>
                <span>Total tagihan</span>
                <strong>{{ App\Support\Format::money($order->total) }}</strong>
            </div>
            <div>
                <span>Sudah dibayar</span>
                <strong>{{ App\Support\Format::money($order->paid) }}</strong>
            </div>
            <div class="is-highlight">
                <span>Sisa tagihan</span>
                <strong>{{ App\Support\Format::money($order->outstanding) }}</strong>
            </div>
        </div>
        @if(! $isRefund && $order->type === 'custom' && $remainingDp > 0)
            <p class="payment-dp-hint">DP min. {{ $order->deposit_percent }}%: <strong>{{ App\Support\Format::money($remainingDp) }}</strong></p>
        @endif

        <div class="form-grid payment-fields-grid">
            <x-field :dialog="$dialogId" :label="$isRefund ? 'Nominal pengembalian (Rp)' : 'Nominal pembayaran (Rp)'" name="amount" type="number" min="1" :max="$maxAmount"
                :value="$defaultAmount > 0 ? $defaultAmount : null" :input-id="$kind.'-amount'" :required="true" data-payment-amount autofocus/>
            <x-field :dialog="$dialogId" label="Metode pembayaran" name="method" :input-id="$kind.'-method'" :required="true">
                <select name="method" id="{{ $kind }}-method" data-payment-method @if(old('_dialog') === $dialogId && $errors->has('method')) aria-invalid="true" aria-describedby="{{ $kind }}-method-error" @endif>
                    <option value="transfer" @selected(old('_dialog') !== $dialogId || old('method') === 'transfer')>Transfer bank</option>
                    <option value="cash" @selected(old('_dialog') === $dialogId && old('method') === 'cash')>Tunai</option>
                </select>
            </x-field>
        </div>

        <div class="field payment-proof-field">
            <label for="{{ $kind }}-proof">
                {{ $isRefund ? 'Bukti pengembalian (opsional)' : 'Bukti pembayaran' }}
                @unless($isRefund)<span class="required">*</span>@endunless
            </label>
            <input type="file" id="{{ $kind }}-proof" name="proof" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" class="visually-hidden" data-payment-proof-input>
            <div class="payment-proof-actions">
                <label for="{{ $kind }}-proof" class="btn btn-outline"><x-icon name="plus"/>Pilih berkas (JPG/PNG/PDF)</label>
                @if($sampleEnabled)
                    <button type="button" class="btn btn-soft" data-use-sample-proof-btn>
                        <x-icon name="clipboard"/>Gunakan contoh bukti
                    </button>
                @endif
            </div>
            <small class="subtext" data-payment-proof-hint>Maks. 5 MB (JPG/PNG/PDF).</small>
            <div class="payment-proof-preview" data-payment-proof-preview hidden>
                <div class="payment-proof-thumb" data-payment-proof-thumb>
                    <img alt="Pratinjau bukti pembayaran" data-payment-proof-img hidden>
                    <span class="payment-proof-pdf-tag" data-payment-proof-pdf hidden>PDF</span>
                </div>
                <div class="payment-proof-meta">
                    <strong data-payment-proof-name></strong>
                    <span class="badge badge-yellow" data-payment-proof-sample-badge hidden>Contoh bukti</span>
                    <div class="payment-proof-card-actions">
                        <a class="btn-link" href="#" target="_blank" rel="noopener" data-payment-proof-view>Lihat</a>
                        <button type="button" class="btn-link" data-payment-proof-replace>Ganti</button>
                        <button type="button" class="btn-link text-red" data-payment-proof-remove>Hapus</button>
                    </div>
                </div>
            </div>
            @if(old('_dialog') === $dialogId)
                @error('proof')<span class="field-error">{{ $message }}</span>@enderror
            @endif
        </div>

        <div class="field payment-notes-field">
            <x-field :dialog="$dialogId" :label="$isRefund ? 'Alasan pengembalian' : 'Catatan (opsional)'" name="notes" type="textarea" rows="2"
                :input-id="$kind.'-notes'" :required="$isRefund" :placeholder="$isRefund ? 'Alasan pengembalian dana' : 'Catatan tambahan jika diperlukan'"/>
        </div>

        @if(old('_dialog') === $dialogId)
            @error('operation')<p class="field-error">{{ $message }}</p>@enderror
        @endif

        <x-dialog-actions>
            <button type="submit" @class(['btn', 'btn-danger' => $isRefund, 'btn-primary' => ! $isRefund])>{{ $actionLabel }}</button>
        </x-dialog-actions>
    </form>
</x-dialog>
@endif

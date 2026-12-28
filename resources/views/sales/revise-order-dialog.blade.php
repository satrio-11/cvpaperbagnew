@can('sales.manage')
@php
    $canReviseQty = $order->type === 'ready' && $order->status === 'draft';
    $canReviseShipping = in_array($order->status, ['draft', 'confirmed'], true) && $order->shipments->isEmpty();
    $canReviseOrder = ($canReviseQty || $canReviseShipping) && ! in_array($order->status, ['completed', 'cancelled'], true);
    $hasShortage = $canReviseQty && $order->lines->contains(fn ($l) => $l->item->available < $l->quantity);
@endphp
@if($canReviseOrder)
    <button type="button" class="btn btn-outline" data-dialog-open="dialog-revise-order">Revisi pesanan</button>
    <x-dialog id="dialog-revise-order" :title="'Revisi pesanan · '.$order->number" class="dialog-medium">
        <form method="post" class="form-stack" action="{{ route('orders.action', [$order, 'revise-order']) }}" data-shipping-revision data-subtotal="{{ $order->subtotal_produk }}">
            <x-token/>
            <input type="hidden" name="_dialog" value="dialog-revise-order">

            @if($canReviseQty)
                <div class="revise-section">
                    <h3>Produk &amp; jumlah</h3>
                    @foreach($order->lines as $i => $line)
                        @php
                            $avail = (int) $line->item->available;
                            $short = max(0, (int) $line->quantity - $avail);
                        @endphp
                        <div class="revise-qty-row">
                            <input type="hidden" name="lines[{{ $i }}][line_id]" value="{{ $line->id }}">
                            <x-field :label="$line->name.' (pcs)'" name="lines[{{ $i }}][quantity]" type="number" :value="$line->quantity" min="1" max="1000000" dialog="dialog-revise-order" :required="true"/>
                            <small class="{{ $short > 0 ? 'field-error' : 'subtext' }}">
                                Stok tersedia: {{ App\Support\Format::qty($avail) }} pcs @if($short > 0) · Kurang {{ App\Support\Format::qty($short) }} pcs @endif
                            </small>
                        </div>
                    @endforeach
                </div>
            @endif

            @if($canReviseShipping)
                @php
                    $defaultDeliveryDate = max(today()->toDateString(), ($order->created_at ?? now())->copy()->addDay()->toDateString());
                    $defaultCustomDate = max(today()->toDateString(), ($order->created_at ?? now())->copy()->addDays(7)->toDateString());
                    $existingDate = old('_dialog') === 'dialog-revise-order' ? old('due_date') : $order->due_date?->toDateString();
                    $isRequiredDate = $order->type === 'custom' || $order->delivery_method === 'delivery';
                    $reviseRestockEst = $order->waiting_stock ? $order->restockEstimate() : null;
                    $reviseDateError = old('_dialog') === 'dialog-revise-order' && $errors->has('due_date') ? $errors->first('due_date') : null;
                    $reviseOrderDateField = view('sales.order-date-field', [
                        'inputId' => 'revise-due-date',
                        'fixedType' => $order->type,
                        'label' => $order->date_label.($isRequiredDate ? '' : ' (opsional)'),
                        'isRequired' => $isRequiredDate,
                        'value' => $existingDate,
                        'defaultCustom' => $defaultCustomDate,
                        'defaultDelivery' => $defaultDeliveryDate,
                        'userEdited' => $existingDate ? '1' : '0',
                        'hint' => $order->type === 'custom' ? 'Estimasi H+7.' : ($order->delivery_method === 'delivery' ? 'Default H+1, dapat diubah.' : 'Opsional.'),
                        'error' => $reviseDateError,
                    ])->render();
                @endphp
                <div class="revise-section">
                    <h3>{{ $order->type === 'custom' ? 'Pengiriman & target selesai' : 'Pengiriman & rencana penyerahan' }}</h3>
                    <div class="form-grid">
                        @include('sales.shipping-fields', ['shippingOrder' => $order, 'orderDateField' => $reviseOrderDateField])
                    </div>
                    @if($order->waiting_stock)
                        <p class="subtext section-gap">
                            @if($reviseRestockEst)
                                Estimasi ketersediaan restock dari jadwal produksi: <strong>{{ $reviseRestockEst['date']->translatedFormat('d M Y') }}</strong>.
                            @else
                                Menunggu penetapan jadwal produksi restock oleh Kepala Produksi.
                            @endif
                        </p>
                    @endif
                </div>
                <div class="summary-row"><span>Tagihan setelah revisi pengiriman</span><strong data-revised-total>{{ App\Support\Format::money($order->total) }}</strong></div>
            @endif

            <x-field label="Catatan pesanan (opsional)" name="notes" input-id="revise-notes" type="textarea" rows="2" :value="$order->notes" dialog="dialog-revise-order"/>
            <x-field label="Alasan revisi" name="reason" input-id="revise-order-reason" type="textarea" rows="2" dialog="dialog-revise-order" :required="true" placeholder="Jelaskan alasan perubahan pesanan"/>

            @if($hasShortage)
                <label class="checkbox"><input type="checkbox" name="wait_stock" value="1" @checked(old('wait_stock', $order->waiting_stock))> Pelanggan memilih menunggu restock jika stok belum mencukupi.</label>
            @endif

            @if($canReviseShipping)
                <label class="checkbox"><input type="checkbox" name="disetujui_pelanggan" value="1" checked required> Pelanggan menyetujui perubahan ini.</label>
            @endif

            @if(old('_dialog') === 'dialog-revise-order')
                @error('operation')<p class="field-error">{{ $message }}</p>@enderror
            @endif

            <x-dialog-actions>
                <button type="submit" class="btn btn-primary">Simpan revisi</button>
            </x-dialog-actions>
        </form>
    </x-dialog>
@endif
@endcan

@php
    $dialogId = 'terima-'.$shipment->id;
    $companyDelivery = $shipment->order->delivery_method === 'delivery';
    $pickup = $shipment->order->delivery_method === 'pickup';
    $requiresProof = ! $pickup && ($companyDelivery || $shipment->requires_receipt);
    $receiptSampleEnabled = ! $pickup && App\Support\SampleDeliveryProof::enabled();
    $receiptSampleUrl = $receiptSampleEnabled ? route('shipments.sample-proof', $shipment) : null;
@endphp
<x-dialog :id="$dialogId" title="Konfirmasi penerimaan pelanggan" class="dialog-payment">
    <form method="post" enctype="multipart/form-data" class="payment-modal-form" action="{{ route('shipments.received', ['shipment' => $shipment, 'list' => request('list', [])]) }}"
        data-proof-form="receipt" @if($receiptSampleUrl) data-sample-url="{{ $receiptSampleUrl }}" @endif data-order-number="{{ $shipment->number }}">
        <x-token/>
        <input type="hidden" name="_dialog" value="{{ $dialogId }}">
        <input type="hidden" name="use_sample_proof" value="0" data-use-sample-proof>

        <div class="inline-note receipt-summary">
            <strong>{{ $shipment->number }}</strong>
            @if($shipment->nama_kurir)<p>Kurir: {{ $shipment->nama_kurir }}</p>@endif
            <ul>
                @foreach($shipment->lines as $line)
                    <li>{{ $line->orderLine->name }} · {{ App\Support\Format::qty($line->quantity) }} pcs</li>
                @endforeach
            </ul>
        </div>

        <div class="form-grid payment-fields-grid">
            <x-field :dialog="$dialogId" label="Nama penerima aktual" name="diterima_oleh" :input-id="$dialogId.'-name'" :value="$shipment->recipient" maxlength="150" :required="true" autofocus/>
            <x-field :dialog="$dialogId" label="Tanggal penerimaan" name="tanggal_diterima" :input-id="$dialogId.'-date'" type="date"
                :value="today()->toDateString()" :min="$shipment->waktu_kirim->toDateString()" :max="today()->toDateString()" :required="true"/>
        </div>

        <div class="field payment-proof-field">
            <label for="{{ $dialogId }}-proof">
                {{ $companyDelivery ? 'Surat jalan bertanda tangan' : ($requiresProof ? 'Bukti serah terima' : 'Bukti (opsional)') }}
                @if($requiresProof)<span class="required">*</span>@endif
            </label>
            <input type="file" id="{{ $dialogId }}-proof" name="bukti_penerimaan" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" class="visually-hidden" data-proof-input>
            <div class="payment-proof-actions">
                <label for="{{ $dialogId }}-proof" class="btn btn-outline"><x-icon name="plus"/>Pilih berkas (JPG/PNG/PDF)</label>
                @if($receiptSampleEnabled)
                    <button type="button" class="btn btn-soft" data-use-sample-btn>
                        <x-icon name="clipboard"/>Gunakan contoh bukti
                    </button>
                @endif
            </div>
            <div class="payment-proof-preview" data-proof-preview hidden>
                <div class="payment-proof-thumb">
                    <img alt="Pratinjau bukti penerimaan" data-proof-img hidden>
                    <span class="payment-proof-pdf-tag" data-proof-pdf hidden>PDF</span>
                </div>
                <div class="payment-proof-meta">
                    <strong data-proof-name></strong>
                    <span class="badge badge-yellow" data-proof-sample-badge hidden>Contoh bukti</span>
                    <div class="payment-proof-card-actions">
                        <a class="btn-link" href="#" target="_blank" rel="noopener" data-proof-view>Lihat</a>
                        <button type="button" class="btn-link" data-proof-replace>Ganti</button>
                        <button type="button" class="btn-link text-red" data-proof-remove>Hapus</button>
                    </div>
                </div>
            </div>
            @if(old('_dialog') === $dialogId)
                @error('bukti_penerimaan')<span class="field-error">{{ $message }}</span>@enderror
            @endif
        </div>

        <x-field :dialog="$dialogId" label="Catatan (opsional)" name="catatan_penerimaan" :input-id="$dialogId.'-note'" type="textarea" rows="2" maxlength="2000"/>

        @if(old('_dialog') === $dialogId)
            @error('operation')<p class="field-error">{{ $message }}</p>@enderror
        @endif

        <x-dialog-actions>
            <button type="submit" class="btn btn-primary">Konfirmasi penerimaan</button>
        </x-dialog-actions>
    </form>
</x-dialog>

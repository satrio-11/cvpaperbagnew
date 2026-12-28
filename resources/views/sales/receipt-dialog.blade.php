@php($dialogId = 'terima-'.$shipment->id)
@php($companyDelivery = $shipment->order->delivery_method === 'delivery')
@php($pickup = $shipment->order->delivery_method === 'pickup')
@php($requiresProof = ! $pickup && ($companyDelivery || $shipment->requires_receipt))
@php($sjPrev = [
    [
        'label' => 'Tanda tangan petugas Gudang ('.$shipment->number.')',
        'signer' => $shipment->creator?->name,
        'time' => $shipment->waktu_kirim?->format('d/m/Y H:i'),
        'url' => $shipment->ttd_gudang_path ? route('attachments.show', ['shipment-dispatch-sig', $shipment->id, 'preview' => 1]) : null,
        'downloadUrl' => $shipment->ttd_gudang_path ? route('attachments.show', ['shipment-dispatch-sig', $shipment->id]) : null,
        'isPdf' => false,
        'empty' => 'Petugas Gudang belum melampirkan tanda tangan digital saat barang keluar.',
    ],
    [
        'label' => 'Bukti keluar dari Gudang',
        'url' => $shipment->bukti_keluar_path ? route('attachments.show', ['shipment-dispatch-proof', $shipment->id, 'preview' => 1]) : null,
        'downloadUrl' => route('warehouse.ship.proof', $shipment),
        'isPdf' => $shipment->bukti_keluar_path && str_ends_with(strtolower($shipment->bukti_keluar_path), '.pdf'),
        'empty' => 'Belum ada berkas foto/PDF keluar dari Gudang.',
    ],
])
<x-dialog :id="$dialogId" title="Konfirmasi penerimaan pelanggan" class="dialog-wide">
    <div class="evidence-split">
        <form method="post" enctype="multipart/form-data" class="evidence-main" action="{{ route('shipments.received',['shipment'=>$shipment,'list'=>request('list',[])]) }}">
            <x-token/>
            <input type="hidden" name="_dialog" value="{{ $dialogId }}">
            <div class="inline-note receipt-summary">
                <strong>Surat jalan {{ $shipment->number }}</strong>
                @if($companyDelivery)
                    @if($shipment->nama_kurir)<p>Kurir perusahaan: {{ $shipment->nama_kurir }}</p>@endif
                    <p>Periksa nomor surat jalan serta tanda tangan Gudang, kurir, dan pelanggan.</p>
                @endif
                <ul>
                    @foreach($shipment->lines as $line)
                        <li>{{ $line->orderLine->name }} · {{ App\Support\Format::qty($line->quantity) }} pcs</li>
                    @endforeach
                </ul>
            </div>
            <div class="form-grid section-gap">
                <x-field :dialog="$dialogId" label="Nama penerima aktual" name="diterima_oleh" :input-id="$dialogId.'-name'" :value="$shipment->recipient" maxlength="150" :required="true" autofocus/>
                <x-field :dialog="$dialogId" label="Tanggal penerimaan" name="tanggal_diterima" :input-id="$dialogId.'-date'" type="date"
                    :value="today()->toDateString()" :min="$shipment->waktu_kirim->toDateString()" :max="today()->toDateString()" :required="true"/>
                <x-field :dialog="$dialogId" :label="$companyDelivery ? 'Surat jalan bertanda tangan' : ($requiresProof ? 'Bukti serah terima' : 'Bukti (opsional)')" name="bukti_penerimaan" :input-id="$dialogId.'-proof'" type="file"
                    :required="$requiresProof" accept=".jpg,.jpeg,.png,.pdf" hint="JPG, PNG, atau PDF hingga 5 MB."/>
                <x-field :dialog="$dialogId" label="Catatan (opsional)" name="catatan_penerimaan" :input-id="$dialogId.'-note'" type="text" maxlength="2000"/>
                <div class="full-width">
                    <x-signature-pad name="signature_data" :inputId="'sig-sj-in-'.$shipment->id" label="Tanda tangan penerima (opsional)" :hint="null" :previewTarget="'preview-sig-sj-in-'.$shipment->id"/>
                </div>
            </div>
            @if(old('_dialog') === $dialogId)
                @error('operation')<p class="field-error">{{ $message }}</p>@enderror
            @endif
            <x-dialog-actions><button class="btn btn-primary">Konfirmasi penerimaan</button></x-dialog-actions>
        </form>
        <x-evidence-panel
            title="Jejak Surat Jalan &amp; pratinjau"
            :previous="$sjPrev"
            :liveUploadFor="$dialogId.'-proof'"
            :liveSigId="'preview-sig-sj-in-'.$shipment->id"
            sampleKind="penerimaan"
        />
    </div>
</x-dialog>

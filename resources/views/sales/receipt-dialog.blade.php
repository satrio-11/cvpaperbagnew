@php($dialogId = 'terima-'.$shipment->id)
@php($companyDelivery = $shipment->order->delivery_method === 'delivery')
@php($pickup = $shipment->order->delivery_method === 'pickup')
@php($requiresProof = ! $pickup && ($companyDelivery || $shipment->requires_receipt))
<x-dialog :id="$dialogId" title="Konfirmasi penerimaan pelanggan">
    <div class="inline-note receipt-summary">
        <strong>Surat jalan {{ $shipment->number }}</strong>
        @if($companyDelivery)
            @if($shipment->nama_kurir)<p>Kurir perusahaan: {{ $shipment->nama_kurir }}</p>@endif
            <p>Gunakan surat jalan yang diserahkan kurir melalui WhatsApp atau langsung. Periksa nomor surat jalan serta tanda tangan Petugas Gudang, kurir, dan pelanggan.</p>
        @endif
        <ul>
            @foreach($shipment->lines as $line)
                <li>{{ $line->orderLine->name }} · {{ App\Support\Format::qty($line->quantity) }} pcs</li>
            @endforeach
        </ul>
    </div>
    <form method="post" enctype="multipart/form-data" action="{{ route('shipments.received',['shipment'=>$shipment,'list'=>request('list',[])]) }}">
        <x-token/>
        <input type="hidden" name="_dialog" value="{{ $dialogId }}">
        <div class="form-grid">
            <x-field :dialog="$dialogId" label="Nama penerima aktual" name="diterima_oleh" :input-id="$dialogId.'-name'" :value="$shipment->recipient" maxlength="150" :required="true" autofocus/>
            <x-field :dialog="$dialogId" label="Tanggal penerimaan" name="tanggal_diterima" :input-id="$dialogId.'-date'" type="date"
                :value="today()->toDateString()" :min="$shipment->waktu_kirim->toDateString()" :max="today()->toDateString()" :required="true"/>
            <x-field :dialog="$dialogId" :label="$companyDelivery ? 'Surat jalan bertanda tangan' : ($requiresProof ? 'Bukti serah terima' : 'Bukti (opsional)')" name="bukti_penerimaan" :input-id="$dialogId.'-proof'" type="file"
                :required="$requiresProof" accept=".jpg,.jpeg,.png,.pdf" hint="JPG, PNG, atau PDF hingga 5 MB."/>
            <div class="full-width"><x-field :dialog="$dialogId" label="Catatan (opsional)" name="catatan_penerimaan" :input-id="$dialogId.'-note'" type="textarea" maxlength="2000"/></div>
        </div>
        @if(old('_dialog') === $dialogId)
            @error('operation')<p class="field-error">{{ $message }}</p>@enderror
        @endif
        <x-dialog-actions><button class="btn btn-primary">Konfirmasi penerimaan</button></x-dialog-actions>
    </form>
</x-dialog>

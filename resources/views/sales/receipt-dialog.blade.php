@php($dialogId = 'terima-'.$shipment->id)
<x-dialog :id="$dialogId" title="Konfirmasi penerimaan pelanggan">
    <div class="inline-note receipt-summary">
        <strong>Surat jalan {{ $shipment->number }}</strong>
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
            <x-field :dialog="$dialogId" label="Sumber konfirmasi" name="sumber_konfirmasi" :input-id="$dialogId.'-source'" :required="true">
                <select name="sumber_konfirmasi" id="{{ $dialogId }}-source" @if(old('_dialog') === $dialogId && $errors->has('sumber_konfirmasi')) aria-invalid="true" aria-describedby="{{ $dialogId }}-source-error" @endif required>
                    <option value="">Pilih sumber</option>
                    @foreach(App\Models\Shipment::CONFIRMATION_SOURCES as $key=>$source)
                        <option value="{{ $key }}" @selected(old('_dialog') === $dialogId && old('sumber_konfirmasi') === $key)>{{ $source }}</option>
                    @endforeach
                </select>
            </x-field>
            <x-field :dialog="$dialogId" label="Berkas tanda terima" name="bukti_penerimaan" :input-id="$dialogId.'-proof'" type="file"
                accept=".jpg,.jpeg,.png,.pdf" hint="JPG, PNG, atau PDF hingga 5 MB."/>
            <div class="full-width">
                <x-field :dialog="$dialogId" label="Referensi bukti diterima" name="receipt_evidence_reference" :input-id="$dialogId.'-reference'" maxlength="250"
                    :hint="$shipment->receipt_evidence_required ? 'Isi referensi bukti diterima jika berkas tidak diunggah. Nomor resi saja belum cukup.' : 'Opsional untuk pengiriman lama.'"/>
            </div>
            <div class="full-width"><x-field :dialog="$dialogId" label="Catatan (opsional)" name="catatan_penerimaan" :input-id="$dialogId.'-note'" type="textarea" maxlength="2000"/></div>
        </div>
        @if(old('_dialog') === $dialogId)
            @error('operation')<p class="field-error">{{ $message }}</p>@enderror
        @endif
        <x-dialog-actions><button class="btn btn-primary">Konfirmasi penerimaan</button></x-dialog-actions>
    </form>
</x-dialog>

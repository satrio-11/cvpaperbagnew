@php
    $canIssue = min($quantity, $item->available);
    $uid = $inputPrefix ?? ('mat-issue-'.($addition->id ?? $requirement->id ?? Illuminate\Support\Str::random(6)));
    $sampleEnabled = App\Support\SampleMaterialProof::enabled();
    $sampleUrl = $sampleEnabled ? ($sampleUrl ?? null) : null;
    $docNo = $workOrder?->number ?? 'bahan';
@endphp
@if($canIssue > 0)
    <form method="post" action="{{ $issueUrl }}" enctype="multipart/form-data" class="payment-modal-form"
        data-proof-form="material-issue" @if($sampleUrl) data-sample-url="{{ $sampleUrl }}" @endif data-order-number="{{ $docNo }}"
        data-confirm="Konfirmasi jumlah bahan fisik yang diserahkan ke produksi?">
        <x-token/>
        @if(! empty($dialogId))
            <input type="hidden" name="_dialog" value="{{ $dialogId }}">
        @endif
        <input type="hidden" name="use_sample_proof" value="0" data-use-sample-proof>

        @if(! empty($requirement))
            <div class="payment-summary-strip" aria-label="Ringkasan kebutuhan bahan">
                <div>
                    <span>Kebutuhan SPK</span>
                    <strong>{{ App\Support\Format::qty($requirement->quantity) }} {{ $item->unit }}</strong>
                </div>
                <div>
                    <span>Sudah diserahkan</span>
                    <strong>{{ App\Support\Format::qty($requirement->issued) }} {{ $item->unit }}</strong>
                </div>
                <div class="is-highlight">
                    <span>Stok bebas Gudang</span>
                    <strong>{{ App\Support\Format::qty($item->available) }} {{ $item->unit }}</strong>
                </div>
            </div>
        @endif

        @if(! empty($summaryNote))
            <p class="inline-note">{!! $summaryNote !!}</p>
        @endif

        <div class="form-grid payment-fields-grid">
            <x-field :dialog="$dialogId ?? null" :label="'Jumlah diserahkan ('.$item->unit.')'" name="quantity" :input-id="$uid.'-qty'" type="number" step="0.001" min="0.001" :max="$canIssue" :value="$canIssue" :required="true"/>
            <div class="field">
                <label for="{{ $uid }}-operator">Penerima Produksi</label>
                <input id="{{ $uid }}-operator" type="text" value="{{ $workOrder?->operator?->name ?? 'Produksi' }}" readonly tabindex="-1">
            </div>
        </div>

        <x-proof-field
            name="bukti_keluar"
            :input-id="$uid.'-proof'"
            label="Bukti kirim bahan"
            :required="true"
            :sample-enabled="(bool) $sampleUrl"
            :dialog="$dialogId ?? null"
            alt="Pratinjau bukti serah bahan"
        />

        <x-field :dialog="$dialogId ?? null" label="Catatan penyerahan (opsional)" name="notes" :input-id="$uid.'-notes'" type="textarea" rows="2" maxlength="2000" placeholder="Kondisi kemasan, lot bahan, atau catatan serah terima"/>

        @if(! empty($dialogId) && old('_dialog') === $dialogId)
            @error('operation')<p class="field-error">{{ $message }}</p>@enderror
        @endif

        <div class="form-actions dialog-actions">
            @if(! empty($dialogId))
                <button type="button" class="btn btn-outline" data-dialog-close>Batal</button>
            @endif
            @if(! empty($previewUrl))
                <button class="btn btn-outline" type="submit" formaction="{{ $previewUrl }}" formtarget="_blank" data-print-preview><x-icon name="print"/>Cetak surat bahan</button>
            @endif
            <button class="btn btn-primary" type="submit">Serahkan bahan</button>
        </div>
    </form>
@else
    <span class="subtext">Menunggu stok layak</span>
@endif

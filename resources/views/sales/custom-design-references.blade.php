<section class="form-panel design-ref-panel" data-order-type="custom" data-design-ref-section>
    <div class="form-section-heading design-ref-heading">
        <span class="section-number">03</span>
        <div>
            <h2>Referensi desain <span class="muted" style="font-weight:400;font-size:.9rem">(opsional)</span></h2>
        </div>
    </div>

    <div class="design-ref-uploader" data-design-ref-uploader>
        <input type="file" id="design_references" name="design_references[]" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" multiple class="visually-hidden" data-design-ref-input>
        <input type="file" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" class="visually-hidden" data-design-ref-replace-input>
        <div data-design-ref-sample-inputs></div>

        <div class="design-ref-actions">
            <label for="design_references" class="btn btn-outline"><x-icon name="plus"/>Pilih berkas (JPG/PNG/PDF)</label>
            @if(! empty($designSamplesEnabled) && ! empty($designSamples))
                <button type="button" class="btn btn-soft" data-dialog-open="dialog-design-samples" data-open-design-samples>
                    <x-icon name="image"/>Gunakan contoh referensi
                </button>
            @endif
            <small class="design-ref-limit">Maks. 6 berkas · 5 MB</small>
        </div>

        <div class="design-ref-grid" data-design-ref-list hidden aria-live="polite"></div>

        @error('design_references')<p class="field-error">{{ $message }}</p>@enderror
        @error('design_references.*')<p class="field-error">{{ $message }}</p>@enderror
        @error('sample_references')<p class="field-error">{{ $message }}</p>@enderror
        @error('sample_references.*')<p class="field-error">{{ $message }}</p>@enderror
    </div>

    <div class="design-ref-notes">
        <x-field label="Catatan desain (opsional)" name="design_notes" type="textarea" rows="2" maxlength="1000" placeholder="Arahan logo, warna, atau catatan singkat"/>
    </div>
</section>

@if(! empty($designSamplesEnabled) && ! empty($designSamples))
    <x-dialog id="dialog-design-samples" title="Pilih contoh referensi desain" class="dialog-wide">
        <p class="subtext">Pilih contoh untuk langsung melampirkan ke formulir.</p>
        <div class="design-sample-grid section-gap">
            @foreach($designSamples as $key => $sample)
                <button type="button" class="design-sample-card"
                    data-pick-design-sample="{{ $key }}"
                    data-sample-label="{{ $sample['label'] }}"
                    data-sample-url="{{ asset($sample['file']) }}"
                    data-sample-filename="{{ $sample['filename'] }}">
                    <span class="design-sample-thumb">
                        <img src="{{ asset($sample['file']) }}" alt="{{ $sample['label'] }}" loading="lazy">
                    </span>
                    <strong>{{ $sample['label'] }}</strong>
                    <small>{{ $sample['description'] }}</small>
                </button>
            @endforeach
        </div>
        <div class="dialog-actions">
            <button type="button" class="btn btn-outline" data-dialog-close>Tutup</button>
        </div>
    </x-dialog>
@endif

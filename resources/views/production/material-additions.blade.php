@if($work->materialAdditions->isNotEmpty() || ($work->status !== 'closed' && ! $work->isHeld() && auth()->user()->can('production.manage')))
<section class="panel" id="bahan-tambahan">
    <div class="panel-header">
        <div>
            <h2>Bahan tambahan dan produksi pengganti</h2>
            <p>Penyerahan tambahan dicatat terikat pada SPK {{ $work->number }}.</p>
        </div>
    </div>
    @if($work->materialAdditions->isNotEmpty())
        <div class="table-wrap">
            <table class="work-table">
                <thead>
                    <tr>
                        <th>Bahan dan alasan</th>
                        <th>Tahap / hasil QC</th>
                        <th>Diminta / diserahkan</th>
                        <th>Status</th>
                        <th class="text-right">Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($work->materialAdditions as $addition)
                    @php($item = $addition->requirement->item)
                    <tr>
                        <td>
                            <strong>{{ $item->name }}</strong>
                            <span class="subtext">{{ App\Models\MaterialAddition::REASONS[$addition->reason] }}</span>
                            @if($addition->notes)<span class="subtext">{{ $addition->notes }}</span>@endif
                        </td>
                        <td>
                            <a class="document-link" href="#tahap-{{ $addition->stage_id }}">{{ $addition->stage->name }}</a>
                            @if($addition->qc_submission_id)<span class="subtext">QC #{{ $addition->qc_submission_id }}</span>@endif
                        </td>
                        <td>{{ App\Support\Format::qty($addition->quantity) }} / {{ App\Support\Format::qty($addition->issued) }} {{ $item->unit }}</td>
                        <td><x-badge :value="$addition->label" :tone="$addition->cancelled_at ? 'gray' : ($addition->remaining <= 0 ? 'green' : 'yellow')"/></td>
                        <td class="text-right">
                            @if($addition->remaining > 0 && $work->status !== 'closed')
                                @can('warehouse.execute')
                                    @if(! $work->isHeld() && $addition->requirement->initial_remaining <= 0)
                                        @include('warehouse.material-issue', ['issueUrl' => route('warehouse.material.addition', $addition), 'quantity' => $addition->remaining, 'item' => $item])
                                    @elseif($addition->requirement->initial_remaining > 0)
                                        <span class="subtext">Serahkan bahan awal dahulu</span>
                                    @endif
                                @endcan
                                @can('production.manage')
                                    @php($cancelDialogId = 'cancel-addition-dialog-'.$addition->id)
                                    <button type="button" class="btn btn-outline btn-sm" data-dialog-open="{{ $cancelDialogId }}">Batalkan sisa</button>
                                    <x-dialog :id="$cancelDialogId" title="Batalkan sisa bahan tambahan">
                                        <form method="post" action="{{ route('production.material.cancel', $addition) }}" class="form-stack">
                                            <x-token/>
                                            <input type="hidden" name="_dialog" value="{{ $cancelDialogId }}">
                                            <p class="inline-note">Membatalkan sisa {{ App\Support\Format::qty($addition->remaining) }} {{ $item->unit }} <strong>{{ $item->name }}</strong> yang belum diserahkan.</p>
                                            <x-field label="Alasan pembatalan" name="reason" minlength="5" :dialog="$cancelDialogId" :required="true"/>
                                            <x-dialog-actions>
                                                <button class="btn btn-danger">Konfirmasi batalkan sisa</button>
                                            </x-dialog-actions>
                                        </form>
                                    </x-dialog>
                                @endcan
                            @else
                                <span class="subtext">—</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @can('production.manage')
        @if($work->status !== 'closed' && ! $work->isHeld())
            <div class="panel-body form-stack">
                <details class="accordion" data-addition-form @if($errors->hasAny(['item_id', 'stage_id', 'qc_submission_id'])) open @endif>
                    <summary>Minta bahan tambahan</summary>
                    <form method="post" action="{{ route('production.material.request', $work) }}" class="accordion-content" data-extra-material>
                        <x-token/>
                        <div class="form-grid">
                            <x-field label="Bahan dan satuan" name="item_id" input-id="additional-item" :required="true">
                                <select name="item_id" id="additional-item" data-select-search="Cari bahan tambahan" required>
                                    <option value="">Pilih bahan</option>
                                    @foreach($materials as $material)
                                        @php($plan = $work->materials->firstWhere('item_id', $material->id))
                                        <option value="{{ $material->id }}" data-estimate="{{ $plan && $work->unplanned_replacement > 0 ? ceil(round((($plan->standard_quantity ?? $plan->initial) / $work->quantity) * $work->unplanned_replacement * 1000, 6)) / 1000 : 0 }}" @selected(old('item_id') == $material->id)>
                                            {{ $material->name }} ({{ $material->unit }}) · tersedia {{ App\Support\Format::qty($material->available) }}
                                        </option>
                                    @endforeach
                                </select>
                            </x-field>
                            <x-field label="Jumlah diminta" name="quantity" input-id="additional-quantity" type="number" step="0.001" min="0.001" :required="true"/>
                            <x-field label="Tahap penggunaan" name="stage_id" input-id="additional-stage" :required="true">
                                <select name="stage_id" id="additional-stage" required>
                                    @foreach($work->stages as $stage)<option value="{{ $stage->id }}" @selected(old('stage_id') == $stage->id)>{{ $stage->name }}</option>@endforeach
                                </select>
                            </x-field>
                            <x-field label="Alasan" name="reason" input-id="additional-reason" :required="true">
                                <select name="reason" id="additional-reason" required>
                                    @foreach(App\Models\MaterialAddition::REASONS as $key => $label)<option value="{{ $key }}" @selected(old('reason') === $key)>{{ $label }}</option>@endforeach
                                </select>
                            </x-field>
                            <x-field label="Hasil QC (opsional)" name="qc_submission_id" input-id="additional-qc">
                                <select name="qc_submission_id" id="additional-qc" data-select-search="Cari setoran QC gagal">
                                    <option value="">Tanpa referensi QC</option>
                                    @foreach($work->stages as $stage)
                                        @foreach($stage->submissions->where('failed', '>', 0) as $submission)
                                            <option value="{{ $submission->id }}" @selected(old('qc_submission_id') == $submission->id)>#{{ $submission->id }} · {{ $stage->name }} · {{ $submission->failed }} gagal</option>
                                        @endforeach
                                    @endforeach
                                </select>
                                <small>Boleh merujuk pemeriksaan gagal dari tahap lain dalam SPK ini.</small>
                            </x-field>
                            <x-field label="Catatan (opsional)" name="notes" input-id="additional-notes" maxlength="2000"/>
                        </div>
                        <p class="inline-note" data-replacement-estimate hidden></p>
                        <button class="btn btn-primary section-gap">Kirim ke Gudang</button>
                    </form>
                </details>
                @if($work->unplanned_replacement > 0)
                    <details class="accordion" open>
                        <summary>Rencanakan {{ $work->unplanned_replacement }} pcs unit pengganti</summary>
                        <form method="post" action="{{ route('production.replacement', $work) }}" class="accordion-content">
                            <x-token/>
                            <p class="inline-note">Tinjau tahap kerusakan dan komponen yang masih layak. Ajukan bahan pengganti terlebih dahulu, lalu buka unit pengganti. Target akhir tetap {{ $work->quantity }} pcs.</p>
                            <div class="form-grid section-gap">
                                <x-field label="Jumlah pengganti (pcs)" name="quantity" input-id="replacement-quantity" type="number" min="1" :max="$work->unplanned_replacement" :value="$work->unplanned_replacement" :required="true"/>
                                <x-field label="Rencana bahan atau komponen yang layak dipakai ulang" name="reason" input-id="replacement-reason" minlength="5" :required="true"/>
                            </div>
                            <button class="btn btn-primary" @disabled(! $work->replacementMaterialsReady())>Buka produksi pengganti</button>
                            @if(! $work->replacementMaterialsReady())<span class="subtext">Menunggu penyerahan bahan tambahan untuk pengganti.</span>@endif
                        </form>
                    </details>
                @endif
            </div>
        @endif
    @endcan
</section>
@endif

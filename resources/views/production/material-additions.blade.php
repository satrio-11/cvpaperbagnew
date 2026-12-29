@php
    $renderMode = $renderMode ?? 'all';
@endphp
@if($renderMode !== 'dialogs')
@if($work->materialAdditions->isNotEmpty() || ($work->status !== 'closed' && ! $work->isHeld() && auth()->user()->can('production.manage')))
<section class="panel" id="bahan-tambahan">
    <div class="panel-header">
        <div>
            <h2>Bahan tambahan &amp; produksi pengganti</h2>
            <p>Penyerahan tambahan dicatat terikat pada SPK {{ $work->number }}.</p>
        </div>
        @can('production.manage')
            @if($work->status !== 'closed' && ! $work->isHeld())
                <div class="heading-actions">
                    <button type="button" class="btn btn-primary btn-sm" data-dialog-open="dialog-request-addition">Minta bahan tambahan</button>
                    @if($work->unplanned_replacement > 0)
                        <button type="button" class="btn btn-outline btn-sm" data-dialog-open="dialog-plan-replacement">Rencanakan {{ $work->unplanned_replacement }} pcs pengganti</button>
                    @endif
                </div>
            @endif
        @endcan
    </div>

    @if($work->materialAdditions->isNotEmpty())
        @can('warehouse.execute')
            @foreach($work->materialAdditions as $addition)
                @if($addition->remaining > 0 && $work->status !== 'closed' && ! $work->isHeld() && $addition->requirement->initial_remaining <= 0 && min($addition->remaining, $addition->requirement->item->available) > 0)
                    @php
                        $item = $addition->requirement->item;
                        $addSummary = '<strong>'.e($item->name).'</strong> · '.e(App\Models\MaterialAddition::REASONS[$addition->reason]).' · '.e($addition->stage->name).($addition->qc_submission_id ? ' · QC #'.$addition->qc_submission_id : '').($addition->notes ? '<br>'.e($addition->notes) : '');
                    @endphp
                    <x-dialog :id="'dialog-issue-addition-'.$addition->id" :title="'Serahkan bahan tambahan · '.$work->number" class="dialog-payment">
                        @include('warehouse.material-issue', [
                            'dialogId' => 'dialog-issue-addition-'.$addition->id,
                            'inputPrefix' => 'spk-add-'.$addition->id,
                            'issueUrl' => route('warehouse.material.addition', $addition),
                            'previewUrl' => route('warehouse.material.addition.preview', $addition),
                            'sampleUrl' => route('warehouse.material.addition.sample-proof', $addition),
                            'quantity' => $addition->remaining,
                            'item' => $item,
                            'addition' => $addition,
                            'workOrder' => $work,
                            'summaryNote' => $addSummary,
                        ])
                    </x-dialog>
                @endif
            @endforeach
        @endcan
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
                    @php $item = $addition->requirement->item; @endphp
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
                                <div class="table-actions">
                                    @can('warehouse.execute')
                                        @if(! $work->isHeld() && $addition->requirement->initial_remaining <= 0)
                                            @if(min($addition->remaining, $item->available) > 0)
                                                <button type="button" class="btn btn-primary btn-sm" data-dialog-open="dialog-issue-addition-{{ $addition->id }}">Serahkan bahan</button>
                                            @else
                                                <span class="subtext">Menunggu stok layak</span>
                                            @endif
                                        @elseif($addition->requirement->initial_remaining > 0)
                                            <span class="subtext">Serahkan bahan awal dahulu</span>
                                        @endif
                                    @endcan
                                    @can('production.manage')
                                        @php $cancelDialogId = 'cancel-addition-dialog-'.$addition->id; @endphp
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
                                </div>
                            @else
                                <span class="subtext">—</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="panel-body">
            <p class="subtext">Belum ada pengajuan bahan tambahan pada SPK ini.</p>
        </div>
    @endif
</section>
@endif
@endif

@if($renderMode !== 'panel')
@can('production.manage')
    @if($work->status !== 'closed' && ! $work->isHeld())
        @php
            $spkMaterials = $work->materials->loadMissing('item');
            $heldStageAdd = $work->stages->first(fn ($s) => $s->scrap_proposed > 0)
                ?? $work->stages->first(fn ($s) => $s->rework > 0)
                ?? $work->stages->first(fn ($s) => $s->submissions->where('failed', '>', 0)->isNotEmpty())
                ?? $work->stages->first();
            $shortUnitsAdd = max($work->unplanned_replacement, $work->scrapProposedCount(), $work->activeReworkCount());
            $defaultReasonAdd = ($work->scrapProposedCount() > 0 || $work->unplanned_replacement > 0) ? 'scrap' : 'shortage';
        @endphp
        <x-dialog id="dialog-request-addition" title="Ajukan Bahan Tambahan ke Gudang" class="dialog-wide">
            <form method="post" action="{{ route('production.material.request', $work) }}" class="form-stack">
                <x-token/>
                <input type="hidden" name="_dialog" value="dialog-request-addition">
                <div class="form-grid">
                    <x-field label="Tahap penggunaan" name="stage_id" input-id="additional-stage" dialog="dialog-request-addition" :required="true">
                        <select name="stage_id" id="additional-stage" required>
                            @foreach($work->stages as $stage)<option value="{{ $stage->id }}" @selected((old('stage_id') ?? $heldStageAdd?->id) == $stage->id)>{{ $stage->name }}</option>@endforeach
                        </select>
                    </x-field>
                    <x-field label="Alasan" name="reason" input-id="additional-reason" dialog="dialog-request-addition" :required="true">
                        <select name="reason" id="additional-reason" required>
                            @foreach(App\Models\MaterialAddition::REASONS as $key => $label)<option value="{{ $key }}" @selected((old('reason') ?? $defaultReasonAdd) === $key)>{{ $label }}</option>@endforeach
                        </select>
                    </x-field>
                </div>
                <div class="table-wrap">
                    <table class="work-table" aria-label="Daftar bahan tambahan SPK">
                        <thead>
                            <tr>
                                <th>Bahan</th>
                                <th class="text-right">Rencana SPK</th>
                                <th class="text-right" style="width:180px">Jumlah diminta</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($spkMaterials as $idx => $spkMat)
                                @php
                                    $matItem = $spkMat->item;
                                    $rawEst = (($spkMat->standard_quantity ?? $spkMat->initial) / max(1, $work->quantity)) * $shortUnitsAdd;
                                    $estQty = $shortUnitsAdd > 0
                                        ? (in_array($matItem->unit, ['lembar', 'buah', 'pcs'], true) ? (int) ceil(round($rawEst, 6)) : round($rawEst, 3))
                                        : 0;
                                    $val = old('items.'.$idx.'.quantity', $estQty > 0 ? $estQty : 0);
                                @endphp
                                <tr>
                                    <td>
                                        <strong>{{ $matItem->name }}</strong>
                                        <span class="subtext">{{ $matItem->unit }}</span>
                                        <input type="hidden" name="items[{{ $idx }}][item_id]" value="{{ $matItem->id }}">
                                    </td>
                                    <td class="text-right tabular-nums">{{ App\Support\Format::qty($spkMat->quantity) }} {{ $matItem->unit }}</td>
                                    <td class="text-right">
                                        <input type="number" name="items[{{ $idx }}][quantity]" step="0.001" min="0" max="10000000" value="{{ $val }}" aria-label="Jumlah {{ $matItem->name }}">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if(old('_dialog') === 'dialog-request-addition')
                    @error('items')<span class="field-error">{{ $message }}</span>@enderror
                @endif
                <x-field label="Catatan (opsional)" name="notes" input-id="additional-notes" maxlength="2000" dialog="dialog-request-addition"/>
                <x-dialog-actions>
                    <button class="btn btn-primary">Kirim ke Gudang</button>
                </x-dialog-actions>
            </form>
        </x-dialog>

        @if($work->unplanned_replacement > 0)
            <x-dialog id="dialog-plan-replacement" title="Rencanakan {{ $work->unplanned_replacement }} pcs unit pengganti">
                <form method="post" action="{{ route('production.replacement', $work) }}" class="form-stack">
                    <x-token/>
                    <input type="hidden" name="_dialog" value="dialog-plan-replacement">
                    <p class="inline-note">Produksi pengganti berjalan pada SPK yang sama ({{ $work->number }}) tanpa SPK baru.
                        @if($work->productionRequest->type === 'custom')
                            Untuk Custom, pastikan target {{ $work->quantity }} pcs terpenuhi atau selesaikan perubahan jumlah lewat kesepakatan pelanggan.
                        @else
                            Untuk Restock, Anda juga dapat menyesuaikan target saat penutupan SPK dengan alasan tercatat.
                        @endif
                    </p>
                    <div class="inline-note">
                        <strong>Pemeriksaan sisa &amp; cadangan bahan di area Produksi:</strong>
                        @foreach($work->materials as $rm)
                            @php
                                $inProdArea = max(0, round($rm->issued - $rm->consumed - $rm->waste - $rm->returned, 3));
                                $estNeed = ceil(round((($rm->standard_quantity ?? $rm->initial) / max(1, $work->quantity)) * $work->unplanned_replacement * 1000, 6)) / 1000;
                            @endphp
                            <br>{{ $rm->item->name }}: sisa di Produksi <strong>{{ App\Support\Format::qty($inProdArea) }} {{ $rm->item->unit }}</strong> · estimasi butuh {{ App\Support\Format::qty($estNeed) }} {{ $rm->item->unit }}
                        @endforeach
                        @if($work->scheduleSlot)
                            <br>Jadwal SPK: {{ $work->scheduleSlot->start_date->format('d/m/Y') }}–{{ $work->scheduleSlot->end_date->format('d/m/Y') }}
                            (<a class="document-link" href="{{ route('production.index', ['tab' => 'jadwal']) }}">cek kapasitas produksi</a>).
                        @endif
                    </div>
                    <div class="form-grid">
                        <x-field label="Jumlah pengganti (pcs)" name="quantity" input-id="replacement-quantity" type="number" min="1" :max="$work->unplanned_replacement" :value="$work->unplanned_replacement" dialog="dialog-plan-replacement" :required="true"/>
                        <x-field label="Rencana bahan & penyesuaian jadwal" name="reason" input-id="replacement-reason" minlength="5" dialog="dialog-plan-replacement" :required="true"/>
                    </div>
                    @if(! $work->replacementMaterialsReady())<p class="subtext text-red">Menunggu penyerahan bahan tambahan dari Gudang sebelum unit pengganti dibuka.</p>@endif
                    <x-dialog-actions>
                        <button type="button" class="btn btn-outline" data-dialog-open="dialog-request-addition">Minta bahan tambahan</button>
                        <button class="btn btn-primary" @disabled(! $work->replacementMaterialsReady())>Buka produksi pengganti</button>
                    </x-dialog-actions>
                </form>
            </x-dialog>
        @endif
    @endif
@endcan
@endif

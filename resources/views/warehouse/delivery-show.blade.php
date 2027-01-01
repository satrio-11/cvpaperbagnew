@extends('layouts.app')
@section('title', 'Pengiriman bahan · '.$delivery->number)
@section('content')
@php
    $user = auth()->user();
    $sampleEnabled = App\Support\SampleMaterialProof::enabled();
    $isWarehouseView = ($isWarehouseContext ?? false) && $user->can('warehouse.view');
    $backUrl = $isWarehouseView
        ? route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan', 'sub' => in_array($delivery->status_code, ['completed', 'cancelled'], true) ? 'riwayat' : 'pengiriman'])
        : route('transfers.index');
    $backLabel = $isWarehouseView
        ? 'Kembali ke Bahan ke Produksi'
        : ($user->role === 'operator' ? 'Kembali ke Penerimaan bahan' : 'Kembali ke Serah terima bahan');
    $showDispatchForm = $isWarehouseView
        && ! $delivery->dispatched_at
        && ! $delivery->cancelled_at
        && $user->can('warehouse.execute')
        && (int) $delivery->assigned_to === (int) $user->id;
    $showOperatorReceiveForm = ! $isWarehouseView
        && $delivery->dispatched_at
        && ! $delivery->cancelled_at
        && $user->can('production.operate')
        && $operatorPendingLines->isNotEmpty();
    $deliveryStatusTone = $delivery->cancelled_at
        ? 'gray'
        : ($delivery->status_code === 'completed'
            ? 'green'
            : ($delivery->has_transit_discrepancy ? 'red' : ($delivery->dispatched_at ? 'yellow' : 'blue')));
@endphp
<a class="back-link" href="{{ $backUrl }}"><x-icon name="arrow"/>{{ $backLabel }}</a>

<section class="panel order-hero-card section-gap" aria-label="Ringkasan jadwal pengiriman">
    <div class="order-hero-top">
        <div class="order-hero-title">
            <div class="detail-title">
                <h1>{{ $delivery->number }}</h1>
                <x-badge :value="$delivery->label" :tone="$deliveryStatusTone"/>
            </div>
            <p class="order-hero-sub">Pengiriman kolektif ke Area Produksi · {{ $delivery->spk_count }} SPK · {{ $delivery->material_kind_count }} jenis bahan</p>
            @if($delivery->cancelled_at)
                <p class="order-hero-alert is-warning">Dibatalkan pada {{ $delivery->cancelled_at->format('d/m/Y H:i') }} oleh {{ $delivery->canceller?->name ?? 'Kepala Gudang' }}: {{ $delivery->cancel_reason }}</p>
            @elseif($delivery->has_transit_discrepancy)
                <p class="order-hero-alert is-warning">Terdapat selisih transit STB yang perlu ditindaklanjuti.</p>
            @elseif($delivery->is_additional && $delivery->additional_reason)
                <p class="order-hero-alert">Pengiriman tambahan: {{ $delivery->additional_reason }}</p>
            @endif
        </div>
        <div class="next-action-buttons order-hero-actions">
            @if($isWarehouseView && ! $delivery->dispatched_at && ! $delivery->cancelled_at)
                @can('warehouse.manage')
                    <button type="button" class="btn btn-outline" data-dialog-open="dialog-reschedule-delivery">Ubah jadwal</button>
                    <button type="button" class="btn btn-outline" data-dialog-open="dialog-cancel-delivery">Batalkan jadwal</button>
                @endcan
            @endif
            @unless($showDispatchForm)
                <a class="btn btn-outline" href="{{ route('documents.show', ['material-delivery', $delivery->id]) }}" target="_blank" rel="noopener"><x-icon name="print"/>Cetak daftar</a>
            @endunless
        </div>
    </div>

    <dl class="order-hero-kpis delivery-hero-kpis">
        <div>
            <dt>Jadwal pengiriman</dt>
            <dd class="tabular-nums">
                {{ $delivery->scheduled_date->translatedFormat('d M Y') }} · {{ $delivery->scheduled_time }} WIB
                @if(! $delivery->dispatched_at && ! $delivery->cancelled_at)
                    <span class="subtext">{{ $delivery->time_remaining_label }}@if($delivery->is_additional) · Pengiriman tambahan @endif</span>
                @endif
            </dd>
        </div>
        <div>
            <dt>Petugas Gudang</dt>
            <dd>{{ $delivery->assignee?->name ?? 'Belum ditugaskan' }}@if($isWarehouseView)<span class="subtext">Dijadwalkan oleh {{ $delivery->creator?->name ?? 'Kepala Gudang' }}</span>@endif</dd>
        </div>
        <div>
            <dt>Pengiriman fisik</dt>
            <dd class="tabular-nums">{{ $delivery->dispatched_at ? $delivery->dispatched_at->translatedFormat('d M Y · H:i').' WIB' : ($delivery->cancelled_at ? 'Dibatalkan' : 'Belum dikirim') }}</dd>
        </div>
    </dl>

    @if($delivery->bukti_keluar_path || $delivery->ttd_pengirim_path || ($delivery->notes && ! $delivery->cancelled_at))
        <div class="order-hero-meta">
            @if($delivery->bukti_keluar_path)
                <a class="btn btn-outline btn-sm" href="{{ route('attachments.show', ['delivery-dispatch-proof', $delivery->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Lihat bukti pengiriman Gudang</a>
            @endif
            @if($delivery->ttd_pengirim_path)
                <a class="btn btn-outline btn-sm" href="{{ route('attachments.show', ['delivery-dispatch-sig', $delivery->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Tanda tangan Petugas Gudang</a>
            @endif
            @if($delivery->notes && ! $delivery->cancelled_at)
                <span class="subtext"><strong>Catatan:</strong> {{ $delivery->notes }}</span>
            @endif
        </div>
    @endif
</section>


@if($isWarehouseView && ! $delivery->dispatched_at && ! $delivery->cancelled_at)
    @can('warehouse.execute')
        @if((int) $delivery->assigned_to === (int) $user->id)
            <section class="panel section-gap" id="konfirmasi-pengiriman">
                <div class="panel-header">
                    <div>
                        <h2>Konfirmasi pengiriman kolektif</h2>
                        <p>Sesuaikan jumlah aktual bila berbeda, lampirkan satu bukti pengiriman untuk seluruh daftar bahan ini, lalu klik Konfirmasi pengiriman.</p>
                    </div>
                </div>
                <form method="post" action="{{ route('warehouse.deliveries.dispatch', $delivery) }}" enctype="multipart/form-data"
                    data-proof-form="delivery-dispatch" @if($sampleEnabled) data-sample-url="{{ route('warehouse.deliveries.sample-dispatch-proof', $delivery) }}" @endif
                    data-confirm="Stok Gudang akan dikurangi sesuai jumlah aktual dan STB diterbitkan untuk tiap SPK. Lanjutkan konfirmasi pengiriman?">
                    <x-token/>
                    <input type="hidden" name="use_sample_proof" value="0" data-use-sample-proof>

                    <div class="table-wrap"><table class="wh-compact-table">
                        <thead>
                            <tr>
                                <th>SPK &amp; Produk</th>
                                <th>Bahan</th>
                                <th class="text-right">Rencana</th>
                                <th class="text-right">Stok tersedia</th>
                                <th class="text-right" style="width:170px">Jumlah dikirim</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php
                                $lineIdx = 0;
                            @endphp
                            @foreach($delivery->items->groupBy('work_order_id')->values() as $groupIdx => $spkItems)
                                @php
                                    $groupWork = $spkItems->first()->workOrder;
                                @endphp
                                @foreach($spkItems->values() as $subIdx => $dItem)
                                    @php
                                        $item = $dItem->requirement->item;
                                        $unit = $item->unit ?: 'pcs';
                                        $maxAllowed = $dItem->material_addition_id
                                            ? min((float) ($dItem->addition?->remaining ?? 0), (float) $item->available)
                                            : min((float) $dItem->requirement->initial_remaining, (float) $item->available);
                                        $defaultQty = round(min((float) $dItem->planned_quantity, max(0.0, $maxAllowed)), 3);
                                    @endphp
                                    <tr class="{{ $groupIdx > 0 && $subIdx === 0 ? 'spk-group-divider' : '' }}">
                                        @if($subIdx === 0)
                                            <td rowspan="{{ $spkItems->count() }}" class="spk-group-cell">
                                                <strong>{{ $groupWork->number }}</strong>
                                                <span class="subtext">{{ $groupWork->productionRequest?->item?->name ?? 'Produksi' }}</span>
                                            </td>
                                        @endif
                                        <td>
                                            {{ $item->name }}@if($dItem->material_addition_id) <span class="subtext">(Tambahan)</span>@endif
                                        </td>
                                        <td class="text-right tabular-nums">{{ App\Support\Format::qty($dItem->planned_quantity) }} {{ $unit }}</td>
                                        <td class="text-right tabular-nums">{{ App\Support\Format::qty($item->available) }} {{ $unit }}</td>
                                        <td class="text-right">
                                            <input type="hidden" name="lines[{{ $lineIdx }}][delivery_item_id]" value="{{ $dItem->id }}">
                                            <input type="number" step="0.001" min="0" max="{{ max($defaultQty, (float) $item->available) }}"
                                                name="lines[{{ $lineIdx }}][quantity]"
                                                value="{{ old('lines.'.$lineIdx.'.quantity', $defaultQty) }}"
                                                aria-label="Jumlah dikirim {{ $item->name }} {{ $groupWork->number }}"
                                                class="input-compact" required>
                                        </td>
                                    </tr>
                                    @php
                                        $lineIdx++;
                                    @endphp
                                @endforeach
                            @endforeach
                        </tbody>
                    </table></div>

                    <div class="delivery-form-footer">
                        <div class="proof-notes-grid">
                            <x-proof-field
                                name="bukti_keluar"
                                input-id="delivery-dispatch-proof"
                                label="Bukti pengiriman kolektif (opsional)"
                                :sample-enabled="$sampleEnabled"
                                alt="Pratinjau bukti pengiriman kolektif"
                            >
                                <a class="btn btn-outline" href="{{ route('documents.show', ['material-delivery', $delivery->id]) }}" target="_blank" rel="noopener"><x-icon name="print"/>Cetak daftar</a>
                            </x-proof-field>
                            <x-field
                                label="Catatan pengiriman (opsional)"
                                name="notes"
                                input-id="delivery-dispatch-notes"
                                type="text"
                                maxlength="2000"
                                :value="$delivery->notes"
                                placeholder="Kondisi kemasan, lot bahan, atau catatan pengantaran"
                                hint="Kosongkan bila tidak ada catatan khusus."
                            />
                        </div>

                        @error('operation')<p class="field-error">{{ $message }}</p>@enderror
                        <div class="delivery-submit-row" style="justify-content:flex-end">
                            <button class="btn btn-primary" type="submit">Konfirmasi pengiriman</button>
                        </div>
                    </div>
                </form>
            </section>
        @else
            <section class="panel section-gap">
                <p class="subtext">Pengiriman ini ditugaskan kepada <strong>{{ $delivery->assignee?->name ?? 'Petugas Gudang lain' }}</strong>.</p>
            </section>
        @endif
    @endcan

    @can('warehouse.manage')
        <x-dialog id="dialog-reschedule-delivery" title="Ubah jadwal &amp; penugasan pengiriman" class="dialog-wide">
            <form method="post" action="{{ route('warehouse.deliveries.reschedule', $delivery) }}" class="payment-modal-form delivery-modal-stack">
                <x-token/>
                <input type="hidden" name="_dialog" value="dialog-reschedule-delivery">

                <div class="delivery-date-row">
                    <x-field dialog="dialog-reschedule-delivery" label="Tanggal pengiriman" name="scheduled_date" input-id="resched-date" type="date" :value="$delivery->scheduled_date->toDateString()" required/>
                    <x-field dialog="dialog-reschedule-delivery" label="Waktu" name="scheduled_time" input-id="resched-time" type="time" :value="$delivery->scheduled_time" required/>
                    <div class="field">
                        <label for="resched-clerk">Petugas Gudang</label>
                        <select id="resched-clerk" name="assigned_to" required>
                            @foreach($clerks as $clerk)
                                <option value="{{ $clerk->id }}" @selected((int) $delivery->assigned_to === (int) $clerk->id)>{{ $clerk->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <label class="checkbox-line">
                    <input type="checkbox" name="is_additional" value="1" data-standalone-additional-toggle @checked(old('is_additional', $delivery->is_additional))>
                    <span>Tandai sebagai pengiriman tambahan mendesak</span>
                </label>

                <div data-additional-reason-wrap @unless(old('is_additional', $delivery->is_additional)) hidden @endunless>
                    <x-field dialog="dialog-reschedule-delivery" label="Alasan pengiriman tambahan" name="additional_reason" input-id="resched-reason" :value="$delivery->additional_reason" maxlength="500" placeholder="Jelaskan kebutuhan mendesak / susulan"/>
                </div>

                <x-field dialog="dialog-reschedule-delivery" label="Catatan jadwal (opsional)" name="notes" input-id="resched-notes" type="textarea" rows="2" :value="$delivery->notes" maxlength="2000"/>

                @if(old('_dialog') === 'dialog-reschedule-delivery')
                    @error('operation')<p class="field-error">{{ $message }}</p>@enderror
                @endif

                <div class="form-actions dialog-actions">
                    <button type="button" class="btn btn-outline" data-dialog-close>Batal</button>
                    <button class="btn btn-primary" type="submit">Simpan perubahan jadwal</button>
                </div>
            </form>
        </x-dialog>

        <x-dialog id="dialog-cancel-delivery" title="Batalkan jadwal pengiriman" class="dialog-payment">
            <form method="post" action="{{ route('warehouse.deliveries.cancel', $delivery) }}" class="payment-modal-form delivery-modal-stack">
                <x-token/>
                <input type="hidden" name="_dialog" value="dialog-cancel-delivery">
                <p class="subtext">Pembatalan hanya dapat dilakukan sebelum pengiriman berjalan. Komitmen stok pada jadwal {{ $delivery->number }} akan langsung dilepas agar SPK dapat dijadwalkan ulang.</p>
                <x-field dialog="dialog-cancel-delivery" label="Alasan pembatalan jadwal" name="reason" input-id="cancel-delivery-reason" type="textarea" rows="3" required minlength="5" maxlength="1000" placeholder="Contoh: Digabung ke pengiriman berikutnya / menunggu bahan kurang tiba"/>
                @if(old('_dialog') === 'dialog-cancel-delivery')
                    @error('operation')<p class="field-error">{{ $message }}</p>@enderror
                @endif
                <div class="form-actions dialog-actions">
                    <button type="button" class="btn btn-outline" data-dialog-close>Tutup</button>
                    <button class="btn btn-danger" type="submit">Batalkan jadwal pengiriman</button>
                </div>
            </form>
        </x-dialog>
    @endcan
@endif

@if($showOperatorReceiveForm)
    <section class="panel section-gap" id="konfirmasi-penerimaan">
        <div class="panel-header">
            <div>
                <h2>Konfirmasi terima bahan (SPK Anda)</h2>
                <p>Menampilkan seluruh bahan pada pengiriman ini untuk SPK yang menjadi tanggung jawab Anda ({{ $user->name }}). Ubah jumlah aktual hanya jika terdapat selisih.</p>
            </div>
            <span class="count-pill">{{ $operatorPendingLines->count() }} baris</span>
        </div>
        <form method="post" action="{{ route('transfers.delivery.receive', $delivery) }}" enctype="multipart/form-data"
            data-proof-form="delivery-receipt" @if($sampleEnabled) data-sample-url="{{ route('transfers.delivery.sample-receipt-proof', $delivery) }}" @endif
            data-confirm="Konfirmasi penerimaan fisik bahan untuk SPK Anda?">
            <x-token/>
            <input type="hidden" name="use_sample_proof" value="0" data-use-sample-proof>

            <div class="table-wrap"><table class="wh-compact-table">
                <thead>
                    <tr>
                        <th>SPK &amp; No. STB</th>
                        <th>Bahan</th>
                        <th class="text-right">Dikirim</th>
                        <th class="text-right" style="width:170px">Diterima aktual</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        $recIdx = 0;
                    @endphp
                    @foreach($operatorPendingLines->groupBy(fn ($l) => $l->material_transfer_id)->values() as $groupIdx => $stbLines)
                        @php
                            $groupStb = $stbLines->first()->transfer;
                        @endphp
                        @foreach($stbLines->values() as $subIdx => $line)
                            @php
                                $item = $line->requirement->item;
                                $unit = $item->unit ?: 'pcs';
                            @endphp
                            <tr class="{{ $groupIdx > 0 && $subIdx === 0 ? 'spk-group-divider' : '' }}">
                                @if($subIdx === 0)
                                    <td rowspan="{{ $stbLines->count() }}" class="spk-group-cell">
                                        <strong>{{ $groupStb->workOrder->number }}</strong>
                                        <span class="subtext">{{ $groupStb->number }} · {{ $groupStb->workOrder->productionRequest?->item?->name ?? 'Produksi' }}</span>
                                    </td>
                                @endif
                                <td>{{ $item->name }}@if($line->material_addition_id) <span class="subtext">(Tambahan)</span>@endif</td>
                                <td class="text-right tabular-nums">{{ App\Support\Format::qty($line->remaining) }} {{ $unit }}</td>
                                <td class="text-right">
                                    <input type="hidden" name="lines[{{ $recIdx }}][line_id]" value="{{ $line->id }}">
                                    <input type="number" step="0.001" min="0" max="{{ $line->remaining }}"
                                        name="lines[{{ $recIdx }}][quantity]"
                                        value="{{ old('lines.'.$recIdx.'.quantity', $line->remaining) }}"
                                        aria-label="Jumlah diterima {{ $item->name }} {{ $groupStb->workOrder->number }}"
                                        class="input-compact" required>
                                </td>
                            </tr>
                            @php
                                $recIdx++;
                            @endphp
                        @endforeach
                    @endforeach
                </tbody>
            </table></div>

            <div class="delivery-form-footer">
                <div class="proof-notes-grid">
                    <x-proof-field
                        name="bukti_terima"
                        input-id="delivery-receipt-proof"
                        label="Bukti penerimaan / foto fisik (opsional)"
                        :sample-enabled="$sampleEnabled"
                        alt="Pratinjau bukti penerimaan bahan"
                    />
                    <x-field
                        label="Catatan kondisi fisik / selisih (opsional)"
                        name="notes"
                        input-id="delivery-receipt-notes"
                        type="text"
                        maxlength="2000"
                        placeholder="Isi keterangan jika jumlah berbeda atau ada kerusakan"
                        hint="Wajib diisi bila jumlah diterima tidak sama dengan dikirim."
                    />
                </div>

                @error('operation')<p class="field-error">{{ $message }}</p>@enderror
                <div class="delivery-submit-row" style="justify-content:flex-end">
                    <button class="btn btn-primary" type="submit">Konfirmasi penerimaan</button>
                </div>
            </div>
        </form>
    </section>
@endif

@if(! $showDispatchForm && ! $showOperatorReceiveForm)
<section class="panel delivery-detail-panel section-gap">
    <div class="panel-header">
        <div>
            <h2>Rincian per SPK &amp; dokumen STB</h2>
        </div>
        <span class="count-pill">{{ $spkGroups->count() }} SPK</span>
    </div>

    <div class="panel-body delivery-spk-list">
        @foreach($spkGroups as $group)
            @php
                $work = $group['work'];
                $stb = $group['transfer'];
            @endphp
            <article class="delivery-spk-card">
                <div class="delivery-spk-head">
                    <div class="delivery-spk-title">
                        <strong>@can('production.view')<a class="document-link" href="{{ route('production.show', $work) }}">{{ $work->number }}</a>@else {{ $work->number }}@endcan · {{ $work->productionRequest?->item?->name ?? 'Produksi' }}</strong>
                        <span class="subtext">@if($user->role !== 'operator')Operator: {{ $work->operator?->name ?? 'Belum ditentukan' }} · @endif Target: {{ $work->quantity }} pcs</span>
                    </div>
                    <div class="delivery-spk-actions">
                        @if($stb)
                            <x-badge :value="$stb->label" :tone="$stb->lines->contains(fn ($l) => $l->remaining > 0) ? 'yellow' : 'green'"/>
                            <a class="btn btn-outline btn-sm" href="{{ route('transfers.show', $stb) }}">Detail STB {{ $stb->number }}</a>
                            <a class="btn btn-outline btn-sm" href="{{ route('documents.show', ['transfer', $stb->id]) }}" target="_blank" rel="noopener"><x-icon name="print"/>STB</a>
                        @else
                            <x-badge value="Menunggu pengiriman Gudang" tone="blue"/>
                        @endif
                    </div>
                </div>
                <div class="table-wrap"><table class="wh-compact-table delivery-spk-table">
                    <colgroup>
                        <col>
                        <col style="width:14%">
                        <col style="width:14%">
                        <col style="width:14%">
                        <col style="width:15%">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Bahan baku</th>
                            <th class="text-right">Rencana</th>
                            <th class="text-right">Dikirim</th>
                            <th class="text-right">Diterima</th>
                            <th class="text-right">Sisa transit</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($group['items'] as $dItem)
                            @php
                                $item = $dItem->requirement->item;
                                $unit = $item->unit ?: 'pcs';
                                $stbLine = $stb?->lines->first(fn ($l) => (int) $l->material_requirement_id === (int) $dItem->material_requirement_id && (int) ($l->material_addition_id ?? 0) === (int) ($dItem->material_addition_id ?? 0));
                            @endphp
                            <tr>
                                <td>{{ $item->name }}@if($dItem->material_addition_id) <span class="subtext">(Tambahan)</span>@endif</td>
                                <td class="text-right tabular-nums">{{ App\Support\Format::qty($dItem->planned_quantity) }} {{ $unit }}</td>
                                <td class="text-right tabular-nums">{{ $delivery->dispatched_at ? App\Support\Format::qty($dItem->dispatched_quantity ?? 0).' '.$unit : '—' }}</td>
                                <td class="text-right tabular-nums">{{ $stbLine ? App\Support\Format::qty($stbLine->accepted).' '.$unit : '0 '.$unit }}</td>
                                <td class="text-right tabular-nums">{{ $stbLine ? App\Support\Format::qty($stbLine->remaining).' '.$unit : '0 '.$unit }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            </article>
        @endforeach
    </div>
</section>
@endif
@endsection

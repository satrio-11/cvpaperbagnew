@extends('layouts.app')
@section('title','Terbitkan SPK')
@section('content')
@php
    $order = $need->orderLine?->order;
    $custDue = $need->due_date ? \Carbon\Carbon::parse($need->due_date)->startOfDay() : null;
    $initStart = old('start_date', $schedule?->start_date->toDateString() ?? ($capacityPlan['start_date']->toDateString() ?? today()->toDateString()));
    $initReady = old('due_date', $schedule?->end_date->toDateString() ?? ($capacityPlan['ready_estimate']->toDateString() ?? ($custDue?->toDateString() ?? today()->toDateString())));
    $minReadyDate = $schedule?->end_date->toDateString() ?? ($capacityPlan['ready_estimate']->toDateString() ?? $initStart);
    $exceedsTarget = $need->type === 'custom' && $custDue && $capacityPlan && $capacityPlan['ready_estimate']->gt($custDue);
    $specShort = collect([
        $specification['material'] ?? null,
        ! empty($specification['grammage']) ? $specification['grammage'].' gsm' : null,
        $specification['dimensions'] ?? null,
    ])->filter()->join(' · ');
    $timeline = App\Support\OrderTimeline::forProduction(
        $need->loadMissing(['workOrders.stages.submissions', 'workOrders.materials.transferLines.receipts', 'workOrders.outputHandovers.receipts', 'orderLine.order']),
        $schedule
    );
@endphp

<a class="back-link" href="{{ route('production.index') }}"><x-icon name="arrow"/>Kembali ke pekerjaan</a>

<div class="page-heading">
    <div>
        <h1>Terbitkan SPK</h1>
        <p>{{ $need->item->name }} · {{ $need->number }}</p>
    </div>
    <x-badge :value="$need->remaining.' pcs belum direncanakan'" tone="blue"/>
</div>

<section class="panel order-overview-card spk-overview-card section-gap" aria-label="Ringkasan kebutuhan produksi">
    <dl class="order-overview-grid spk-create-overview">
        <div>
            <dt>Produk</dt>
            <dd>{{ $need->item->name }}</dd>
        </div>
        <div>
            <dt>Jenis</dt>
            <dd>{{ $need->type === 'custom' ? 'Custom'.($order ? ' · v'.$order->version : '') : 'Restock' }}</dd>
        </div>
        <div>
            <dt>{{ $need->type === 'custom' ? 'Target pelanggan' : 'Target selesai' }}</dt>
            <dd class="tabular-nums">{{ $custDue ? \App\Support\Format::dateShort($custDue, true) : '—' }}</dd>
        </div>
        <div>
            <dt>Jumlah kebutuhan</dt>
            <dd class="tabular-nums">{{ App\Support\Format::qty($need->remaining) }} pcs</dd>
        </div>
    </dl>

    @if($need->type === 'custom' && $order)
        <details class="order-extra-details is-bordered">
            <summary class="order-extra-summary">
                <span>Spesifikasi &amp; desain Custom @if($specShort)<small class="muted">· {{ $specShort }}</small>@endif</span>
                <span class="payment-history-toggle" aria-hidden="true">
                    <span class="when-closed">Detail</span>
                    <span class="when-open">Tutup</span>
                    <x-icon name="down"/>
                </span>
            </summary>
            <div class="order-extra-body">
                @include('production.design-preview', [
                    'agreement' => $order->current_agreement,
                    'order' => $order,
                    'specification' => $specification,
                    'need' => $need,
                    'schedule' => $schedule,
                    'compact' => true,
                    'title' => 'Spesifikasi & pratinjau desain Custom',
                ])
            </div>
        </details>
    @endif
</section>

<section class="panel order-workspace-card section-gap" aria-label="Pelacakan pekerjaan produksi">
    @include('production.tracking-steps', ['timeline' => $timeline])
</section>

<form method="post" action="{{ route('production.store', $need) }}" class="section-gap" data-work-plan
    data-confirm="Terbitkan SPK dan kirim kebutuhan bahan ke Gudang?">
    <x-token/>
    @if($bom)
        <input type="hidden" name="bom_item_id" value="{{ $bom->id }}">
        <input type="hidden" name="bom_revision" value="{{ App\Support\MaterialRecommendation::fingerprint($bom) }}">
    @endif
    @if($order)<input type="hidden" name="versi_desain" value="{{ $order->version }}">@endif

    <section class="panel spk-unified-card"
        @if(! $schedule && $capacityPlan)
            data-spk-scheduler
            data-preview-url="{{ route('production.schedule.preview') }}"
            data-order-type="{{ $need->type }}"
            data-category="{{ $capCategory }}"
            data-customer-due="{{ $need->type === 'custom' && $custDue ? $custDue->toDateString() : '' }}"
            data-current-month="{{ $calendarGrid['month'] ?? today()->format('Y-m') }}"
        @endif
    >
        {{-- Bagian 1: Rencana kerja --}}
        <div class="spk-card-section">
            <div class="spk-section-head">
                <h2>Rencana kerja</h2>
                @if($schedule)
                    <span class="badge badge-blue">Jadwal disepakati · {{ \App\Support\Format::dateRange($schedule->start_date, $schedule->end_date) }}</span>
                @endif
            </div>

            <div class="form-grid">
                <x-field label="Target produksi (pcs)" name="quantity" type="number" :value="$need->remaining" min="1" :max="$need->remaining" :required="true"/>
                <x-field label="Operator penanggung jawab" name="operator_id" :required="true">
                    <select id="operator_id" name="operator_id" required>
                        @foreach($operators as $operator)
                            <option value="{{ $operator->id }}" @selected(old('operator_id') == $operator->id)>{{ $operator->name }}</option>
                        @endforeach
                    </select>
                </x-field>

                <x-field label="Prioritas" name="priority">
                    <select name="priority">
                        <option value="normal">Normal</option>
                        <option value="high" @selected(old('priority') === 'high')>Tinggi</option>
                    </select>
                </x-field>
                @if(! $schedule && $resources->count() > 1)
                    <x-field label="Lini produksi" name="schedule_resource_id" :required="true">
                        <select id="schedule_resource_id" name="schedule_resource_id" data-spk-resource required>
                            @foreach($resources as $resource)
                                <option value="{{ $resource->id }}" @selected(old('schedule_resource_id', $resources->first()->id) == $resource->id)>{{ $resource->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                @elseif(! $schedule && $resources->count() === 1)
                    <input type="hidden" name="schedule_resource_id" value="{{ $resources->first()->id }}" data-spk-resource>
                @endif
                <x-field label="Standar mutu / catatan QC (opsional)" name="quality_standard" type="text" :value="old('quality_standard', $defaultQualityStandard)"/>
            </div>

            @php
                $initMatDue = old('material_due_date', $schedule?->material_due_date?->toDateString() ?? ($capacityPlan['material_due_date']->toDateString() ?? $initStart));
                $matDueCarbon = \Carbon\Carbon::parse($initMatDue);
                $startCarbon = \Carbon\Carbon::parse($initStart);
                $matDueNote = $matDueCarbon->lt($startCarbon) ? '1 hari kerja sebelum mulai' : 'Hari yang sama saat mulai';
            @endphp

            @if($schedule)
                <div class="spk-date-flow" aria-label="Jadwal otomatis SPK">
                    <div class="spk-date-step">
                        <small>1. Bahan harus siap</small>
                        <strong class="tabular-nums">{{ \App\Support\Format::dateShort($matDueCarbon, true) }}</strong>
                        <span>{{ $matDueNote }}</span>
                        <input type="hidden" name="material_due_date" value="{{ $initMatDue }}">
                    </div>
                    <div class="spk-date-step">
                        <small>2. Mulai produksi</small>
                        <strong class="tabular-nums">{{ \App\Support\Format::dateShort($startCarbon, true) }}</strong>
                        <span>Mengikuti jadwal disepakati</span>
                        <input type="hidden" name="start_date" value="{{ $initStart }}">
                    </div>
                    <div class="spk-date-step">
                        <small>3. Estimasi selesai</small>
                        <strong class="tabular-nums">{{ \App\Support\Format::dateShort(\Carbon\Carbon::parse($initReady), true) }}</strong>
                        <span>Mengikuti jadwal disepakati</span>
                        <input type="hidden" name="due_date" value="{{ $initReady }}">
                    </div>
                </div>
            @elseif($capacityPlan)
                <div class="spk-date-flow" aria-label="Jadwal otomatis SPK">
                    <div class="spk-date-step">
                        <small>1. Bahan harus siap</small>
                        <input type="hidden" name="material_due_date" value="{{ $initMatDue }}" data-spk-mat-due>
                        <strong class="tabular-nums" data-spk-mat-label>{{ \App\Support\Format::dateShort($matDueCarbon, true) }}</strong>
                        <span data-spk-mat-note>{{ $matDueNote }}</span>
                    </div>
                    <div class="spk-date-step is-highlight">
                        <small>2. Rekomendasi mulai</small>
                        <input type="hidden" name="start_date" value="{{ $initStart }}" data-spk-start-input>
                        <div class="spk-date-step-row">
                            <strong class="tabular-nums" data-spk-start-label>{{ \App\Support\Format::dateShort($startCarbon, true) }}</strong>
                            <button type="button" id="spk-start-trigger" class="btn btn-outline btn-sm" data-spk-cal-open><x-icon name="calendar"/>Ubah jadwal</button>
                        </div>
                        <span>Otomatis dari antrean tersedia</span>
                        @error('start_date')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="spk-date-step">
                        <label for="due_date" class="spk-date-step-label">3. Estimasi selesai</label>
                        <input id="due_date" name="due_date" type="date" class="spk-date-inline-input" value="{{ $initReady }}" min="{{ $minReadyDate }}" data-spk-ready-input required>
                        <span>{{ $need->type === 'custom' ? 'Min. 3 hari kerja Custom' : 'Sesuai beban antrean' }}</span>
                        @error('due_date')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                </div>

                <div class="spk-alloc-strip {{ $exceedsTarget ? 'is-warning' : '' }}" data-spk-plan-box>
                    <div class="spk-alloc-row">
                        <span class="muted">Alokasi harian</span>
                        <div class="alloc-chips" data-plan-allocations>
                            @foreach($capacityPlan['allocations'] as $alloc)
                                <span class="alloc-chip">{{ \App\Support\Format::dateShort(\Carbon\Carbon::parse($alloc['date'])) }}: {{ number_format($alloc['quantity'], 0, ',', '.') }} pcs</span>
                            @endforeach
                        </div>
                        <span class="muted">· Estimasi simulasi: {{ number_format($capacityPlan['daily_capacity'], 0, ',', '.') }} pcs/hari (dapat diubah di pengaturan lini)</span>
                    </div>
                    <p class="subtext text-red" data-plan-due-warning @unless($exceedsTarget) hidden @endunless>Estimasi produksi melewati target pelanggan.</p>
                    <div data-plan-overtime-wrap @unless($capacityPlan['needs_overtime']) hidden @endunless>
                        <p class="subtext" data-plan-overtime-note>
                            @if($capacityPlan['overtime_recommendation'])
                                Rekomendasi lembur opsional: +{{ number_format($capacityPlan['overtime_recommendation']['overtime_qty'], 0, ',', '.') }} pcs pada {{ \App\Support\Format::dateShort(\Carbon\Carbon::parse($capacityPlan['overtime_recommendation']['date'])) }}.
                            @endif
                        </p>
                        <label class="checkbox-inline">
                            <input type="checkbox" name="allow_overtime" value="1" data-spk-overtime @checked(old('allow_overtime'))>
                            <span>Setujui lembur jika diperlukan</span>
                        </label>
                    </div>
                </div>
            @endif
        </div>

        {{-- Bagian 2: Kebutuhan bahan --}}
        <div class="spk-card-section" data-testid="bahan-rekomendasi">
            <div class="spk-section-head">
                <div>
                    <div class="need-title-row">
                        <h2>Kebutuhan bahan</h2>
                        @if(! empty($bomSourceLabel))
                            <x-badge :value="$bomSourceLabel" :tone="$bomIsEstimate ? 'yellow' : 'green'"/>
                        @endif
                    </div>
                    @if($bom && $applicableBomLines->isNotEmpty())
                        @if($bomSource !== 'category')
                            <p class="subtext">Acuan {{ $bom->name }}.</p>
                        @endif
                    @elseif($manual)
                        <p class="subtext">Lengkapi kebutuhan bahan sesuai spesifikasi.</p>
                    @else
                        <p class="subtext">Standar bahan belum tersedia. Lengkapi kebutuhan bahan sesuai spesifikasi.</p>
                    @endif
                </div>
            </div>

            @if(! empty($ambiguousMaterial))
                <div class="inline-note section-gap">
                    <strong>Spesifikasi bahan perlu dipastikan:</strong> {{ $specification['material'] ?? '—' }}.
                </div>
            @endif
            @if(! empty($missingMaterials))
                <div class="inline-note section-gap" data-testid="missing-material-warning">
                    <strong>Bahan belum terdaftar di master:</strong>
                    <ul>
                        @foreach($missingMaterials as $msg)
                            <li>{{ $msg }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @if($differences)
                <div class="inline-note section-gap">
                    <strong>Periksa spesifikasi acuan</strong>
                    <p>Berbeda atau belum tercatat: {{ implode(', ', $differences) }}.</p>
                    <label class="checkbox"><input type="checkbox" name="tinjau_acuan" value="1" required @checked(old('tinjau_acuan'))>Saya sudah meninjau spesifikasi dan kebutuhan bahan.</label>
                    @error('tinjau_acuan')<span class="field-error">{{ $message }}</span>@enderror
                </div>
            @endif

            @php
                $rates = $applicableBomLines->keyBy('material_id');
                $defaults = $rates->map(function ($line) use ($need) {
                    return ['item_id' => $line->material_id, 'quantity' => $line->quantityFor((int) old('quantity', $need->remaining)), 'automatic' => true];
                })->values()->all();
            @endphp

            <div data-repeater class="section-gap">
                <div class="table-wrap material-plan-wrap">
                    <table class="material-plan is-request-only" role="table" aria-label="Kebutuhan bahan SPK">
                        <thead role="rowgroup"><tr role="row">
                            <th role="columnheader">Bahan</th>
                            <th role="columnheader">Satuan</th>
                            <th role="columnheader">Pemakaian / pcs</th>
                            <th role="columnheader">Cadangan (%)</th>
                            <th role="columnheader">Total kebutuhan</th>
                            <th role="columnheader"><span class="visually-hidden">Aksi</span></th>
                        </tr></thead>
                        <tbody role="rowgroup" data-lines>
                            @foreach(old('materials', $defaults ?: [[]]) as $i => $row)
                                @include('production.material-plan-row')
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <button type="button" class="add-row" data-add-line><x-icon name="plus"/>Tambah bahan</button>
                <template>@include('production.material-plan-row', ['i' => 0, 'row' => []])</template>
            </div>
        </div>

        {{-- Bagian 3: Tahap produksi (ringkas, bisa dibuka bila perlu) --}}
        <div class="spk-card-section">
            <details class="order-extra-details is-bordered">
                <summary class="order-extra-summary">
                    <span>Tahap produksi &amp; pemeriksaan <small class="muted">· {{ count($stagePlan['stages']) }} tahap ({{ count($stagePlan['required_qc']) }} titik QC wajib)</small></span>
                    <span class="payment-history-toggle" aria-hidden="true">
                        <span class="when-closed">Detail</span>
                        <span class="when-open">Tutup</span>
                        <x-icon name="down"/>
                    </span>
                </summary>
                <div class="order-extra-body">
                    <div class="spk-stages-grid">
                        @foreach($stagePlan['stages'] as $name)
                            @php
                                $mandatory = in_array($name, $stagePlan['required_qc'], true);
                                $stageDisplay = $stagePlan['labels'][$name] ?? $name;
                            @endphp
                            <label class="spk-stage-chip {{ $mandatory ? 'is-mandatory' : '' }}">
                                <input type="checkbox" name="stages[]" value="{{ $name }}"
                                    @checked($mandatory || in_array($name, old('stages', $stagePlan['stages']))) @disabled($mandatory)>
                                <span class="spk-stage-name">{{ $stageDisplay }}</span>
                                <span class="badge {{ $mandatory ? 'badge-yellow' : 'badge-gray' }}">{{ $mandatory ? 'QC wajib' : 'Catat hasil' }}</span>
                            </label>
                            @if($mandatory)<input type="hidden" name="stages[]" value="{{ $name }}">@endif
                        @endforeach
                    </div>
                </div>
            </details>
        </div>

        {{-- Footer aksi --}}
        <div class="spk-card-footer">
            <span class="subtext">Stok bahan berkurang saat diserahkan Gudang.</span>
            <div class="spk-submit-actions">
                <a class="btn btn-outline" href="{{ route('production.index') }}">Batal</a>
                <button class="btn btn-primary" data-testid="spk-terbitkan" @disabled($need->remaining < 1)>Terbitkan SPK <x-icon name="arrow"/></button>
            </div>
        </div>
    </section>
</form>

@if(! $schedule && $calendarGrid)
    <x-dialog id="dialog-spk-calendar" title="Pilih tanggal mulai produksi" class="dialog-wide spk-cal-dialog">
        <div class="spk-cal-wrap" data-spk-cal-modal>
            <div class="week-strip-header">
                <div>
                    <h3 class="spk-cal-month" data-spk-cal-label>{{ $calendarGrid['month_label'] }}</h3>
                    <p class="subtext" style="margin:2px 0 0">Estimasi kapasitas simulasi: {{ number_format($capacityPlan['daily_capacity'] ?? 1000, 0, ',', '.') }} pcs/hari · bukan standar resmi pabrik.</p>
                </div>
                <div class="week-strip-nav">
                    <button type="button" class="btn btn-outline btn-sm" data-spk-cal-nav="{{ $calendarGrid['prev_month'] }}" aria-label="Bulan sebelumnya">‹</button>
                    <button type="button" class="btn btn-outline btn-sm" data-spk-cal-nav="{{ $calendarGrid['next_month'] }}" aria-label="Bulan berikutnya">›</button>
                </div>
            </div>
            <div class="month-weekdays" aria-hidden="true">
                @foreach(['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $wd)
                    <span>{{ $wd }}</span>
                @endforeach
            </div>
            <div class="month-cal-grid" data-spk-cal-grid>
                @foreach($calendarGrid['days'] as $day)
                    <button type="button"
                        class="month-day-cell spk-cal-day is-{{ $day['tone'] }} {{ ! $day['in_month'] ? 'is-outside' : '' }} {{ $day['is_today'] ? 'is-today' : '' }} {{ $day['is_selected'] ? 'is-selected' : '' }}"
                        data-pick-date="{{ $day['date_string'] }}"
                        @disabled(! $day['selectable'])>
                        <div class="week-day-top">
                            <span class="month-day-num">{{ $day['day_num'] }}</span>
                            @if($day['is_today'])
                                <span class="week-today-dot">Hari ini</span>
                            @elseif($day['selectable'] && $day['used_qty'] > 0)
                                <span class="month-spk-dot">Sisa {{ number_format($day['remaining_qty'], 0, ',', '.') }}</span>
                            @endif
                        </div>
                        @if(! $day['is_working'])
                            <span class="month-cap-text is-holiday">Libur</span>
                        @else
                            <strong class="month-cap-text tabular-nums">{{ number_format($day['used_qty'], 0, ',', '.') }} / {{ number_format($day['daily_capacity'], 0, ',', '.') }}</strong>
                        @endif
                    </button>
                @endforeach
            </div>
            <div class="cap-legend" aria-label="Keterangan warna kapasitas">
                <span><i class="cap-dot is-available"></i>Tersedia</span>
                <span><i class="cap-dot is-busy"></i>Padat ≥80%</span>
                <span><i class="cap-dot is-full"></i>Penuh</span>
                <span><i class="cap-dot is-overtime"></i>Lembur</span>
                <span><i class="cap-dot is-holiday"></i>Libur / Lewat</span>
            </div>
        </div>
    </x-dialog>
@endif
@endsection

@extends('layouts.app')
@section('title','Terbitkan SPK')
@section('content')
<a class="back-link" href="{{ route('production.index') }}"><x-icon name="arrow"/>Kembali ke produksi</a>
<div class="page-heading">
    <div>
        <h1>Terbitkan SPK</h1>
    </div>
    <x-badge :value="$need->remaining.' pcs belum direncanakan'" tone="blue"/>
</div>

@if($need->type === 'custom')
    @include('production.design-preview', [
        'agreement' => $need->orderLine->order->current_agreement,
        'order' => $need->orderLine->order,
        'specification' => $specification,
        'need' => $need,
        'schedule' => $schedule,
        'title' => 'Spesifikasi & pratinjau desain Custom',
    ])
    @if($bomProducts->isNotEmpty() || $categoryTemplates->isNotEmpty())
        <section class="form-panel section-gap">
            <div class="form-section-heading">
                <div>
                    <h2>Acuan standar bahan</h2>
                </div>
            </div>
            <form method="get" action="{{ route('production.create', $need) }}" class="bom-reference">
                <x-field label="Acuan standar" name="bom_item_id">
                    <select id="bom_item_id" name="bom_item_id">
                        <option value="">Pencocokan otomatis</option>
                        @if($categoryTemplates->isNotEmpty())
                            <optgroup label="Standar kategori">
                                @foreach($categoryTemplates as $tpl)
                                    <option value="{{ $tpl->id }}" @selected($bom?->id === $tpl->id)>{{ $tpl->name }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                        @if($bomProducts->isNotEmpty())
                            <optgroup label="Standar khusus produk">
                                @foreach($bomProducts as $product)
                                    <option value="{{ $product->id }}" @selected($bom?->id === $product->id)>{{ $product->code }} · {{ $product->name }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                    </select>
                </x-field>
                <button class="btn btn-outline">Tampilkan acuan</button>
                <a class="btn btn-outline" href="{{ route('production.create', [$need, 'mode' => 'manual']) }}">Isi manual</a>
            </form>
        </section>
    @endif
@endif

<form method="post" action="{{ route('production.store', $need) }}" class="form-stack section-gap" data-work-plan
    data-confirm="Terbitkan SPK dan kirim kebutuhan bahan ke Gudang?">
    <x-token/>
    @if($bom)
        <input type="hidden" name="bom_item_id" value="{{ $bom->id }}">
        <input type="hidden" name="bom_revision" value="{{ App\Support\MaterialRecommendation::fingerprint($bom) }}">
    @endif
    @if($need->orderLine)<input type="hidden" name="versi_desain" value="{{ $need->orderLine->order->version }}">@endif

    <section class="form-panel"
        @if(! $schedule && $capacityPlan)
            data-spk-scheduler
            data-preview-url="{{ route('production.schedule.preview') }}"
            data-order-type="{{ $need->type }}"
            data-category="{{ $capCategory }}"
            data-customer-due="{{ $need->type === 'custom' && $need->due_date ? \Carbon\Carbon::parse($need->due_date)->toDateString() : '' }}"
            data-current-month="{{ $calendarGrid['month'] ?? today()->format('Y-m') }}"
        @endif
    >
        <div class="form-section-heading"><div><h2>Rencana kerja</h2></div></div>
        @if($need->type !== 'custom')
            <dl class="spk-meta-strip">
                <div>
                    <dt>Kebutuhan</dt>
                    <dd>{{ $need->number }} · {{ ucfirst($need->type) }}</dd>
                </div>
                <div>
                    <dt>Produk</dt>
                    <dd>{{ $need->item->name }}</dd>
                </div>
                @if($schedule)
                    <div>
                        <dt>Jadwal disepakati</dt>
                        <dd class="tabular-nums">{{ \App\Support\Format::dateRange($schedule->start_date, $schedule->end_date, true) }}</dd>
                    </div>
                @endif
            </dl>
        @endif
        @php
            $initStart = old('start_date', $schedule?->start_date->toDateString() ?? ($capacityPlan['start_date']->toDateString() ?? today()->toDateString()));
            $initReady = old('due_date', $schedule?->end_date->toDateString() ?? ($capacityPlan['ready_estimate']->toDateString() ?? \Carbon\Carbon::parse($need->due_date)->toDateString()));
            $minReadyDate = $schedule?->end_date->toDateString() ?? ($capacityPlan['ready_estimate']->toDateString() ?? $initStart);
            $custDue = $need->type === 'custom' && $need->due_date ? \Carbon\Carbon::parse($need->due_date)->startOfDay() : null;
            $exceedsTarget = $custDue && $capacityPlan && $capacityPlan['ready_estimate']->gt($custDue);
        @endphp
        <div class="form-grid">
            {{-- Baris 1: Target produksi & Operator --}}
            <x-field label="Target produksi (pcs)" name="quantity" type="number" :value="$need->remaining" min="1" :max="$need->remaining" :required="true"/>
            <x-field label="Operator penanggung jawab" name="operator_id" :required="true">
                <select id="operator_id" name="operator_id" required>
                    @foreach($operators as $operator)
                        <option value="{{ $operator->id }}" @selected(old('operator_id') == $operator->id)>{{ $operator->name }}</option>
                    @endforeach
                </select>
            </x-field>

            {{-- Baris 2: Rencana mulai (kalender kapasitas) & Estimasi siap otomatis --}}
            @if($schedule)
                <x-field label="Rencana mulai" name="start_date" type="date" :value="$initStart" hint="Mengikuti jadwal disepakati." :readonly="true" :required="true"/>
                <x-field label="Estimasi siap" name="due_date" type="date" :value="$initReady" hint="Mengikuti jadwal disepakati." :readonly="true" :required="true"/>
            @else
                <div class="field">
                    <label for="spk-start-trigger">Rencana mulai <span class="required">*</span></label>
                    <input type="hidden" name="start_date" value="{{ $initStart }}" data-spk-start-input>
                    <input type="hidden" name="material_due_date" value="{{ old('material_due_date', $initStart) }}" data-spk-mat-due>
                    <button type="button" id="spk-start-trigger" class="date-picker-trigger" data-spk-cal-open>
                        <span data-spk-start-label>{{ \App\Support\Format::dateShort(\Carbon\Carbon::parse($initStart), true) }}</span>
                        <x-icon name="calendar"/>
                    </button>
                    @error('start_date')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="due_date">Estimasi siap <span class="required">*</span></label>
                    <input id="due_date" name="due_date" type="date" value="{{ $initReady }}" min="{{ $minReadyDate }}" data-spk-ready-input required>
                    @error('due_date')<small class="field-error">{{ $message }}</small>@enderror
                </div>
            @endif

            {{-- Baris 3: Prioritas & Instruksi QC --}}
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
            <x-field label="Standar mutu / instruksi tambahan QC (opsional)" name="quality_standard" type="text" :value="old('quality_standard', $defaultQualityStandard)"/>
        </div>

        @if(! $schedule && $capacityPlan)
            <div class="cap-plan-box {{ $exceedsTarget ? 'is-warning' : '' }}" data-spk-plan-box>
                <div class="cap-plan-meta">
                    <span>Rencana mulai: <strong data-plan-start>{{ \App\Support\Format::dateShort($capacityPlan['start_date'], true) }}</strong></span>
                    <span>Estimasi siap: <strong data-plan-ready>{{ \App\Support\Format::dateShort($capacityPlan['ready_estimate'], true) }}</strong></span>
                    @if($need->type === 'custom')
                        <span>Durasi minimal Custom: <strong>3 hari kerja</strong></span>
                    @endif
                    @if($custDue)
                        <span>Target pelanggan: <strong>{{ \App\Support\Format::dateShort($custDue, true) }}</strong></span>
                    @endif
                </div>
                <div class="alloc-chips" data-plan-allocations>
                    @foreach($capacityPlan['allocations'] as $alloc)
                        <span class="alloc-chip">{{ \App\Support\Format::dateShort(\Carbon\Carbon::parse($alloc['date'])) }}: {{ number_format($alloc['quantity'], 0, ',', '.') }} pcs</span>
                    @endforeach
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
    </section>

    <section class="form-panel" data-testid="bahan-rekomendasi">
        <div class="form-section-heading">
            <div>
                <div class="need-title-row">
                    <h2>Kebutuhan bahan</h2>
                    @if(! empty($bomSourceLabel))
                        <x-badge :value="$bomSourceLabel" :tone="$bomIsEstimate ? 'yellow' : 'green'"/>
                    @endif
                </div>
                @if($bom && $applicableBomLines->isNotEmpty())
                    <p>Acuan {{ str_replace('BOM ', 'Standar ', $bom->name) }}.@if($bomIsEstimate) Estimasi awal, tinjau sebelum terbit.@endif</p>
                @elseif($manual)
                    <p>Pilih bahan yang diminta ke Gudang.</p>
                @else
                    <p>Standar bahan belum tersedia. Pilih acuan atau isi manual.</p>
                @endif
            </div>
        </div>
        @if(! empty($ambiguousMaterial))
            <div class="inline-note section-gap">
                <strong>Spesifikasi bahan perlu dipastikan:</strong> {{ $specification['material'] ?? '—' }}. Pastikan bahan aktual yang dipilih sesuai kesepakatan pelanggan sebelum menerbitkan SPK.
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
            <div class="inline-note">
                <strong>Periksa spesifikasi acuan</strong>
                <p>Berbeda atau belum tercatat: {{ implode(', ', $differences) }}. Sesuaikan bahan dan jumlah berdasarkan desain pesanan.</p>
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
            @if($rates->isNotEmpty())
                <div class="heading-actions section-gap">
                    <button type="button" class="btn btn-outline" data-use-recommendation>Gunakan rekomendasi</button>
                    <button type="button" class="btn btn-outline" data-adjust-materials>Sesuaikan bahan</button>
                </div>
            @endif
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
    </section>

    <section class="form-panel">
        <div class="form-section-heading spk-stages-heading">
            <div>
                <h2>Tahap produksi dan pemeriksaan</h2>
                <p>{{ count($stagePlan['required_qc']) }} titik QC wajib otomatis aktif sesuai jenis produk.</p>
            </div>
        </div>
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
    </section>

    <section class="form-panel spk-submit-bar">
        <div class="spk-submit-meta">
            @if($need->orderLine)
                <strong>Desain v{{ $need->orderLine->order->version }} · {{ $need->orderLine->order->number }}</strong>
            @endif
            <span class="subtext">Stok bahan berkurang saat diserahkan Gudang.</span>
        </div>
        <div class="spk-submit-actions">
            <a class="btn btn-outline" href="{{ route('production.index') }}">Batal</a>
            <button class="btn btn-primary" data-testid="spk-terbitkan" @disabled($need->remaining < 1)>Terbitkan SPK <x-icon name="arrow"/></button>
        </div>
    </section>
</form>

@if(! $schedule && $calendarGrid)
    <x-dialog id="dialog-spk-calendar" title="Pilih tanggal mulai produksi" class="dialog-wide spk-cal-dialog">
        <div class="spk-cal-wrap" data-spk-cal-modal>
            <div class="week-strip-header">
                <h3 class="spk-cal-month" data-spk-cal-label>{{ $calendarGrid['month_label'] }}</h3>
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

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

    <section class="form-panel">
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
                        <dt>Slot jadwal · {{ $schedule->resource?->name ?? 'Antrean produksi' }}</dt>
                        <dd class="tabular-nums">{{ $schedule->start_date->translatedFormat('d M Y') }} – {{ $schedule->end_date->translatedFormat('d M Y') }}</dd>
                    </div>
                    <div>
                        <dt>Bahan siap</dt>
                        <dd class="tabular-nums">{{ $schedule->material_due_date->translatedFormat('d M Y') }}</dd>
                    </div>
                @endif
            </dl>
        @endif
        <div class="form-grid">
            <x-field label="Target produksi (pcs)" name="quantity" type="number" :value="$need->remaining" min="1" :max="$need->remaining" :required="true"/>
            <x-field label="Operator penanggung jawab" name="operator_id" :required="true">
                <select id="operator_id" name="operator_id" required>
                    @foreach($operators as $operator)
                        <option value="{{ $operator->id }}" @selected(old('operator_id') == $operator->id)>{{ $operator->name }}</option>
                    @endforeach
                </select>
            </x-field>
            <x-field label="Rencana mulai" name="start_date" type="date"
                :value="$schedule?->start_date->toDateString() ?? today()->toDateString()"
                :hint="$schedule ? 'Terkunci mengikuti tanggal mulai slot.' : null"
                :readonly="(bool) $schedule"
                :required="true"/>
            <x-field label="Target selesai" name="due_date" type="date"
                :value="$schedule?->end_date->toDateString() ?? \Carbon\Carbon::parse($need->due_date)->toDateString()"
                :hint="$schedule ? 'Terkunci mengikuti tanggal selesai slot.' : null"
                :readonly="(bool) $schedule"
                :required="true"/>
            <x-field label="Prioritas" name="priority">
                <select name="priority">
                    <option value="normal">Normal</option>
                    <option value="high" @selected(old('priority') === 'high')>Tinggi</option>
                </select>
            </x-field>
            @if(! $schedule && $resources->count() > 1)
                <x-field label="Lini produksi" name="schedule_resource_id" :required="true">
                    <select id="schedule_resource_id" name="schedule_resource_id" required>
                        @foreach($resources as $resource)
                            <option value="{{ $resource->id }}" @selected(old('schedule_resource_id', $resources->first()->id) == $resource->id)>{{ $resource->name }}</option>
                        @endforeach
                    </select>
                </x-field>
            @elseif(! $schedule && $resources->count() === 1)
                <input type="hidden" name="schedule_resource_id" value="{{ $resources->first()->id }}">
            @endif
            @if(! $schedule)
                <input type="hidden" name="material_due_date" value="{{ old('material_due_date', old('start_date', today()->toDateString())) }}">
            @endif
        </div>
        <x-field label="Standar mutu / instruksi QC" name="quality_standard" type="textarea" value="Ukuran sesuai spesifikasi; cetak jelas dan tidak luntur; lipatan rapi; lem kuat; tali terpasang kokoh; tidak sobek atau bernoda." :required="true"/>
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
@endsection

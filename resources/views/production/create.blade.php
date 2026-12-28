@extends('layouts.app')
@section('title','Terbitkan SPK')
@section('content')
<a class="back-link" href="{{ route('production.index') }}"><x-icon name="arrow"/>Kembali ke produksi</a>
<div class="page-heading">
    <div>
        <h1>Terbitkan SPK</h1>
        <p>{{ $need->number }} · {{ $need->item->name }} · {{ ucfirst($need->type) }}</p>
    </div>
    <x-badge :value="$need->remaining.' pcs belum direncanakan'" tone="blue"/>
</div>

@if($schedule)
    <div class="inline-note section-gap">
        <strong>Slot jadwal terkonfirmasi ({{ $schedule->resource?->name ?? 'Antrean produksi' }}):</strong>
        {{ $schedule->start_date->format('d M Y') }} – {{ $schedule->end_date->format('d M Y') }} · Bahan siap {{ $schedule->material_due_date->format('d M Y') }}.
        Tanggal SPK otomatis mengikuti slot ini.
    </div>
@endif

@if($need->type === 'custom')
    @include('production.design-preview', [
        'agreement' => $need->orderLine->order->current_agreement,
        'order' => $need->orderLine->order,
        'specification' => $specification,
        'title' => 'Spesifikasi & pratinjau desain Custom',
    ])
    @if($bomProducts->isNotEmpty())
        <section class="form-panel section-gap">
            <div class="form-section-heading">
                <div>
                    <h2>Acuan BOM produk</h2>
                    @if($need->orderLine->order->referenceProduct)
                        <p>Produk acuan awal Penjualan: {{ $need->orderLine->order->referenceProduct->name }}.</p>
                    @else
                        <p>Pilih produk referensi untuk menghitung kebutuhan bahan standar atau isi manual.</p>
                    @endif
                </div>
            </div>
            <form method="get" action="{{ route('production.create', $need) }}" class="bom-reference">
                <x-field label="Acuan BOM" name="bom_item_id">
                    <select id="bom_item_id" name="bom_item_id" data-select-search="Cari produk acuan">
                        <option value="">Cari kecocokan otomatis</option>
                        @foreach($bomProducts as $product)
                            <option value="{{ $product->id }}" @selected($bom?->id === $product->id)>{{ $product->code }} · {{ $product->name }}</option>
                        @endforeach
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
        <div class="form-grid">
            <x-field label="Target produksi (pcs)" name="quantity" type="number" :value="$need->remaining" min="1" :max="$need->remaining" :required="true"/>
            <x-field label="Operator penanggung jawab" name="operator_id" :required="true">
                <select id="operator_id" name="operator_id" data-select-search="Cari operator" required>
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
            @if(! $schedule && $resources->isNotEmpty())
                <x-field label="Antrean kerja jadwal" name="schedule_resource_id" :required="true">
                    <select id="schedule_resource_id" name="schedule_resource_id" data-select-search="Cari antrean kerja" required>
                        @foreach($resources as $resource)
                            <option value="{{ $resource->id }}" @selected(old('schedule_resource_id', $resources->first()->id) == $resource->id)>{{ $resource->name }}</option>
                        @endforeach
                    </select>
                </x-field>
                <x-field label="Bahan harus siap" name="material_due_date" type="date"
                    :value="old('material_due_date', today()->toDateString())"
                    hint="Otomatis masuk antrean jadwal."
                    :required="true"/>
            @endif
        </div>
        <x-field label="Standar mutu / instruksi QC" name="quality_standard" type="textarea" value="Ukuran sesuai spesifikasi; cetak jelas dan tidak luntur; lipatan rapi; lem kuat; tali terpasang kokoh; tidak sobek atau bernoda." :required="true"/>
    </section>

    <section class="form-panel" data-testid="bahan-rekomendasi">
        <div class="form-section-heading">
            <div>
                <h2>Kebutuhan bahan</h2>
                @if($bom?->bom->isNotEmpty())
                    <p>Acuan {{ $bom->name }} · stok bebas dikurangi komitmen SPK aktif.</p>
                @elseif($manual)
                    <p>Pilih bahan dari master Gudang.</p>
                @else
                    <p>Belum ada BOM cocok. Pilih acuan atau isi manual.</p>
                @endif
            </div>
        </div>
        @if($differences)
            <div class="inline-note">
                <strong>Periksa spesifikasi acuan</strong>
                <p>Berbeda atau belum tercatat: {{ implode(', ', $differences) }}. Sesuaikan bahan dan jumlah berdasarkan desain pesanan.</p>
                <label class="checkbox"><input type="checkbox" name="tinjau_acuan" value="1" required @checked(old('tinjau_acuan'))>Saya sudah meninjau spesifikasi dan kebutuhan bahan.</label>
                @error('tinjau_acuan')<span class="field-error">{{ $message }}</span>@enderror
            </div>
        @endif
        @php($rates = $bom?->bom->keyBy('material_id') ?? collect())
        @php($defaults = $rates->map(fn ($line) => ['item_id' => $line->material_id, 'quantity' => $line->quantityFor((int) old('quantity', $need->remaining)), 'automatic' => true])->values()->all())
        <div data-repeater class="section-gap">
            @if($rates->isNotEmpty())
                <div class="heading-actions section-gap">
                    <button type="button" class="btn btn-outline" data-use-recommendation>Gunakan rekomendasi</button>
                    <button type="button" class="btn btn-outline" data-adjust-materials>Sesuaikan bahan</button>
                </div>
            @endif
            <div class="table-wrap material-plan-wrap">
                <table class="material-plan" role="table" aria-label="Rencana bahan dan stok">
                    <thead role="rowgroup"><tr role="row">
                        <th role="columnheader">Bahan</th><th role="columnheader" class="text-right">Standar per pcs</th>
                        <th role="columnheader">Cadangan</th><th role="columnheader">Kebutuhan</th>
                        <th role="columnheader" class="text-right">Tersedia bebas</th><th role="columnheader" class="text-right">Kurang</th>
                        <th role="columnheader">Status</th><th role="columnheader"><span class="visually-hidden">Aksi</span></th>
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
                <p>3 titik QC wajib otomatis aktif.</p>
            </div>
        </div>
        <div class="spk-stages-grid">
            @foreach(App\Models\Stage::PRODUCTION_STAGES as $name)
                @php($mandatory = in_array($name, App\Models\Stage::QC_CHECKPOINTS, true))
                <label class="spk-stage-chip {{ $mandatory ? 'is-mandatory' : '' }}">
                    <input type="checkbox" name="stages[]" value="{{ $name }}"
                        @checked($mandatory || in_array($name, old('stages', App\Models\Stage::PRODUCTION_STAGES))) @disabled($mandatory)>
                    <span class="spk-stage-name">{{ $name }}</span>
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


@extends('layouts.app')
@section('title','Terbitkan SPK')
@section('content')
<a class="back-link" href="{{ route('production.index') }}"><x-icon name="arrow"/>Kembali ke produksi</a><div class="page-heading"><div><h1>Terbitkan SPK</h1><p>{{ $need->number }} · {{ $need->item->name }} · {{ ucfirst($need->type) }}</p></div><x-badge :value="$need->remaining.' pcs belum direncanakan'"/></div>
@if($schedule)<div class="inline-note section-gap">Jadwal dikonfirmasi {{ $schedule->start_date->format('d M Y') }}–{{ $schedule->end_date->format('d M Y') }}. Bahan siap {{ $schedule->material_due_date->format('d M Y') }}. Tanggal SPK mengikuti slot ini.</div>@endif
@if($scheduleRisk)
    <div class="alert alert-warning section-gap">Bila kebutuhan bahan disetujui hari ini, bahan diperkirakan siap {{ $scheduleRisk['materials']->format('d/m/Y') }}. Usulan berikutnya {{ $scheduleRisk['start']->format('d/m/Y') }}–{{ $scheduleRisk['end']->format('d/m/Y') }}. Koordinasikan dampaknya dengan Penjualan.</div>
@endif
<p class="subtext">Target sumber {{ $need->quantity }} pcs · Sudah direncanakan {{ $need->quantity - $need->remaining }} pcs · Sisa {{ $need->remaining }} pcs</p>
@if($need->type === 'custom')
<section class="form-panel section-gap">
    <div class="form-section-heading"><div><h2>Spesifikasi pesanan</h2>
        @if($need->orderLine->order->referenceProduct)<p>Acuan dari Penjualan {{ $need->orderLine->order->referenceProduct->name }}.</p>@endif
    </div></div>
    <dl class="spec-grid">
        @foreach(App\Support\MaterialRecommendation::FIELDS as $key=>[$label])
            <div><dt>{{ $label }}</dt><dd>{{ $specification[$key] ?? '—' }}</dd></div>
        @endforeach
    </dl>
    @if($bomProducts->isNotEmpty())
        <form method="get" action="{{ route('production.create',$need) }}" class="bom-reference section-gap">
            <x-field label="Acuan BOM" name="bom_item_id">
                <select id="bom_item_id" name="bom_item_id" data-select-search="Cari produk acuan">
                    <option value="">Cari kecocokan otomatis</option>
                    @foreach($bomProducts as $product)
                        <option value="{{ $product->id }}" @selected($bom?->id === $product->id)>{{ $product->code }} · {{ $product->name }}</option>
                    @endforeach
                </select>
            </x-field>
            <button class="btn btn-outline">Tampilkan acuan</button>
            <a class="btn btn-outline" href="{{ route('production.create',[$need,'mode'=>'manual']) }}">Isi manual</a>
        </form>
    @endif
</section>
@endif
<form method="post" action="{{ route('production.store',$need) }}" class="form-stack section-gap" data-work-plan
    data-confirm="Terbitkan SPK dan kirim kebutuhan bahan ke Gudang?">
    <x-token/>
    @if($bom)
        <input type="hidden" name="bom_item_id" value="{{ $bom->id }}">
        <input type="hidden" name="bom_revision" value="{{ App\Support\MaterialRecommendation::fingerprint($bom) }}">
    @endif
    @if($need->orderLine)<input type="hidden" name="versi_desain" value="{{ $need->orderLine->order->version }}">@endif
<section class="form-panel"><div class="form-section-heading"><div><h2>Rencana kerja</h2></div></div><div class="form-grid"><x-field label="Target produksi (pcs)" name="quantity" type="number" :value="min($draft['quantity'] ?? $need->remaining, $need->remaining)" min="1" :max="$need->remaining" :required="true"/><x-field label="Operator penanggung jawab" name="operator_id" :required="true"><select id="operator_id" name="operator_id" required>
@foreach($operators as $operator)<option value="{{ $operator->id }}"
@selected(old('operator_id')==$operator->id)>{{ $operator->name }}</option>
@endforeach</select></x-field>@if($schedule)
        <div><strong>Mulai fisik</strong><p>{{ $schedule->start_date->format('d/m/Y') }}</p></div>
        <div><strong>Target selesai</strong><p>{{ $schedule->end_date->format('d/m/Y') }}</p></div>
    @else
        <x-field label="Rencana mulai" name="start_date" type="date" :value="$schedule?->start_date->toDateString() ?? today()->toDateString()" :required="true"/><x-field label="Target selesai" name="due_date" type="date" :value="$schedule?->end_date->toDateString() ?? \Carbon\Carbon::parse($need->due_date)->toDateString()" :required="true"/>
    @endif
    <x-field label="Prioritas" name="priority"><select name="priority"><option value="normal">Normal</option><option value="high"
@selected(old('priority')==='high')>Tinggi</option></select></x-field></div><x-field label="Standar mutu / instruksi QC" name="quality_standard" type="textarea" value="Ukuran sesuai spesifikasi; cetak jelas dan tidak luntur; lipatan rapi; lem kuat; tali terpasang kokoh; tidak sobek atau bernoda." :required="true"/></section>

<section class="form-panel" data-testid="bahan-rekomendasi">
    <div class="form-section-heading"><div><h2>Kebutuhan bahan</h2>
        @if($bom?->bom->isNotEmpty())
            <p>Acuan {{ $bom->name }}. Jumlah dihitung dari target, pemakaian per pcs, dan cadangan. Stok tersedia sudah dikurangi kebutuhan SPK aktif yang belum diserahkan.</p>
        @elseif($manual)
            <p>Pilih bahan dari master Gudang dan masukkan total kebutuhan.</p>
        @else
            <p>Standar belum ada untuk kombinasi lengkap. Tinjau acuan yang tersedia atau catat dasar perhitungan bahan awal.</p>
            @if($mappedRates->isNotEmpty())<p>Rekomendasi awal memakai komponen Gudang yang terpetakan. Periksa kelengkapan bahan dan isi dasar penetapan.</p>@endif
        @endif
    </div></div>
    @if(!$bom && !$manual && $closestBoms->isNotEmpty())
        <ul class="subtext">
            @foreach($closestBoms as $candidate)
                <li><a class="btn-link" href="{{ route('production.create', [$need, 'bom_item_id' => $candidate->id]) }}">{{ $candidate->name }}</a>
                    · {{ implode(', ', App\Support\MaterialRecommendation::differences($specification, $candidate->spesifikasi_bom)) ?: 'Tinjau acuan yang cocok' }}</li>
            @endforeach
        </ul>
    @endif
    @if($differences)
        <div class="inline-note">
            <strong>Periksa spesifikasi acuan</strong>
            <p>Berbeda atau belum tercatat: {{ implode(', ', $differences) }}. Sesuaikan bahan dan jumlah berdasarkan desain pesanan.</p>
            <label class="checkbox"><input type="checkbox" name="tinjau_acuan" value="1" required @checked(old('tinjau_acuan'))>Saya sudah meninjau spesifikasi dan kebutuhan bahan.</label>
            @error('tinjau_acuan')<span class="field-error">{{ $message }}</span>@enderror
        </div>
    @endif
    @php($rates = $bom?->bom->keyBy('material_id') ?? $mappedRates)
    @php($defaults = $rates->map(fn($line)=>['item_id'=>$line->material_id, 'quantity'=>$line->quantityFor((int) old('quantity',$draft['quantity'] ?? $need->remaining)), 'automatic'=>true])->values()->all())
    <div data-repeater class="section-gap">
        <button type="button" class="btn btn-outline btn-sm" data-refresh-material-stock="{{ route('production.material-stock') }}">Perbarui stok</button>
        <p class="subtext" data-material-stock-message role="status"></p>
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
                    <th role="columnheader" class="text-right">Tersedia</th><th role="columnheader" class="text-right">Kurang</th>
                    <th role="columnheader">Status</th><th role="columnheader"><span class="visually-hidden">Aksi</span></th>
                </tr></thead>
                <tbody role="rowgroup" data-lines>
                    @foreach(old('materials',$draft['materials'] ?? ($defaults ?: [[]])) as $i=>$row)
                        @include('production.material-plan-row')
                    @endforeach
                </tbody>
            </table>
        </div>
        <button type="button" class="add-row" data-add-line><x-icon name="plus"/>Tambah bahan</button>
        <template>@include('production.material-plan-row',['i'=>0,'row'=>[]])</template>
    </div>
    <x-field label="Dasar perhitungan atau alasan penyesuaian" name="adjustment_reason" type="textarea" :value="$draft['adjustment_reason'] ?? null" maxlength="2000" hint="Isi jika standar belum tersedia atau jumlah awal berbeda dari rekomendasi."/>
</section>
<section class="form-panel">
    <div class="form-section-heading"><div><h2>Tahap produksi dan pemeriksaan</h2><p>Pilih tahap opsional yang diperlukan.</p></div></div>
    @foreach(array_diff(App\Models\Stage::PRODUCTION_STAGES, App\Models\Stage::QC_CHECKPOINTS) as $name)
        <label class="checkbox"><input type="checkbox" name="stages[]" value="{{ $name }}" @checked(in_array($name, old('stages', App\Models\Stage::PRODUCTION_STAGES)))>{{ $name }} · Opsional</label>
    @endforeach
    <ol>
        @foreach(App\Models\Stage::QC_CHECKPOINTS as $name)
            <li><input type="hidden" name="stages[]" value="{{ $name }}">{{ $name }} · <strong>QC wajib</strong></li>
        @endforeach
    </ol>
</section>
<section class="form-panel">
    @if($need->orderLine)
        <p>Desain versi {{ $need->orderLine->order->version }} · <a class="document-link" href="{{ route('orders.show',$need->orderLine->order) }}">{{ $need->orderLine->order->number }}</a></p>
    @endif
    <p class="muted">Gudang menerima daftar bahan setelah SPK terbit. Stok bergerak ketika Gudang mencatat penyerahan fisik.</p>
    <div class="form-actions">
        <a class="btn btn-outline" href="{{ route('production.index') }}">Batal</a>
        <button type="submit" name="intent" value="save-draft" formnovalidate class="btn btn-outline" data-save-draft>Simpan draf bahan</button>
        <button class="btn btn-primary" data-testid="spk-terbitkan" @disabled($need->remaining < 1)>Terbitkan SPK <x-icon name="arrow"/></button>
    </div>
</section>
</form>
@endsection

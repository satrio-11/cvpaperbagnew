
@extends('layouts.app')
@section('title','Terbitkan SPK')
@section('content')
<a class="back-link" href="{{ route('production.index') }}"><x-icon name="arrow"/>Kembali ke produksi</a><div class="page-heading"><div><h1>Terbitkan SPK</h1><p>{{ $need->number }} · {{ $need->item->name }} · {{ ucfirst($need->type) }}</p></div><x-badge :value="$need->remaining.' pcs belum direncanakan'"/></div>
@if($need->type === 'custom' && $bomProducts->isNotEmpty())
<form method="get" action="{{ route('production.create',$need) }}" class="panel-body form-panel bom-reference">
    <x-field label="Acuan BOM produk standar (opsional)" name="bom_item_id">
        <select id="bom_item_id" name="bom_item_id"><option value="">Susun kebutuhan khusus</option>
            @foreach($bomProducts as $product)<option value="{{ $product->id }}" @selected($bom?->id === $product->id)>{{ $product->code }} · {{ $product->name }}</option>@endforeach
        </select>
    </x-field>
    <button class="btn btn-outline">Terapkan acuan</button>
</form>
@endif
<form method="post" action="{{ route('production.store',$need) }}" data-work-plan data-confirm="Terbitkan SPK dan kirim kebutuhan bahan ke Gudang?"><x-token/>
@if($bom)<input type="hidden" name="bom_item_id" value="{{ $bom->id }}">@endif
<div class="form-layout"><div class="form-stack"><section class="form-panel"><div class="form-section-heading"><div><h2>Rencana kerja</h2></div></div><div class="form-grid"><x-field label="Target produksi (pcs)" name="quantity" type="number" :value="$need->remaining" min="1" :max="$need->remaining" :required="true"/><x-field label="Operator penanggung jawab" name="operator_id" :required="true"><select id="operator_id" name="operator_id" required>
@foreach($operators as $operator)<option value="{{ $operator->id }}" 
@selected(old('operator_id')==$operator->id)>{{ $operator->name }}</option>
@endforeach</select></x-field><x-field label="Rencana mulai" name="start_date" type="date" :value="today()->toDateString()" :required="true"/><x-field label="Target selesai" name="due_date" type="date" :value="\Carbon\Carbon::parse($need->due_date)->toDateString()" :required="true"/><x-field label="Prioritas" name="priority"><select name="priority"><option value="normal">Normal</option><option value="high" 
@selected(old('priority')==='high')>Tinggi</option></select></x-field></div><x-field label="Standar mutu / instruksi QC" name="quality_standard" type="textarea" value="Ukuran sesuai spesifikasi; cetak jelas dan tidak luntur; lipatan rapi; lem kuat; tali terpasang kokoh; tidak sobek atau bernoda." :required="true"/></section>
<section class="form-panel"><div class="form-section-heading"><div><h2>Kebutuhan bahan</h2><p>{{ $bom?->bom->isNotEmpty() ? 'Acuan '.$bom->name.' menghitung jumlah dari standar per unit × target. Tinjau dan sesuaikan jumlah sebelum menerbitkan SPK.' : 'Susun jumlah total bahan dari spesifikasi pekerjaan.' }}</p></div></div><div data-repeater><div data-lines>
@php($rates = $bom?->bom->pluck('per_unit','material_id') ?? collect())
@php($defaults = $bom?->bom->map(fn($line)=>['item_id'=>$line->material_id,'quantity'=>$line->quantityFor($need->remaining)])->all() ?: [['item_id'=>null,'quantity'=>null]])
@foreach(old('materials',$defaults) as $i=>$row)<div class="line-row bom-row" data-line @if(! old('materials') && $rates->has($row['item_id'])) data-bom-rate="{{ $rates->get($row['item_id']) }}" @endif>
<x-field label="Bahan baku" name="materials[{{ $i }}][item_id]"><select id="materials[{{ $i }}][item_id]" name="materials[{{ $i }}][item_id]" required><option value="">Pilih bahan</option>
@foreach($materials as $m)<option value="{{ $m->id }}" 
@selected(($row['item_id'] ?? null)==$m->id)>{{ $m->name }} ({{ $m->unit }}) · stok {{ App\Support\Format::qty($m->available) }}</option>
@endforeach</select></x-field><x-field label="Total kebutuhan" name="materials[{{ $i }}][quantity]" type="number" :value="$row['quantity'] ?? null" min="0.001" step="0.001" :required="true"/><button type="button" class="icon-button" data-remove-line aria-label="Hapus bahan"><x-icon name="close"/></button></div>
@endforeach</div><button type="button" class="add-row" data-add-line><x-icon name="plus"/>Tambah bahan</button><template><div class="line-row bom-row" data-line><x-field label="Bahan baku" name="materials[0][item_id]"><select id="materials[0][item_id]" name="materials[0][item_id]" required><option value="">Pilih bahan</option>
@foreach($materials as $m)<option value="{{ $m->id }}">{{ $m->name }} ({{ $m->unit }})</option>
@endforeach</select></x-field><x-field label="Total kebutuhan" name="materials[0][quantity]" type="number" min="0.001" step="0.001" :required="true"/><button type="button" class="icon-button" data-remove-line aria-label="Hapus bahan"><x-icon name="close"/></button></div></template></div></section>
<section class="form-panel"><div class="form-section-heading"><div><h2>Tahap produksi dan pemeriksaan</h2><p>Centang tahap yang berlaku. Tahap terakhir menjadi QC final.</p></div></div>
@foreach(['Potong & persiapan','Cetak','Lipat & rekat','Pasang tali','Pra-packing & QC final'] as $name)<label class="checkbox"><input type="checkbox" name="stages[]" value="{{ $name }}" 
@checked(in_array($name,old('stages',['Potong & persiapan','Cetak','Lipat & rekat','Pasang tali','Pra-packing & QC final'])))>{{ $name }}</label>
@endforeach</section></div><aside class="form-panel summary-card"><span class="eyebrow muted">SUMBER PRODUKSI</span><h2 class="section-gap">{{ $need->item->name }}</h2><div class="summary-row"><span>Kebutuhan</span><strong>{{ $need->number }}</strong></div><div class="summary-row"><span>Sisa rencana</span><strong>{{ $need->remaining }} pcs</strong></div>
@if($need->orderLine)<a class="btn-link" href="{{ route('orders.show',$need->orderLine->order) }}">{{ $need->orderLine->order->number }} <x-icon name="link"/></a><p class="inline-note section-gap">Kesepakatan desain versi {{ $need->orderLine->order->version }} dikunci pada SPK ini.</p>
@else<p class="inline-note">Hasil Restock yang diterima Gudang masuk stok Ready Stock. Tidak memerlukan pelanggan.</p>
@endif<div class="summary-hint">Penerbitan SPK belum mengurangi stok. Gudang mengonfirmasi penyerahan bahan sebelum operator memulai.</div><button class="btn btn-primary btn-block">Terbitkan SPK <x-icon name="arrow"/></button></aside></div></form>
@endsection

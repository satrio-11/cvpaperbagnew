
@extends('layouts.app')
@section('title','Produksi')
@section('content')
@include('production.revisions')
<div class="page-heading"><div><h1>Produksi & pekerjaan</h1><p>Rencanakan kebutuhan, kerjakan tahap, dan jaga mutu hasil.</p></div>
@can('quality.manage')<a class="btn btn-primary" href="{{ route('quality.index') }}"><x-icon name="check"/>Buka antrean QC</a>
@endcan</div>
@can('production.manage')<section class="panel" id="needs" style="margin-bottom:24px"><div class="panel-header"><div><h2>Kebutuhan belum direncanakan</h2><p>SPK = Surat Perintah Kerja. Terbitkan dari pesanan Custom atau permintaan Restock.</p></div><span class="count-pill">{{ $needs->count() }}</span></div><div class="table-wrap"><table><thead><tr><th>Sumber kebutuhan</th><th>Produk</th><th>Jenis</th><th>Sisa rencana</th><th>Target</th><th></th></tr></thead><tbody>
@forelse($needs as $need)<tr><td><strong>{{ $need->number }}</strong>
@if($need->orderLine)<a class="subtext document-link" href="{{ route('orders.show',$need->orderLine->order_id) }}">{{ $need->orderLine->order->number }}</a>
@endif</td><td>{{ $need->item->name }}</td><td><x-badge :value="$need->type==='custom' ? 'Custom' : 'Restock'"/></td><td><strong>{{ $need->remaining }} pcs</strong></td><td>{{ \Carbon\Carbon::parse($need->due_date)->format('d/m/Y') }}</td><td><a class="btn btn-primary btn-sm" href="{{ route('production.create',$need) }}"><x-icon name="plus"/>Terbitkan SPK</a></td></tr>
@empty<tr><td colspan="6"><x-empty title="Semua kebutuhan sudah direncanakan" description="Pesanan Custom yang sah dan Restock dari Gudang muncul otomatis di sini." icon="check"/></td></tr>
@endforelse</tbody></table></div></section>
@endcan
<section class="panel filter-panel" id="spk">
<div class="panel-header"><h2>Daftar SPK</h2></div>
<x-filter-bar :action="route('production.index')" :reset="request()->anyFilled(['q','status']) ? route('production.index') : null" :count="$works->total().' SPK'" label="Filter SPK">
<x-search-input label="Cari nomor SPK" :value="request('q')"/>
<select name="status" aria-label="Status SPK"><option value="">Semua status</option><option value="open"
@selected(request('status')==='open')>Pekerjaan aktif</option><option value="closed"
@selected(request('status')==='closed')>Selesai</option></select>
</x-filter-bar>
</section>
<div class="work-list">
@forelse($works as $work)<article class="work-card"><div class="work-card-top"><div><a class="document-link" href="{{ route('production.show',['work'=>$work,'list'=>request()->only(['q','status','page'])]) }}">{{ $work->number }}</a><h3>{{ $work->productionRequest->item->name }}</h3></div><x-badge :value="$work->label"/></div><div class="work-meta"><span>Jenis<strong>{{ ucfirst($work->productionRequest->type) }}</strong></span><span>Operator<strong>{{ $work->operator->name }}</strong></span><span>Target<strong>{{ $work->quantity }} pcs</strong></span><span>Tenggat<strong>{{ $work->due_date->translatedFormat('d M Y') }}</strong></span></div><div class="progress-track"><div class="progress-fill {{ $work->received >= $work->quantity ? 'complete' : '' }}" style="width:{{ min(100,$work->received/$work->quantity*100) }}%"></div></div><div class="work-card-bottom"><span>{{ $work->final_passed }} lolos QC final · {{ $work->received }} diterima Gudang</span><a class="btn-link" href="{{ route('production.show',['work'=>$work,'list'=>request()->only(['q','status','page'])]) }}">Buka pekerjaan <x-icon name="arrow"/></a></div></article>
@empty<section class="panel"><x-empty title="Belum ada SPK" description="Kepala Produksi dapat menerbitkan SPK dari kebutuhan Custom atau Restock." icon="factory"/></section>
@endforelse</div>{{ $works->links() }}
@endsection

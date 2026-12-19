
@extends('layouts.app')
@section('title','Detail SPK')
@section('content')
<a class="back-link" href="{{ auth()->user()->can('warehouse.execute') ? route('warehouse.tasks') : route('production.index') }}"><x-icon name="arrow"/>Kembali ke pekerjaan</a><div class="page-heading"><div><div class="detail-title"><h1>{{ $work->number }}</h1><x-badge :value="$work->label"/></div><p>{{ $work->productionRequest->item->name }} · {{ ucfirst($work->productionRequest->type) }}</p></div>
@can('production.print')
<a class="btn btn-outline" href="{{ route('documents.show',['work',$work->id]) }}" target="_blank"><x-icon name="print"/>Cetak SPK</a>
@endcan
</div>
<div class="detail-layout"><div class="detail-stack"><section class="form-panel"><dl class="detail-overview"><div><dt>Target</dt><dd>{{ $work->quantity }} pcs</dd></div><div><dt>Lolos final</dt><dd>{{ $work->final_passed }} pcs</dd></div><div><dt>Diterima Gudang</dt><dd>{{ $work->received }} pcs</dd></div><div><dt>Operator</dt><dd>{{ $work->operator->name }}</dd></div><div><dt>Tenggat</dt><dd>{{ $work->due_date->translatedFormat('d M Y') }}</dd></div></dl><div class="progress-track section-gap"><div class="progress-fill" style="width:{{ min(100,$work->received/$work->quantity*100) }}%"></div></div>
@if($order = $work->productionRequest->orderLine?->order)
    @can('order.read', $order)
        <a class="btn-link section-gap" href="{{ route('orders.show', $order) }}"><x-icon name="link"/>{{ $order->number }}</a>
    @else
        <p class="subtext">Pesanan sumber {{ $order->number }}</p>
    @endcan
@endif 
@can('production.view')
@if($work->agreement)<a class="btn-link section-gap" style="margin-left:15px" href="{{ route('attachments.show',['design',$work->agreement_id]) }}"><x-icon name="download"/>Desain terkunci v{{ $work->agreement->version }}</a><dl class="spec-grid section-gap">
@foreach($work->agreement->snapshot['specification'] ?? [] as $key=>$value)<div><dt>{{ ['material'=>'Bahan','dimensions'=>'Ukuran','grammage'=>'Gramatur','print'=>'Cetakan','handle'=>'Tali','finishing'=>'Finishing'][$key] ?? $key }}</dt><dd>{{ $value }}</dd></div>
@endforeach</dl>
@endif<div class="inline-note section-gap"><strong>Standar mutu:</strong> {{ $work->quality_standard }}</div>
@endcan
</section>
@unless(auth()->user()->can('quality.manage'))
<section class="panel"><div class="panel-header"><div><h2>Bahan & realisasi</h2><p>Keluar = terpakai + waste + kembali setelah pekerjaan selesai.</p></div></div><div class="table-wrap"><table><thead><tr><th>Bahan</th><th>Kebutuhan</th><th>Diserahkan</th><th>Terpakai</th><th>Waste</th><th>Kembali</th></tr></thead><tbody>
@foreach($work->materials as $m)<tr><td>
@can('warehouse.view')
<a class="document-link" href="{{ route('inventory.show',$m->item) }}">{{ $m->item->name }}</a>
@else
<strong>{{ $m->item->name }}</strong>
@endcan
@unless(auth()->user()->can('quality.manage'))
<span class="subtext">Tersedia {{ App\Support\Format::qty($m->item->available) }} {{ $m->item->unit }}</span>
@endunless
</td><td>{{ App\Support\Format::qty($m->quantity) }}</td><td>{{ App\Support\Format::qty($m->issued) }}</td><td>{{ App\Support\Format::qty($m->consumed) }}</td><td>{{ App\Support\Format::qty($m->waste) }}</td><td>{{ App\Support\Format::qty($m->returned) }}</td></tr>
@endforeach</tbody></table></div><div class="panel-body">
@if($work->status!=='closed')
@foreach($work->materials as $m)
@can('warehouse.execute')<details class="accordion section-gap"><summary>{{ $m->item->name }} · Serahkan / terima sisa</summary><div class="accordion-content">
@if($m->issued < $m->quantity)<form method="post" action="{{ route('warehouse.material',[$m,'issue']) }}" class="compact-form" data-confirm="Konfirmasi bahan fisik diserahkan ke produksi?"><x-token/><x-field label="Jumlah diserahkan ({{ $m->item->unit }})" name="quantity" type="number" step="0.001" min="0.001" :value="$m->quantity - $m->issued" :required="true"/><button class="btn btn-primary">Serahkan bahan</button></form>
@endif<form method="post" action="{{ route('warehouse.material',[$m,'return']) }}" class="compact-form section-gap" data-confirm="Konfirmasi sisa bahan telah diterima dan layak kembali ke stok?"><x-token/><x-field label="Sisa diterima ({{ $m->item->unit }})" name="quantity" type="number" step="0.001" min="0.001" :required="true"/><x-field label="Hasil pemeriksaan & catatan" name="notes" :required="true"/><button class="btn btn-outline full-width">Terima sisa bahan</button></form></div></details>
@endcan 
@can('production.operate')<details class="accordion section-gap"><summary>{{ $m->item->name }} · Catat pemakaian aktual</summary><form method="post" action="{{ route('materials.reconcile',$m) }}" class="accordion-content compact-form"><x-token/><x-field label="Total terpakai ({{ $m->item->unit }})" name="consumed" type="number" step="0.001" min="0" :value="$m->consumed" :required="true"/><x-field label="Total rusak / waste" name="waste" type="number" step="0.001" min="0" :value="$m->waste" :required="true"/><button class="btn btn-primary full-width">Simpan realisasi kumulatif</button></form></details>
@endcan
@endforeach
@endif</div></section>
@endunless
@can('production.view')
<section class="form-panel"><div class="form-section-heading"><span class="stat-icon tone-purple"><x-icon name="factory"/></span><div><h2>Tahap produksi & QC</h2><p>Jumlah diteruskan berasal dari hasil lolos tahap sebelumnya.</p></div></div>
@foreach($work->stages as $stage)<article class="stage-card"><div class="stage-heading"><h3><span>{{ $stage->position }}</span>{{ $stage->name }}</h3>
@if($stage->is_final)<span class="tag">QC FINAL</span>
@endif</div><div class="stage-counts"><span><strong>{{ $stage->passed }}</strong>lolos</span><span><strong>{{ $stage->pending }}</strong>menunggu QC</span><span><strong>{{ $stage->rework }}</strong>perlu perbaikan</span><span><strong>{{ $stage->submissions->sum('scrapped') }}</strong>rusak permanen</span></div><div class="stage-body">
@if($stage->obstacle)<p class="inline-note">Hambatan: {{ $stage->obstacle }}</p>
@endif
@if($work->status!=='closed')
@can('production.operate')<details class="accordion" style="margin-top:10px"><summary>{{ $stage->started_at ? 'Catat hambatan' : 'Mulai tahap ini' }}</summary><form method="post" action="{{ route('stages.action',[$stage,'start']) }}" class="accordion-content"><x-token/><x-field label="Hambatan / catatan (opsional)" name="obstacle" :value="$stage->obstacle"/><button class="btn btn-primary btn-sm" style="margin-top:15px">{{ $stage->started_at ? 'Simpan hambatan' : 'Mulai pekerjaan' }}</button></form></details>
@if($stage->started_at)<details class="accordion" style="margin-top:10px"><summary>Ajukan hasil / QC ulang</summary><form method="post" action="{{ route('stages.action',[$stage,'submit']) }}" class="accordion-content compact-form"><x-token/><x-field label="Sumber hasil" name="parent_id"><select name="parent_id"><option value="">Hasil baru tahap ini</option>
@foreach($stage->submissions as $submission)
@if($submission->failed - $submission->scrapped - $submission->scrap_proposed - $submission->reworks->sum('quantity') > 0)<option value="{{ $submission->id }}">Perbaikan hasil #{{ $submission->id }} ({{ $submission->failed - $submission->scrapped - $submission->scrap_proposed - $submission->reworks->sum('quantity') }} pcs)</option>
@endif
@endforeach</select></x-field><x-field label="Jumlah (pcs)" name="quantity" type="number" min="1" :required="true"/><div class="full-width"><x-field label="Catatan pekerjaan / tindakan perbaikan" name="notes" :required="true"/></div><button class="btn btn-primary full-width">Ajukan ke Staf QC</button></form></details>
@endif
@endcan 
@endif
@foreach($stage->submissions as $submission)<details class="accordion" style="margin-top:12px"><summary>#{{ $submission->id }} · {{ $submission->parent_id ? 'QC ulang' : 'Pengajuan' }} {{ $submission->quantity }} pcs · {{ $submission->reviewed }} diperiksa</summary><div class="accordion-content"><p class="inline-note">{{ $submission->notes }}<br>Lolos {{ $submission->passed }} · Gagal {{ $submission->failed }} · Rusak permanen {{ $submission->scrapped }}</p>
@foreach($submission->inspections as $inspection)<p class="subtext">{{ $inspection->created_at->format('d/m H:i') }} · Lolos {{ $inspection->passed }} / gagal {{ $inspection->failed }} · {{ $inspection->defect }} {{ $inspection->notes }}</p>
@endforeach
@if($work->status!=='closed')
@can('quality.manage')
@if($submission->reviewed < $submission->quantity)<div class="section-gap">
@include('production.quality-form')</div>
@endif 
@if($submission->failed - $submission->scrapped - $submission->scrap_proposed - $submission->reworks->sum('quantity') > 0)<form method="post" class="compact-form section-gap" action="{{ route('quality.action',[$submission,'propose']) }}"><x-token/><x-field label="Usulan rusak permanen (pcs)" name="quantity" type="number" min="1" :required="true"/><x-field label="Alasan tidak dapat diperbaiki" name="reason" :required="true"/><button class="btn btn-danger full-width">Usulkan rusak permanen</button></form>
@endif
@endcan 
@can('production.manage')
@if($submission->scrap_proposed>0)<form method="post" class="section-gap" action="{{ route('quality.action',[$submission,'decide']) }}" data-confirm="Tetapkan keputusan rusak permanen ini?"><x-token/><p class="inline-note">{{ $submission->scrap_proposed }} pcs diusulkan rusak permanen.</p><x-field label="Alasan keputusan" name="reason" :required="true"/><div class="heading-actions"><button class="btn btn-danger btn-sm" name="decision" value="accept">Tetapkan rusak</button><button class="btn btn-outline btn-sm" name="decision" value="reject">Kembalikan ke rework</button></div></form>
@endif
@endcan
@endif
</div></details>
@endforeach</div></article>
@endforeach</section>
<section class="panel"><div class="panel-header"><h2>Jejak produksi</h2></div><div class="panel-body"><x-timeline :events="$events"/></div></section>
@endcan
</div>
<aside class="detail-stack"><section class="action-panel"><span class="eyebrow">STATUS PEKERJAAN</span><h3>{{ $work->label }}</h3><p>{{ $work->quantity-$work->received }} pcs dari target belum diterima Gudang. Hasil baik hanya menambah stok setelah diterima fisik.</p><div class="summary-row"><span>Sumber</span><strong>{{ $work->productionRequest->number }}</strong></div><div class="summary-row"><span>Prioritas</span><strong>{{ $work->priority==='high' ? 'Tinggi' : 'Normal' }}</strong></div></section>
@if($work->status!=='closed')
@can('warehouse.execute')<details class="accordion" open><summary>Terima hasil produksi</summary><form method="post" class="accordion-content" action="{{ route('warehouse.output',$work) }}" data-confirm="Konfirmasi penerimaan fisik hasil yang lolos QC final? Stok akan bertambah."><x-token/><p class="inline-note" style="margin-bottom:16px">Sisa lolos final: {{ $work->final_passed-$work->received }} pcs.</p><x-field label="Jumlah diterima (pcs)" name="quantity" type="number" min="1" :max="max(1,$work->final_passed-$work->received)" :required="true"/><x-field label="Hasil pemeriksaan fisik / selisih" name="notes" type="textarea" :required="true"/><button class="btn btn-primary btn-block">Konfirmasi penerimaan</button></form></details>
@endcan
@can('production.manage')<details class="accordion"><summary>Tutup SPK</summary><form method="post" class="accordion-content" action="{{ route('production.close',$work) }}" data-confirm="Tutup SPK setelah QC, penerimaan, dan rekonsiliasi bahan selesai?"><x-token/><p class="inline-note" style="margin-bottom:16px">QC dan bahan harus tuntas. Hasil kurang target tetap menjadi kebutuhan yang belum terpenuhi.</p><x-field label="Catatan penyelesaian / alasan kurang target" name="reason" type="textarea" :required="true"/><button class="btn btn-primary btn-block">Tutup SPK</button></form></details>
@endcan 
@else<section class="form-panel"><h3>Catatan penutupan</h3><p class="muted section-gap"><small>{{ $work->closing_reason }}</small></p></section>
@endif
</aside></div>
@endsection

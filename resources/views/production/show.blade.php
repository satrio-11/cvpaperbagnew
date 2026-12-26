
@extends('layouts.app')
@section('title','Detail SPK')
@section('content')
<a class="back-link" href="{{ auth()->user()->can('warehouse.execute') ? route('warehouse.tasks') : route('production.index',Illuminate\Support\Arr::only((array) request('list'),['q','status','page'])) }}"><x-icon name="arrow"/>Kembali ke pekerjaan</a><div class="page-heading"><div><div class="detail-title"><h1>{{ $work->number }}</h1><x-badge :value="$work->label"/></div><p>{{ $work->productionRequest->item->name }} · {{ ucfirst($work->productionRequest->type) }}</p></div>
@can('production.print')
<a class="btn btn-outline" href="{{ route('documents.show',['work',$work->id]) }}" target="_blank"><x-icon name="print"/>Cetak SPK</a>
@endcan
</div>
@php($matDone = $work->hasInitialMaterials() && $work->hasConfirmedMaterials())
<div class="spk-stepper" aria-label="Progres SPK">
    <div class="spk-step done"><small>1. SPK Terbit</small><strong>{{ $work->start_date->format('d/m') }} – {{ $work->due_date->format('d/m') }}</strong></div>
    <div class="spk-step {{ $matDone ? 'done' : 'active' }}"><small>2. Bahan &amp; Serah Terima</small><strong>{{ $matDone ? 'Siap / diterima' : 'Menunggu bahan' }}</strong></div>
    <div class="spk-step {{ $work->status === 'running' || $work->final_passed > 0 ? ($work->final_passed >= $work->quantity ? 'done' : 'active') : '' }}"><small>3. Tahap &amp; Log Harian</small><strong>{{ $dailyLogs->sum('output_quantity') }} pcs log</strong></div>
    <div class="spk-step {{ $work->final_passed >= $work->quantity ? 'done' : ($work->final_passed > 0 ? 'active' : '') }}"><small>4. QC Final</small><strong>{{ $work->final_passed }} / {{ $work->quantity }} pcs</strong></div>
    <div class="spk-step {{ $work->status === 'closed' ? 'done' : ($work->received > 0 ? 'active' : '') }}"><small>5. Terima Gudang &amp; Tutup</small><strong>{{ $work->received }} pcs diterima</strong></div>
</div>
<nav class="jump-tabs" aria-label="Navigasi bagian SPK">
    <a class="jump-pill" href="#ringkasan-spk">Jadwal &amp; Spesifikasi</a>
    @unless(auth()->user()->can('quality.manage'))
        <a class="jump-pill" href="#realisasi-bahan">Bahan &amp; Transfer</a>
    @endunless
    @can('production.view')
        <a class="jump-pill" href="#tahap-produksi">Progres Harian &amp; Tahap QC</a>
    @endcan
    <a class="jump-pill" href="#penyelesaian-spk">Penyelesaian</a>
</nav>
<div class="detail-layout production-detail"><div class="detail-stack"><section class="form-panel" id="ringkasan-spk"><dl class="detail-overview"><div><dt>Target</dt><dd>{{ $work->quantity }} pcs</dd></div><div><dt>Lolos final</dt><dd>{{ $work->final_passed }} pcs</dd></div><div><dt>Diterima Gudang</dt><dd>{{ $work->received }} pcs</dd></div><div><dt>Operator</dt><dd>{{ $work->operator->name }}</dd></div><div><dt>Tenggat</dt><dd>{{ $work->due_date->translatedFormat('d M Y') }}</dd></div>@if($work->material_due_date)<div><dt>Bahan siap</dt><dd>{{ $work->material_due_date->translatedFormat('d M Y') }}</dd></div>@endif</dl>
<div class="heading-actions section-gap">
    @if($work->scrapped > 0)<x-badge :value="$work->scrapped.' rusak permanen'" tone="red"/><x-badge :value="max(0,$work->quantity-$work->final_passed).' pcs belum lolos final'" tone="yellow"/>@endif
    @if($work->replacement_quantity > 0)<x-badge :value="$work->replacement_quantity.' pcs pengganti direncanakan'"/>@endif
    @can('production.manage')
        @if($work->status !== 'closed' && ! $work->isHeld())<a class="btn btn-outline btn-sm" href="#bahan-tambahan" data-open-addition>Minta bahan tambahan</a>@endif
    @endcan
    @if($work->status !== 'closed' && $work->final_passed > $work->received && auth()->user()->can('warehouse.execute'))
        <a class="btn btn-primary btn-sm" href="#terima-hasil">Terima hasil produksi</a>
    @endif
</div>
@if($order = $work->productionRequest->orderLine?->order)
    @can('order.read', $order)
        <a class="btn-link section-gap" href="{{ route('orders.show', $order) }}"><x-icon name="link"/>{{ $order->number }}</a>
    @else
        <p class="subtext">Pesanan sumber {{ $order->number }}</p>
    @endcan
@endif 
@can('production.view')
@if($work->agreement)
<div class="heading-actions section-gap">
    <a class="btn-link" href="{{ route('attachments.show',['design',$work->agreement_id,'preview'=>1]) }}" target="_blank" rel="noopener">Pratinjau desain terkunci v{{ $work->agreement->version }}</a>
    <a class="btn-link" href="{{ route('attachments.show',['design',$work->agreement_id]) }}"><x-icon name="download"/>Unduh desain</a>
</div>
<dl class="spec-grid section-gap">
@foreach($work->agreement->snapshot['specification'] ?? [] as $key=>$value)<div><dt>{{ ['material'=>'Bahan','dimensions'=>'Ukuran','grammage'=>'Gramatur','print'=>'Cetakan','handle'=>'Tali','finishing'=>'Finishing'][$key] ?? $key }}</dt><dd>{{ $value }}</dd></div>
@endforeach</dl>
@endif<div class="inline-note section-gap"><strong>Standar mutu:</strong> {{ $work->quality_standard }}</div>
@endcan
</section>
@unless(auth()->user()->can('quality.manage'))
<section class="panel" id="realisasi-bahan"><div class="panel-header"><div><h2>Penyelesaian produksi</h2><p>{{ $work->bomProduct ? 'Acuan saat SPK terbit · '.$work->bomProduct->name : 'Kebutuhan awal dan pemakaian aktual pada SPK ini.' }}</p></div></div><div class="table-wrap"><table><thead><tr><th>Bahan</th><th>Standar</th><th>Awal / tambahan</th><th>Diserahkan</th><th>Pemakaian</th><th>Selisih</th></tr></thead><tbody>
@foreach($work->materials as $m)<tr><td>
@can('warehouse.view')
<a class="document-link" href="{{ route('inventory.show',$m->item) }}">{{ $m->item->name }}</a>
@else
<strong>{{ $m->item->name }}</strong>
@endcan
@unless(auth()->user()->can('quality.manage'))
<span class="subtext">Tersedia {{ App\Support\Format::qty($m->item->available) }} {{ $m->item->unit }}</span>
@if($purchasePlans->has($m->item_id) && $work->status !== 'closed' && $m->quantity > $m->issued)
    @php($supply = $purchasePlans->get($m->item_id))
    @if($m->quantity - $m->issued > $m->item->available)
        <span class="subtext text-red">Kurang {{ App\Support\Format::qty($m->quantity-$m->issued-$m->item->available) }} {{ $m->item->unit }} untuk SPK ini</span>
    @endif
    @if($supply['ordered'] > 0)<span class="subtext">PO aktif · {{ App\Support\Format::qty($supply['ordered']) }} {{ $m->item->unit }}</span>@endif
    @if($supply['pending'] > 0)<span class="subtext">Pengajuan aktif · {{ App\Support\Format::qty($supply['pending']) }} {{ $m->item->unit }}</span>@endif
    @if($supply['deadline_gap'] > 0)<span class="subtext text-red">Pasokan bahan belum cukup untuk seluruh tenggat</span>@endif
@endif
@endunless
</td><td>{{ $m->standard_quantity === null ? '—' : App\Support\Format::qty($m->standard_quantity) }}
    @if(isset($m->dasar_perhitungan['cadangan_bom']))
        <span class="subtext">BOM +{{ App\Support\Format::qty($m->dasar_perhitungan['cadangan_bom']) }}%</span>
        @if($m->dasar_perhitungan['cadangan_bom'] !== $m->dasar_perhitungan['cadangan_dipilih'])
            <span class="subtext">Cadangan SPK {{ App\Support\Format::qty($m->dasar_perhitungan['cadangan_dipilih']) }}% · Saran {{ App\Support\Format::qty($m->dasar_perhitungan['rekomendasi']) }} {{ $m->dasar_perhitungan['satuan'] }}</span>
        @endif
    @endif
</td>
<td>{{ App\Support\Format::qty($m->initial) }} / {{ App\Support\Format::qty($m->quantity-$m->initial) }}<span class="subtext">{{ $m->item->unit }}</span></td>
<td>{{ App\Support\Format::qty($m->issued) }}</td>
<td>{{ App\Support\Format::qty($m->consumed) }} terpakai<span class="subtext">{{ App\Support\Format::qty($m->waste) }} rusak · {{ App\Support\Format::qty($m->returned) }} kembali</span></td>
<td>{{ App\Support\Format::qty($m->consumed-$m->initial) }} terhadap awal<span class="subtext">{{ App\Support\Format::qty($m->unreconciled) }} belum direkonsiliasi</span></td></tr>
@endforeach</tbody></table></div>
@can('hpp.view')
    <div class="panel-body">
        <div class="summary-row"><span>Estimasi biaya bahan terencana (HPP bahan SPK)</span><strong>{{ App\Support\Format::money($work->estimated_material_cost) }}</strong></div>
    </div>
@endcan
<div class="panel-body">
@if($work->status!=='closed')
@foreach($work->materials as $m)
@can('warehouse.execute')@if(($m->initial_remaining > 0 && ! $work->isHeld()) || $m->unreconciled > 0)<details class="accordion"><summary>{{ $m->item->name }} · Serahkan / terima sisa</summary><div class="accordion-content">
@if($m->initial_remaining > 0 && ! $work->isHeld())
    @include('warehouse.material-issue', ['issueUrl'=>route('warehouse.material',[$m,'issue']), 'quantity'=>$m->initial_remaining, 'item'=>$m->item])
@endif
@if($m->unreconciled > 0)<form method="post" action="{{ route('warehouse.material',[$m,'return']) }}" class="compact-form section-gap" data-confirm="Konfirmasi sisa bahan telah diterima dan layak kembali ke stok?"><x-token/><x-field label="Sisa diterima ({{ $m->item->unit }})" name="quantity" type="number" step="0.001" min="0.001" :max="$m->unreconciled" :required="true"/><x-field label="Hasil pemeriksaan & catatan" name="notes" :required="true"/><button class="btn btn-outline full-width">Terima sisa bahan</button></form>@endif
</div></details>@endif
@endcan 
@can('production.operate')@if($m->issued > 0)<details class="accordion"><summary>{{ $m->item->name }} · Catat pemakaian aktual</summary><form method="post" action="{{ route('materials.reconcile',$m) }}" class="accordion-content compact-form"><x-token/><x-field label="Total terpakai ({{ $m->item->unit }})" name="consumed" type="number" step="0.001" min="0" :value="$m->consumed" :required="true"/><x-field label="Total bahan rusak" name="waste" type="number" step="0.001" min="0" :value="$m->waste" :required="true"/><button class="btn btn-primary full-width">Simpan realisasi kumulatif</button></form></details>@endif
@endcan
@endforeach
@endif</div></section>
@include('production.material-additions')
<section class="panel" id="transfer-bahan">
    <div class="panel-header">
        <div><h2>Transfer &amp; serah terima bahan dua pihak</h2><p>Gudang mencatat barang keluar, Produksi/Operator mengonfirmasi fisik yang diterima.</p></div>
        <span class="count-pill">{{ $work->materialTransfers->count() }}</span>
    </div>
    <div class="table-wrap"><table><thead><tr><th>No. Transfer</th><th>Bahan</th><th>Keluar Gudang</th><th>Diterima Produksi</th><th>Status</th><th>Konfirmasi</th></tr></thead><tbody>
    @forelse($work->materialTransfers as $transfer)
        <tr>
            <td><strong>{{ $transfer->number }}</strong><span class="subtext">{{ $transfer->issued_at->format('d/m H:i') }} · {{ $transfer->issuer->name }}</span></td>
            <td>{{ $transfer->item->name }}</td>
            <td>{{ App\Support\Format::qty($transfer->issued_quantity) }} {{ $transfer->item->unit }}</td>
            <td>{{ $transfer->received_quantity !== null ? App\Support\Format::qty($transfer->received_quantity).' '.$transfer->item->unit : '—' }}@if($transfer->discrepancy_quantity > 0)<span class="subtext text-red">Selisih {{ App\Support\Format::qty($transfer->discrepancy_quantity) }}</span>@endif</td>
            <td><x-badge :value="$transfer->label"/>@if($transfer->receiver)<span class="subtext">{{ $transfer->receiver->name }}</span>@endif</td>
            <td>
                @if($transfer->status === 'pending' && auth()->user()->can('production.view') && (auth()->user()->can('production.manage') || auth()->id() === $work->operator_id))
                    <details class="accordion"><summary>Konfirmasi terima</summary>
                        <form method="post" action="{{ route('production.transfer.confirm',$transfer) }}" class="accordion-content compact-form">
                            <x-token/>
                            <x-field label="Jumlah diterima ({{ $transfer->item->unit }})" name="received_quantity" type="number" step="0.001" min="0" :max="$transfer->issued_quantity" :value="$transfer->issued_quantity" :required="true"/>
                            <x-field label="Catatan / alasan selisih" name="notes"/>
                            @can('production.manage')<label class="checkbox full-width"><input type="checkbox" name="allow_proceed" value="1">Tetap izinkan produksi jika selisih masih mencukupi</label>@endcan
                            <button class="btn btn-primary btn-sm full-width">Simpan penerimaan bahan</button>
                        </form>
                    </details>
                @else
                    <span class="subtext">{{ $transfer->notes ?: 'Tercatat' }}</span>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="6"><x-empty title="Belum ada penyerahan bahan" description="Catat penyerahan fisik dari Gudang agar serah terima terekam di sini."/></td></tr>
    @endforelse
    </tbody></table></div>
</section>
@endunless
@can('production.view')
<section class="form-panel" id="tahap-produksi"><div class="form-section-heading"><span class="stat-icon tone-purple"><x-icon name="factory"/></span><div><h2>Tahap produksi &amp; QC</h2><p>Hasil lolos dapat diteruskan ke tahap berikutnya. Staf QC memeriksa hasil yang sudah dikirim Operator.</p></div></div>
@php($held = $work->isHeld())
@php($materialsReady = $work->hasInitialMaterials() && $work->hasConfirmedMaterials())
@foreach($work->stages as $stage)
<article class="stage-card" id="tahap-{{ $stage->id }}"><div class="stage-heading"><h3><span>{{ $stage->position }}</span>{{ $stage->name }}</h3>
@if($stage->is_final)<span class="tag">QC FINAL</span>
@endif</div><div class="stage-counts"><span><strong>{{ $stage->passed }}</strong>lolos</span><span><strong>{{ $stage->pending }}</strong>menunggu QC</span><span><strong>{{ $stage->rework }}</strong>perlu perbaikan</span><span><strong>{{ $stage->submissions->sum('scrapped') }}</strong>rusak permanen</span></div><div class="stage-body">
@if($stage->obstacle)<p class="inline-note">Hambatan: {{ $stage->obstacle }}</p>
@endif
@if($work->status!=='closed')
    @if($held)
        <p class="subtext">Pekerjaan baru ditahan karena pesanan sumber sedang direvisi atau tidak aktif.</p>
    @elseif(! $materialsReady)
        <p class="subtext">Menunggu Gudang menyerahkan seluruh bahan awal dan konfirmasi penerimaan Produksi.</p>
    @elseif($work->stageCapacity($stage) === 0)
        <p class="subtext">Menunggu hasil lolos QC dari tahap sebelumnya.</p>
    @elseif(! $stage->started_at)
        <p class="subtext">Siap dimulai oleh {{ $work->operator->name }}.</p>
        @can('production.operate')
            <form class="section-gap" method="post" action="{{ route('stages.action',[$stage,'start']) }}">
                <x-token/>
                <div class="compact-form">
                    <x-field label="Hambatan / catatan (opsional)" name="obstacle"/>
                    <div><button class="btn btn-primary btn-sm">Mulai tahap</button></div>
                </div>
            </form>
        @endcan
    @else
        @php($capacity = $stage->position === 1 && ! $work->replacementMaterialsReady() ? $work->quantity : $work->stageCapacity($stage))
        @php($fresh = $stage->remainingFresh($capacity))
        @php($reworks = $stage->submissions->filter(fn ($submission) => $submission->availableForRework() > 0))
        @if($fresh > 0 || $reworks->isNotEmpty())
            @can('production.operate')
                <form method="post" action="{{ route('stages.action',[$stage,'submit']) }}" class="compact-form section-gap">
                    <x-token/>
                    <x-field label="Sumber hasil" name="parent_id">
                        <select id="parent_id" name="parent_id">
                            @if($fresh > 0)<option value="">Hasil baru (maks. {{ $fresh }} pcs)</option>@endif
                            @foreach($reworks as $submission)
                                <option value="{{ $submission->id }}">Perbaikan hasil #{{ $submission->id }} (maks. {{ $submission->availableForRework() }} pcs)</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field label="Jumlah siap diperiksa (pcs)" name="quantity" type="number" min="1" :required="true"/>
                    <div class="full-width"><x-field label="Catatan pekerjaan / tindakan perbaikan" name="notes" minlength="3" maxlength="2000" :required="true"/></div>
                    <div><button class="btn btn-primary">Kirim hasil ke QC</button></div>
                </form>
            @else
                <p class="subtext">Menunggu {{ $work->operator->name }} mengirim {{ $reworks->isNotEmpty() ? 'hasil atau perbaikan' : 'hasil tahap ini' }}.</p>
            @endcan
        @endif
        @can('production.operate')
            <details class="accordion section-gap"><summary>Log progres harian operator ({{ $stage->dailyLogs->sum('output_quantity') }} pcs tercatat)</summary>
                <form method="post" action="{{ route('stages.daily-log',$stage) }}" class="accordion-content compact-form">
                    <x-token/>
                    <x-field label="Tanggal" name="log_date" type="date" :value="today()->toDateString()" :max="today()->toDateString()" :required="true"/>
                    <x-field label="Output selesai hari ini (pcs)" name="output_quantity" type="number" min="1" :required="true"/>
                    <x-field label="Jam mulai" name="start_time" type="time" value="08:00" :required="true"/>
                    <x-field label="Jam selesai" name="end_time" type="time" value="16:00" :required="true"/>
                    <div class="full-width"><x-field label="Kendala / catatan kerja (opsional)" name="obstacle"/></div>
                    <button class="btn btn-outline btn-sm full-width">Simpan log harian</button>
                </form>
            </details>
            <details class="accordion section-gap"><summary>Catat hambatan</summary>
                <form method="post" action="{{ route('stages.action',[$stage,'start']) }}" class="accordion-content">
                    <x-token/><x-field label="Hambatan / catatan (opsional)" name="obstacle" :value="$stage->obstacle"/>
                    <button class="btn btn-outline btn-sm section-gap">Simpan hambatan</button>
                </form>
            </details>
        @endcan
        @if($stage->dailyLogs->isNotEmpty())
            <div class="inline-note section-gap">
                <strong>Riwayat log harian tahap:</strong>
                @foreach($stage->dailyLogs->take(5) as $log)
                    <div>{{ $log->log_date->format('d/m/Y') }} ({{ $log->start_time }}–{{ $log->end_time }}) · {{ $log->output_quantity }} pcs · {{ $log->operator->name }}@if($log->obstacle) — {{ $log->obstacle }}@endif</div>
                @endforeach
            </div>
        @endif
    @endif
@endif
@foreach($stage->submissions as $submission)<details class="accordion" style="margin-top:12px" @if(auth()->user()->can('quality.manage') && $submission->reviewed < $submission->quantity) open @endif><summary>#{{ $submission->id }} · {{ $submission->parent_id ? 'QC ulang' : 'Pengajuan' }} {{ $submission->quantity }} pcs · {{ $submission->reviewed }} diperiksa</summary><div class="accordion-content"><p class="inline-note">{{ $submission->notes }}<br>Lolos {{ $submission->passed }} · Gagal {{ $submission->failed }} · Rusak permanen {{ $submission->scrapped }}</p>
@foreach($submission->inspections as $inspection)<p class="subtext">{{ $inspection->created_at->format('d/m H:i') }} · Lolos {{ $inspection->passed }} / gagal {{ $inspection->failed }} · {{ $inspection->defect }} {{ $inspection->cause }} {{ $inspection->notes }}</p>
@endforeach
@if($work->status!=='closed')
@can('quality.manage')
@if($submission->reviewed < $submission->quantity)<div class="section-gap">
@include('production.quality-form')</div>
@endif 
@if($submission->availableForRework() > 0)<form method="post" class="compact-form section-gap" action="{{ route('quality.action',[$submission,'propose']) }}"><x-token/><x-field label="Usulan rusak permanen (pcs)" name="quantity" type="number" min="1" :required="true"/><x-field label="Alasan tidak dapat diperbaiki" name="reason" :required="true"/><button class="btn btn-danger full-width">Usulkan rusak permanen</button></form>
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
<aside class="detail-stack" id="penyelesaian-spk">
@if($order && $work->received > 0)
<section class="form-panel">
    <h3>Pengiriman pelanggan</h3>
    @can('warehouse.execute')
        @if($order->status === 'completed')
        <p class="subtext section-gap">Pesanan sudah diserahkan.</p>
        @elseif($order->status !== 'confirmed')
        <p class="subtext section-gap">Tunggu pesanan kembali berstatus disahkan.</p>
        @elseif($order->outstanding > 0)
        <p class="subtext section-gap">Tunggu pelunasan yang diverifikasi Penjualan.</p>
        @elseif($order->available_to_ship > 0)
        <p class="subtext section-gap">{{ $order->available_to_ship }} pcs tersedia untuk diserahkan.</p>
        @endif
        @can('order.read',$order)
        <a class="btn btn-primary section-gap" href="{{ route('orders.show',$order) }}#pengiriman">Buka pengiriman</a>
        @endcan
    @else
        <p class="subtext section-gap">Gudang membuka pengiriman dari pesanan {{ $order->number }}. Penutupan SPK mencatat hasil kerja dan selisih bahan.</p>
    @endcan
</section>
@endif
@if($work->status!=='closed')
@can('warehouse.execute')
@if($work->final_passed > $work->received)
<details class="accordion" id="terima-hasil" open><summary>Terima hasil produksi</summary><form method="post" class="accordion-content" action="{{ route('warehouse.output',$work) }}" data-confirm="Konfirmasi penerimaan fisik hasil yang lolos QC final? Stok akan bertambah."><x-token/><p class="inline-note" style="margin-bottom:16px">Sisa lolos final {{ $work->final_passed-$work->received }} pcs.</p><x-field label="Jumlah diterima (pcs)" name="quantity" type="number" min="1" :max="$work->final_passed-$work->received" :required="true"/><x-field label="Hasil pemeriksaan fisik / selisih" name="notes" type="textarea" :required="true"/><button class="btn btn-primary btn-block">Konfirmasi penerimaan</button></form></details>
@endif
@endcan
@can('production.manage')
@if($work->materials->contains(fn ($m) => $m->unreconciled != 0))
<section class="form-panel"><h3>Penutupan SPK menunggu realisasi bahan</h3><p class="subtext section-gap">Cocokkan jumlah yang diserahkan dengan bahan terpakai, waste, dan sisa yang kembali.</p><a class="btn-link section-gap" href="#realisasi-bahan">Lihat selisih bahan <x-icon name="arrow"/></a></section>
@else
<details class="accordion"><summary>Tutup SPK</summary><form method="post" class="accordion-content" action="{{ route('production.close',$work) }}" data-confirm="Tutup SPK setelah QC, penerimaan, dan rekonsiliasi bahan selesai?"><x-token/>
@if($work->received < $work->quantity && ! $work->isHeld())
    <label class="checkbox"><input type="checkbox" name="allow_shortage" value="1">Setujui penutupan dengan kekurangan {{ $work->quantity - $work->received }} pcs untuk ditindaklanjuti</label>
@endif
<x-field label="Catatan penyelesaian / alasan kurang target" name="reason" type="textarea" :required="true"/><button class="btn btn-primary">Tutup SPK</button></form></details>
@endif
@endcan 
@else<section class="form-panel"><h3>Catatan penutupan</h3><p class="muted section-gap"><small>{{ $work->closing_reason }}</small></p></section>
@endif
</aside></div>
@endsection

@extends('layouts.app')
@section('title','Detail SPK')
@section('content')
@php
    $order = $work->productionRequest->orderLine?->order;
    $isCustom = $work->productionRequest->type === 'custom';
    $held = $work->isHeld();
    $materialsReady = $work->hasInitialMaterials();
    $pendingQcTotal = $work->stages->sum(fn ($s) => $s->pending);
    $reworkTotal = $work->stages->sum(fn ($s) => $s->submissions->sum(fn ($sub) => $sub->availableForRework()));
    $scrapProposedTotal = $work->stages->sum(fn ($s) => $s->submissions->sum('scrap_proposed'));
    $unreconciledCount = $work->materials->filter(fn ($m) => $m->unreconciled != 0)->count();
    $openSrbCount = $work->materialReturns->whereNull('cancelled_at')->filter(fn ($r) => $r->remaining > 0)->count();
    $qcStages = $work->stages->where('requires_qc', true)->values();
    $qcTotal = $qcStages->count();
@endphp

<a class="back-link" href="{{ auth()->user()->can('warehouse.execute') ? route('warehouse.tasks') : route('production.index', Illuminate\Support\Arr::only((array) request('list'), ['q', 'status', 'page'])) }}">
    <x-icon name="arrow"/>Kembali ke pekerjaan
</a>

<div class="page-heading">
    <div>
        <div class="detail-title">
            <h1>{{ $work->number }}</h1>
            <x-badge :value="$work->label" :tone="$work->status === 'closed' ? 'gray' : ($scrapProposedTotal > 0 ? 'red' : ($pendingQcTotal > 0 || $reworkTotal > 0 ? 'yellow' : 'blue'))"/>
            <x-badge :value="$work->priority === 'high' ? 'Prioritas tinggi' : 'Prioritas normal'" :tone="$work->priority === 'high' ? 'red' : 'gray'"/>
        </div>
        <p>{{ $work->productionRequest->item->name }} · {{ $isCustom ? 'Custom' : 'Restock' }}
            @if($order)
                · Pesanan {{ $order->number }}
            @endif
        </p>
    </div>
    @can('production.print')
        <div class="heading-actions">
            <a class="btn btn-outline" href="{{ route('documents.show', ['work', $work->id]) }}" target="_blank" rel="noopener"><x-icon name="print"/>Cetak SPK</a>
            <a class="btn btn-outline" href="{{ route('documents.show', ['work', $work->id, 'pdf' => 1]) }}"><x-icon name="download"/>Unduh PDF</a>
        </div>
    @endcan
</div>

<nav class="work-tabs section-gap" data-work-tabs aria-label="Kelompok panel kerja SPK">
    <button type="button" class="work-tab is-active" data-tab-target="all">Semua panel</button>
    <button type="button" class="work-tab" data-tab-target="group-overview">Ringkasan &amp; Desain</button>
    <button type="button" class="work-tab" data-tab-target="group-materials">Bahan &amp; STB/Retur</button>
    <button type="button" class="work-tab" data-tab-target="group-stages">Tahap &amp; Log Harian</button>
    <button type="button" class="work-tab" data-tab-target="group-qc">QC &amp; Rework</button>
    <button type="button" class="work-tab" data-tab-target="group-sth">Serah Hasil STH</button>
    <button type="button" class="work-tab" data-tab-target="group-reconciliation">Penyelesaian SPK</button>
</nav>

@php
    $workDueAlert = App\Support\DeadlineAlert::forDate($work->due_date, $work->status === 'closed');
    $matDueAlert = $work->status === 'materials' ? App\Support\DeadlineAlert::forDate($work->scheduleSlot?->material_due_date, false, 'Bahan') : null;
@endphp
<div class="work-group-stack section-gap" data-work-group="group-overview" id="ringkasan-desain">
    <section class="form-panel" aria-label="Ringkasan SPK">
        <dl class="detail-overview">
            <div><dt>Target SPK</dt><dd>{{ $work->quantity }} pcs @if($work->replacement_quantity > 0)<span class="subtext">+{{ $work->replacement_quantity }} pengganti</span>@endif</dd></div>
            <div><dt>Lolos final</dt><dd>{{ $work->final_passed }} pcs</dd></div>
            <div><dt>Diterima Gudang</dt><dd>{{ $work->received }} pcs</dd></div>
            <div><dt>Jadwal pelaksanaan</dt><dd>{{ $work->start_date->translatedFormat('d M') }} – {{ $work->due_date->translatedFormat('d M Y') }}@if($workDueAlert) <x-badge :value="$workDueAlert['text']" :tone="$workDueAlert['tone']"/>@endif @if($matDueAlert) <x-badge :value="$matDueAlert['text']" :tone="$matDueAlert['tone']"/>@endif @if($work->scheduleSlot?->resource)<span class="subtext">{{ $work->scheduleSlot->resource->name }}</span>@endif</dd></div>
            <div><dt>Operator</dt><dd>{{ $work->operator->name }}</dd></div>
            <div><dt>Prioritas</dt><dd>{{ $work->priority === 'high' ? 'Tinggi' : 'Normal' }}</dd></div>
        </dl>
        <div class="heading-actions section-gap">
            @if($work->scrapped > 0)<x-badge :value="$work->scrapped.' rusak permanen'" tone="red"/>@endif
            @if($scrapProposedTotal > 0)<x-badge :value="$scrapProposedTotal.' usulan rusak'" tone="red"/>@endif
            @if($pendingQcTotal > 0)<x-badge :value="$pendingQcTotal.' antrean QC'" tone="yellow"/>@endif
            @if($reworkTotal > 0)<x-badge :value="$reworkTotal.' rework aktif'" tone="yellow"/>@endif
            @if($work->replacement_quantity > 0)<x-badge :value="$work->replacement_quantity.' pcs pengganti direncanakan'" tone="blue"/>@endif
            @if($held)<x-badge value="Ditahan revisi pesanan" tone="red"/>@endif
            @if($order)
                @can('order.read', $order)
                    <a class="btn-link" href="{{ route('orders.show', $order) }}"><x-icon name="link"/>Lihat detail pesanan {{ $order->number }}</a>
                @endcan
            @endif
        </div>
        @can('production.view')
            <div class="inline-note section-gap"><strong>Standar mutu:</strong> {{ $work->quality_standard }}</div>
        @endcan
    </section>

    @can('production.view')
        @if($isCustom && ($work->agreement || $order?->draft_design_path || $order?->specification))
            @include('production.design-preview', [
                'agreement' => $work->agreement,
                'order' => $order,
                'title' => 'Spesifikasi & pratinjau desain Custom',
            ])
        @endif
    @endcan
</div>

<div class="detail-layout production-detail section-gap">
    <div class="detail-stack">
        {{-- GROUP: Bahan & STB/Retur --}}
        <div class="work-group-stack" data-work-group="group-materials">
            @can('transfers.view')
                @include('production.material-handover')
            @endcan
            @unless(auth()->user()->can('quality.manage'))
                @include('production.material-additions')
            @endunless
        </div>

        {{-- GROUP: Tahap & Log Harian --}}
        @can('production.view')
            <div class="work-group-stack" data-work-group="group-stages">
                <section class="form-panel" id="tahap-produksi">
                    <div class="form-section-heading">
                        <span class="stat-icon tone-purple"><x-icon name="factory"/></span>
                        <div>
                            <h2>Tahap produksi &amp; pemeriksaan</h2>
                            <p>Potong dan cetak mencatat hasil tanpa QC (Catat hasil tahap). Titik QC wajib memeriksa setoran finishing pelipat, finishing penali, dan sebelum packing (Kirim hasil ke QC).</p>
                        </div>
                    </div>

                    @foreach($work->stages as $stage)
                        @php($qcPos = $stage->requires_qc ? ($qcStages->search(fn ($q) => $q->id === $stage->id) + 1) : null)
                        <article class="stage-card" data-qc-required="{{ $stage->requires_qc ? 'true' : 'false' }}" id="tahap-{{ $stage->id }}">
                            <div class="stage-heading">
                                <h3><span>{{ $stage->position }}</span>{{ $stage->name }}</h3>
                                @if($stage->requires_qc)
                                    <span class="tag tag-qc-checkpoint">Titik QC {{ $qcPos }} dari {{ $qcTotal }} · {{ $stage->is_final ? 'QC FINAL' : 'QC WAJIB' }}</span>
                                @else
                                    <span class="tag tag-non-qc">Non-QC · Catat hasil tahap</span>
                                @endif
                            </div>

                            <div class="stage-counts">
                                <span><strong>{{ $stage->passed }}</strong>{{ $stage->requires_qc ? 'lolos QC' : 'hasil tercatat' }}</span>
                                @if($stage->requires_qc)
                                    <span><strong>{{ $stage->pending }}</strong>menunggu QC</span>
                                    <span><strong>{{ $stage->rework }}</strong>perlu perbaikan</span>
                                    <span><strong>{{ $stage->submissions->sum('scrapped') }}</strong>rusak permanen</span>
                                @endif
                            </div>

                            <div class="stage-body">
                                @if($stage->obstacle)
                                    <p class="inline-note"><strong>Hambatan tercatat:</strong> {{ $stage->obstacle }}</p>
                                @endif

                                @if($work->status !== 'closed')
                                    @if($held)
                                        <p class="subtext">Pekerjaan baru ditahan karena pesanan asal sedang direvisi atau tidak aktif.</p>
                                    @elseif(! $materialsReady)
                                        <p class="subtext">Terkunci: Menunggu Gudang menyerahkan seluruh bahan awal dan Produksi mengonfirmasi penerimaan (atau menyelesaikan selisih transit STB).</p>
                                    @elseif($work->stageCapacity($stage) === 0)
                                        <p class="subtext">Menunggu hasil lolos dari tahap sebelumnya.</p>
                                    @elseif(! $stage->started_at)
                                        <p class="subtext">Siap dimulai oleh {{ $work->operator->name }}.</p>
                                        @can('production.operate')
                                            <form class="section-gap" method="post" action="{{ route('stages.action', [$stage, 'start']) }}">
                                                <x-token/>
                                                <div class="compact-form">
                                                    <x-field label="Hambatan / catatan awal (opsional)" name="obstacle"/>
                                                    <div class="full-width"><button class="btn btn-primary btn-sm">Mulai tahap</button></div>
                                                </div>
                                            </form>
                                        @endcan
                                    @else
                                        @php($capacity = $stage->position === 1 && ! $work->replacementMaterialsReady() ? $work->quantity : $work->stageCapacity($stage))
                                        @php($fresh = $stage->remainingFresh($capacity))
                                        @php($reworks = $stage->submissions->filter(fn ($submission) => $submission->availableForRework() > 0))
                                        @if($fresh > 0 || $reworks->isNotEmpty())
                                            @can('production.operate')
                                                <form method="post" action="{{ route('stages.action', [$stage, 'submit']) }}" class="compact-form section-gap">
                                                    <x-token/>
                                                    <x-field label="Sumber hasil" name="parent_id">
                                                        <select id="parent_id" name="parent_id">
                                                            @if($fresh > 0)<option value="">Hasil baru (maks. {{ $fresh }} pcs)</option>@endif
                                                            @foreach($reworks as $submission)
                                                                <option value="{{ $submission->id }}">Perbaikan hasil #{{ $submission->id }} (maks. {{ $submission->availableForRework() }} pcs)</option>
                                                            @endforeach
                                                        </select>
                                                    </x-field>
                                                    <x-field :label="$stage->requires_qc ? 'Jumlah setoran untuk QC (pcs)' : 'Jumlah hasil selesai (pcs)'" name="quantity" type="number" min="1" :required="true"/>
                                                    <div class="full-width"><x-field label="Catatan pekerjaan / tindakan perbaikan" name="notes" minlength="3" maxlength="2000" :required="true"/></div>
                                                    <div class="full-width heading-actions">
                                                        <button class="btn btn-primary">{{ $stage->requires_qc ? 'Kirim hasil ke QC' : 'Catat hasil tahap' }}</button>
                                                        @php($obstacleDialogId = 'obstacle-dialog-'.$stage->id)
                                                        <button type="button" class="btn btn-outline btn-sm" data-dialog-open="{{ $obstacleDialogId }}">Catat hambatan</button>
                                                    </div>
                                                </form>
                                            @else
                                                <p class="subtext">Menunggu {{ $work->operator->name }} mengirim {{ $reworks->isNotEmpty() ? 'perbaikan atau hasil tahap ini' : 'hasil tahap ini' }}.</p>
                                            @endcan
                                        @elseif(auth()->user()->can('production.operate'))
                                            @php($obstacleDialogId = 'obstacle-dialog-'.$stage->id)
                                            <div class="section-gap">
                                                <button type="button" class="btn btn-outline btn-sm" data-dialog-open="{{ $obstacleDialogId }}">Catat / perbarui hambatan</button>
                                            </div>
                                        @endif

                                        @can('production.operate')
                                            @php($obstacleDialogId = 'obstacle-dialog-'.$stage->id)
                                            <x-dialog :id="$obstacleDialogId" title="Catat hambatan · {{ $stage->name }}">
                                                <form method="post" action="{{ route('stages.action', [$stage, 'start']) }}" class="form-stack">
                                                    <x-token/>
                                                    <input type="hidden" name="_dialog" value="{{ $obstacleDialogId }}">
                                                    <x-field label="Deskripsi hambatan / catatan tahap" name="obstacle" type="textarea" :value="$stage->obstacle" :dialog="$obstacleDialogId"/>
                                                    <x-dialog-actions>
                                                        <button class="btn btn-primary">Simpan hambatan</button>
                                                    </x-dialog-actions>
                                                </form>
                                            </x-dialog>
                                        @endcan
                                    @endif
                                @endif

                                @foreach($stage->submissions as $submission)
                                    <details class="accordion" style="margin-top:12px" @if(auth()->user()->can('quality.manage') && $submission->reviewed < $submission->quantity) open @endif>
                                        <summary>#{{ $submission->id }} · {{ ! $stage->requires_qc ? 'Hasil tahap' : ($submission->parent_id ? 'QC ulang #'.$submission->parent_id : 'Setoran QC') }} · {{ $submission->quantity }} pcs · {{ $stage->requires_qc ? $submission->reviewed.' diperiksa' : 'tercatat non-QC' }}</summary>
                                        <div class="accordion-content">
                                            <p class="inline-note">{{ $submission->notes }}<br>
                                                @if($stage->requires_qc)
                                                    Lolos {{ $submission->passed }} · Gagal {{ $submission->failed }} · Usulan rusak {{ $submission->scrap_proposed }} · Rusak permanen {{ $submission->scrapped }}
                                                @else
                                                    Hasil selesai {{ $submission->quantity }} pcs
                                                @endif
                                            </p>
                                            @foreach($submission->inspections as $inspection)
                                                <p class="subtext">{{ $inspection->created_at->format('d/m H:i') }} · Lolos {{ $inspection->passed }} / gagal {{ $inspection->failed }} · {{ $inspection->defect }} {{ $inspection->cause }} {{ $inspection->notes }}</p>
                                            @endforeach
                                            @if($work->status !== 'closed')
                                                @can('quality.manage')
                                                    @if($stage->requires_qc && $submission->reviewed < $submission->quantity)
                                                        <div class="section-gap">@include('production.quality-form')</div>
                                                    @endif
                                                    @if($submission->availableForRework() > 0)
                                                        <form method="post" class="compact-form section-gap" action="{{ route('quality.action', [$submission, 'propose']) }}">
                                                            <x-token/>
                                                            <x-field label="Usulan rusak permanen (pcs)" name="quantity" type="number" min="1" :max="$submission->availableForRework()" :required="true"/>
                                                            <x-field label="Alasan tidak dapat diperbaiki" name="reason" minlength="5" :required="true"/>
                                                            <div class="full-width"><button class="btn btn-danger full-width">Usulkan rusak permanen</button></div>
                                                        </form>
                                                    @endif
                                                @endcan
                                                @can('production.manage')
                                                    @if($submission->scrap_proposed > 0)
                                                        @php($scrapDialogId = 'scrap-decide-dialog-'.$submission->id)
                                                        <div class="inline-note section-gap">
                                                            <strong>{{ $submission->scrap_proposed }} pcs diusulkan rusak permanen oleh QC.</strong>
                                                            <div class="heading-actions section-gap">
                                                                <button type="button" class="btn btn-danger btn-sm" data-dialog-open="{{ $scrapDialogId }}">Putuskan usulan rusak</button>
                                                            </div>
                                                        </div>
                                                        <x-dialog :id="$scrapDialogId" title="Putuskan rusak permanen · Setoran #{{ $submission->id }}">
                                                            <form method="post" action="{{ route('quality.action', [$submission, 'decide']) }}" class="form-stack">
                                                                <x-token/>
                                                                <input type="hidden" name="_dialog" value="{{ $scrapDialogId }}">
                                                                <p class="inline-note">Setoran tahap <strong>{{ $stage->name }}</strong> memiliki <strong>{{ $submission->scrap_proposed }} pcs</strong> usulan rusak permanen.</p>
                                                                <x-field label="Alasan keputusan" name="reason" type="textarea" minlength="5" :dialog="$scrapDialogId" :required="true"/>
                                                                <x-dialog-actions>
                                                                    <button class="btn btn-outline" name="decision" value="reject">Kembalikan ke rework</button>
                                                                    <button class="btn btn-danger" name="decision" value="accept">Tetapkan rusak permanen</button>
                                                                </x-dialog-actions>
                                                            </form>
                                                        </x-dialog>
                                                    @endif
                                                @endcan
                                            @endif
                                        </div>
                                    </details>
                                @endforeach
                            </div>
                        </article>
                    @endforeach
                </section>

                @include('production.daily-logs')
            </div>

            {{-- GROUP: QC & Rework --}}
            <section class="panel" id="ringkasan-qc" data-work-group="group-qc">
                <div class="panel-header">
                    <div>
                        <h2>Antrean &amp; Riwayat QC serta Rework</h2>
                        <p>Rekap seluruh setoran titik pemeriksaan QC, riwayat perbaikan ulang (parent → rework), dan usulan rusak permanen.</p>
                    </div>
                    @can('quality.manage')
                        <a class="btn btn-outline btn-sm" href="{{ route('quality.index') }}">Buka antrean QC global</a>
                    @endcan
                </div>
                <div class="table-wrap">
                    <table class="work-table">
                        <thead>
                            <tr>
                                <th>Setoran</th>
                                <th>Tahap QC</th>
                                <th>Jumlah</th>
                                <th>Hasil QC</th>
                                <th>Rework / rusak</th>
                                <th>Catatan cacat &amp; tindakan</th>
                            </tr>
                        </thead>
                        <tbody>
                        @php($qcRows = $work->stages->where('requires_qc', true)->flatMap(fn ($s) => $s->submissions->map(fn ($sub) => ['stage' => $s, 'sub' => $sub]))->sortByDesc(fn ($row) => $row['sub']->id))
                        @forelse($qcRows as $row)
                            @php($s = $row['stage'])
                            @php($sub = $row['sub'])
                            <tr>
                                <td><a class="document-link" href="#tahap-{{ $s->id }}">#{{ $sub->id }}</a>
                                    <span class="subtext">{{ $sub->parent_id ? 'Rework dari #'.$sub->parent_id : 'Setoran awal' }}</span>
                                </td>
                                <td>{{ $s->name }}</td>
                                <td><strong>{{ $sub->quantity }} pcs</strong><span class="subtext">{{ $sub->reviewed }} diperiksa</span></td>
                                <td>
                                    <span class="badge badge-green">{{ $sub->passed }} lolos</span>
                                    @if($sub->failed > 0)<span class="badge badge-red">{{ $sub->failed }} gagal</span>@endif
                                </td>
                                <td>
                                    @if($sub->availableForRework() > 0)<span class="subtext text-red">{{ $sub->availableForRework() }} sisa rework</span>@endif
                                    @if($sub->scrap_proposed > 0)<span class="subtext text-red">{{ $sub->scrap_proposed }} usulan rusak</span>@endif
                                    @if($sub->scrapped > 0)<span class="subtext">{{ $sub->scrapped }} rusak permanen</span>@endif
                                    @if($sub->availableForRework() === 0 && $sub->scrap_proposed === 0 && $sub->scrapped === 0)<span class="subtext">—</span>@endif
                                </td>
                                <td>
                                    @forelse($sub->inspections as $insp)
                                        <span class="subtext">{{ $insp->created_at->format('d/m H:i') }} · {{ $insp->defect ?: ($insp->passed.' lolos') }} {{ $insp->cause ? '('.$insp->cause.')' : '' }}</span>
                                    @empty
                                        <span class="subtext">{{ $sub->notes }}</span>
                                    @endforelse
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><x-empty title="Belum ada setoran ke titik QC" description="Setoran akan tampil setelah tahap Finishing pelipat, Finishing penali, atau Sebelum packing dikirim." icon="check"/></td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endcan

        {{-- GROUP: Serah Hasil STH --}}
        @include('production.output-handover')

        {{-- GROUP: Penyelesaian SPK --}}
        <div class="work-group-stack" data-work-group="group-reconciliation">
            @unless(auth()->user()->can('quality.manage'))
                <section class="panel" id="realisasi-bahan">
                    <div class="panel-header">
                        <div>
                            <h2>Penyelesaian &amp; rekonsiliasi bahan SPK</h2>
                            <p>{{ $work->bomProduct ? 'Acuan BOM saat SPK terbit · '.$work->bomProduct->name : 'Perbandingan kebutuhan standar, rencana awal, tambahan, diserahkan, pemakaian, waste, selisih transit, kembali, dan selisih akhir.' }}</p>
                        </div>
                    </div>
                    <div class="table-wrap">
                        <table class="work-table">
                            <thead>
                                <tr>
                                    <th>Bahan</th>
                                    <th class="text-right">Standar</th>
                                    <th class="text-right">Awal</th>
                                    <th class="text-right">Tambahan</th>
                                    <th class="text-right">Diserahkan</th>
                                    <th class="text-right">Terpakai</th>
                                    <th class="text-right">Waste / transit</th>
                                    <th class="text-right">Kembali</th>
                                    <th class="text-right">Selisih</th>
                                </tr>
                            </thead>
                            <tbody>
                            @foreach($work->materials as $m)
                                @php($additional = round($m->quantity - $m->initial, 3))
                                <tr>
                                    <td>
                                        @can('warehouse.view')
                                            <a class="document-link" href="{{ route('inventory.show', $m->item) }}">{{ $m->item->name }}</a>
                                        @else
                                            <strong>{{ $m->item->name }}</strong>
                                        @endcan
                                        <span class="subtext">Bebas {{ App\Support\Format::qty($m->item->available) }} {{ $m->item->unit }}</span>
                                        @if($purchasePlans->has($m->item_id) && $work->status !== 'closed' && $m->quantity > $m->issued)
                                            @php($supply = $purchasePlans->get($m->item_id))
                                            @if($m->quantity - $m->issued > $m->item->available)
                                                <span class="subtext text-red">Kurang {{ App\Support\Format::qty($m->quantity - $m->issued - $m->item->available) }} {{ $m->item->unit }} untuk SPK ini</span>
                                            @endif
                                            @if($supply['ordered'] > 0)<span class="subtext">PO aktif {{ App\Support\Format::qty($supply['ordered']) }}</span>@endif
                                            @if($supply['deadline_gap'] > 0)<span class="subtext text-red">Periksa tenggat pasokan</span>@endif
                                        @endif
                                    </td>
                                    <td class="text-right">{{ $m->standard_quantity === null ? '—' : App\Support\Format::qty($m->standard_quantity) }}</td>
                                    <td class="text-right">{{ App\Support\Format::qty($m->initial) }}</td>
                                    <td class="text-right">{{ App\Support\Format::qty($additional) }}</td>
                                    <td class="text-right"><strong>{{ App\Support\Format::qty($m->issued) }}</strong></td>
                                    <td class="text-right">{{ App\Support\Format::qty($m->consumed) }} terpakai</td>
                                    <td class="text-right">
                                        {{ App\Support\Format::qty($m->waste) }} waste
                                        @if((float) $m->transit_loss > 0)<span class="subtext">{{ App\Support\Format::qty($m->transit_loss) }} kurang transit</span>@endif
                                        @if($m->transit_waste > 0)<span class="subtext">({{ App\Support\Format::qty($m->transit_waste) }} waste transit)</span>@endif
                                    </td>
                                    <td class="text-right">{{ App\Support\Format::qty($m->returned) }}</td>
                                    <td class="text-right">
                                        <strong class="{{ $m->unreconciled != 0 ? 'text-red' : '' }}">{{ App\Support\Format::qty($m->unreconciled) }} belum direkonsiliasi</strong>
                                        <span class="subtext">{{ App\Support\Format::qty($m->consumed - $m->initial) }} terhadap awal</span>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if($work->status !== 'closed')
                        <div class="panel-body">
                            @foreach($work->materials as $m)
                                @can('warehouse.execute')
                                    @if(($m->initial_remaining > 0 && ! $held) || $m->unreconciled > 0)
                                        <details class="accordion">
                                            <summary>{{ $m->item->name }} · Serahkan / terima sisa fisik langsung</summary>
                                            <div class="accordion-content">
                                                @if($m->initial_remaining > 0 && ! $held)
                                                    @include('warehouse.material-issue', ['issueUrl' => route('warehouse.material', [$m, 'issue']), 'quantity' => $m->initial_remaining, 'item' => $m->item])
                                                @endif
                                                @if($m->unreconciled > 0)
                                                    <form method="post" action="{{ route('warehouse.material', [$m, 'return']) }}" class="compact-form section-gap" data-confirm="Konfirmasi sisa bahan telah diterima dan layak kembali ke stok?">
                                                        <x-token/>
                                                        <x-field label="Sisa diterima ({{ $m->item->unit }})" name="quantity" type="number" step="0.001" min="0.001" :max="$m->unreconciled" :required="true"/>
                                                        <x-field label="Hasil pemeriksaan &amp; catatan" name="notes" :required="true"/>
                                                        <button class="btn btn-outline full-width">Terima sisa bahan</button>
                                                    </form>
                                                @endif
                                            </div>
                                        </details>
                                    @endif
                                @endcan
                                @can('production.operate')
                                    @if($m->issued > 0)
                                        <details class="accordion">
                                            <summary>{{ $m->item->name }} · Catat pemakaian &amp; waste aktual</summary>
                                            <form method="post" action="{{ route('materials.reconcile', $m) }}" class="accordion-content compact-form">
                                                <x-token/>
                                                <x-field label="Total terpakai ({{ $m->item->unit }})" name="consumed" type="number" step="0.001" min="0" :value="$m->consumed" :required="true"/>
                                                <x-field label="Total waste / rusak ({{ $m->item->unit }})" name="waste" type="number" step="0.001" :min="$m->transit_waste" :value="$m->waste" :hint="$m->transit_waste > 0 ? 'Termasuk '.App\Support\Format::qty($m->transit_waste).' waste transit STB.' : null" :required="true"/>
                                                <div class="full-width"><button class="btn btn-primary full-width">Simpan realisasi kumulatif</button></div>
                                            </form>
                                        </details>
                                    @endif
                                @endcan
                            @endforeach
                        </div>
                    @endif
                </section>
            @endunless

            @can('production.view')
                <section class="panel" id="jejak-produksi">
                    <div class="panel-header"><h2>Jejak audit produksi</h2></div>
                    <div class="panel-body"><x-timeline :events="$events"/></div>
                </section>
            @endcan
        </div>
    </div>

    <aside class="detail-stack">
        <section class="form-panel">
            <h3>Status ringkas pekerjaan</h3>
            <dl class="detail-overview" style="margin-top:12px">
                <div><dt>Tahap selesai</dt><dd>{{ $work->stages->filter(fn ($s) => $s->passed > 0)->count() }} / {{ $work->stages->count() }}</dd></div>
                <div><dt>Selisih bahan</dt><dd>{{ $unreconciledCount }} item</dd></div>
            </dl>
            <div class="heading-actions section-gap">
                @can('production.manage')
                    @if($work->status !== 'closed' && ! $held)
                        <a class="btn btn-outline btn-sm" href="#bahan-tambahan">Minta bahan tambahan</a>
                    @endif
                @endcan
                @if($work->status !== 'closed' && $work->final_passed > $work->received && auth()->user()->can('warehouse.execute'))
                    <a class="btn btn-primary btn-sm" href="#terima-hasil">Terima hasil produksi</a>
                @endif
            </div>
        </section>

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
                    @can('order.read', $order)
                        <a class="btn btn-primary section-gap" href="{{ route('orders.show', $order) }}#pengiriman">Buka pengiriman</a>
                    @endcan
                @else
                    <p class="subtext section-gap">Gudang memproses pengiriman dari pesanan {{ $order->number }}. Produksi tidak mengelola bukti bayar maupun penagihan.</p>
                @endcan
            </section>
        @endif

        @if($work->status !== 'closed')
            @can('production.manage')
                <section class="form-panel" id="penutupan-spk">
                    <h3>Penutupan SPK</h3>
                    @if($unreconciledCount > 0)
                        <p class="subtext section-gap">Masih ada {{ $unreconciledCount }} bahan dengan selisih rekonsiliasi. Operator mencatat pemakaian &amp; waste, lalu Gudang menerima sisa fisik melalui SRB atau formulir langsung.</p>
                        <a class="btn-link section-gap" href="#realisasi-bahan">Periksa tabel rekonsiliasi <x-icon name="arrow"/></a>
                    @elseif($openSrbCount > 0)
                        <p class="subtext section-gap">Masih ada {{ $openSrbCount }} dokumen SRB menunggu konfirmasi fisik Gudang atau pembatalan.</p>
                        <a class="btn-link section-gap" href="#pengembalian-sisa-bahan">Lihat dokumen SRB <x-icon name="arrow"/></a>
                    @elseif($work->final_passed != $work->received)
                        <p class="subtext section-gap">Masih ada {{ $work->final_passed - $work->received }} pcs lolos final yang belum diterima Gudang.</p>
                        <a class="btn-link section-gap" href="#serah-hasil">Lihat dokumen STH <x-icon name="arrow"/></a>
                    @else
                        <p class="subtext section-gap">Seluruh hasil lolos sudah diterima Gudang dan bahan telah direkonsiliasi.</p>
                        <button type="button" class="btn btn-primary section-gap" data-dialog-open="close-work-dialog">Tutup SPK</button>
                        <x-dialog id="close-work-dialog" title="Tutup SPK {{ $work->number }}">
                            <form method="post" action="{{ route('production.close', $work) }}" class="form-stack" data-confirm="Tutup SPK setelah QC, penerimaan, dan rekonsiliasi bahan selesai?">
                                <x-token/>
                                <input type="hidden" name="_dialog" value="close-work-dialog">
                                @if($work->received < $work->quantity && ! $held)
                                    <div class="inline-note">
                                        <strong>Hasil diterima ({{ $work->received }} pcs) di bawah target ({{ $work->quantity }} pcs).</strong>
                                        <label class="checkbox section-gap">
                                            <input type="checkbox" name="allow_shortage" value="1" required @checked(old('allow_shortage'))>
                                            Setujui penutupan dengan kekurangan {{ $work->quantity - $work->received }} pcs untuk ditindaklanjuti
                                        </label>
                                    </div>
                                @endif
                                <x-field label="Catatan penyelesaian / alasan penutupan" name="reason" type="textarea" minlength="5" :dialog="'close-work-dialog'" :required="true"/>
                                <x-dialog-actions>
                                    <button class="btn btn-primary">Konfirmasi tutup SPK</button>
                                </x-dialog-actions>
                            </form>
                        </x-dialog>
                    @endif
                </section>
            @endcan
        @else
            <section class="form-panel">
                <h3>SPK ditutup</h3>
                <p class="muted section-gap"><small>{{ $work->closing_reason }}</small></p>
            </section>
        @endif
    </aside>
</div>
@endsection

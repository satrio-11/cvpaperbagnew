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
    $workDueAlert = App\Support\DeadlineAlert::forDate($work->due_date, $work->status === 'closed');
    $matDueAlert = $work->status === 'materials' ? App\Support\DeadlineAlert::forDate($work->scheduleSlot?->material_due_date, false, 'Bahan') : null;

    $transfersForGuide = $work->materialTransfers->loadMissing('lines.requirement.item', 'lines.receipts');
    $firstPendingStb = $transfersForGuide->first(fn ($t) => $t->issued_at && ! $t->cancelled_at && $t->lines->contains(fn ($l) => $l->remaining > 0));
    $transitShortfallsGuide = $work->materials->filter(fn ($m) => $m->transit_shortfall > 0);
    $handoversForGuide = $work->outputHandovers->loadMissing('receipts');
    $submittedTotalGuide = (int) $handoversForGuide->sum('quantity');
    $handoverAvailableGuide = max(0, $work->final_passed - max($submittedTotalGuide, $work->received));
    $pendingSthUnitsGuide = max(0, $work->final_passed - $work->received);
    $canOperateWork = auth()->user()->can('production.operate') && $work->operator_id === auth()->id();
    $canReceiveStb = auth()->user()->can('production.manage') || $canOperateWork;

    $activeStage = null;
    if ($work->status !== 'closed' && $materialsReady && ! $held) {
        $activeStage = $work->stages->sortBy('position')->first(function ($st) use ($work) {
            if (! $st->started_at) {
                return true;
            }
            $cap = $st->position === 1 && ! $work->replacementMaterialsReady() ? $work->quantity : $work->stageCapacity($st);
            if ($st->requires_qc) {
                return $st->remainingFresh($cap) > 0
                    || $st->pending > 0
                    || $st->submissions->contains(fn ($sub) => $sub->availableForRework() > 0)
                    || $st->submissions->sum('scrap_proposed') > 0;
            }

            return $st->passed < $cap;
        });
    }

    $defaultTab = $work->status === 'materials' && auth()->user()->can('transfers.view')
        ? 'tab-materials'
        : (auth()->user()->can('production.view') ? 'tab-stages' : ($work->final_passed > $work->received ? 'tab-qc-sth' : 'tab-materials'));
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
            @if($held)<x-badge value="Ditahan revisi pesanan" tone="red"/>@endif
        </div>
        <p>{{ $work->productionRequest->item->name }} · {{ $isCustom ? 'Custom' : 'Restock' }}
            @if($order)
                · Pesanan {{ $order->number }}
            @endif
        </p>
    </div>
    <div class="heading-actions">
        @if($order)
            @can('order.read', $order)
                @if(auth()->user()->can('production.manage') && ! auth()->user()->can('sales.private'))
                    <a class="btn btn-outline" href="{{ route('production.need', $work->productionRequest) }}"><x-icon name="link"/>Kebutuhan {{ $work->productionRequest->number }}</a>
                @else
                    <a class="btn btn-outline" href="{{ route('orders.show', $order) }}"><x-icon name="link"/>Pesanan {{ $order->number }}</a>
                @endif
            @endcan
        @endif
        @can('production.print')
            <a class="btn btn-outline" href="{{ route('documents.show', ['work', $work->id]) }}" target="_blank" rel="noopener"><x-icon name="print"/>Cetak SPK</a>
            <a class="btn btn-outline" href="{{ route('documents.show', ['work', $work->id, 'pdf' => 1]) }}"><x-icon name="download"/>Unduh PDF</a>
        @endcan
    </div>
</div>

{{-- Kartu Ringkasan Horizontal --}}
<div class="summary-strip section-gap" aria-label="Ringkasan SPK">
    <div class="summary-kpi">
        <small>Target SPK</small>
        <strong>{{ $work->quantity }} pcs</strong>
        @if($work->replacement_quantity > 0)<span class="subtext">+{{ $work->replacement_quantity }} pengganti</span>@endif
    </div>
    <div class="summary-kpi">
        <small>Lolos QC Final</small>
        <strong>{{ $work->final_passed }} / {{ $work->quantity }} pcs</strong>
        @if($pendingQcTotal > 0 || $reworkTotal > 0)
            <span class="subtext">{{ $pendingQcTotal }} antrean QC · {{ $reworkTotal }} rework</span>
        @elseif($work->scrapped > 0)
            <span class="subtext text-red">{{ $work->scrapped }} rusak permanen</span>
        @else
            <span class="subtext">Titik akhir sebelum packing</span>
        @endif
    </div>
    <div class="summary-kpi">
        <small>Diterima Gudang</small>
        <strong>{{ $work->received }} pcs</strong>
        <span class="subtext">Sisa serah: {{ max(0, $work->final_passed - $work->received) }} pcs</span>
    </div>
    <div class="summary-kpi">
        <small>Jadwal Pelaksanaan</small>
        <strong>{{ $work->start_date->translatedFormat('d M') }} – {{ $work->due_date->translatedFormat('d M Y') }}</strong>
        @if($work->scheduleSlot?->resource)<span class="subtext">{{ $work->scheduleSlot->resource->name }}</span>@endif
        @if($workDueAlert)<span class="subtext"><x-badge :value="$workDueAlert['text']" :tone="$workDueAlert['tone']"/></span>@endif
        @if($matDueAlert)<span class="subtext"><x-badge :value="$matDueAlert['text']" :tone="$matDueAlert['tone']"/></span>@endif
    </div>
    <div class="summary-kpi">
        <small>Operator &amp; Rekonsiliasi</small>
        <strong>{{ $work->operator->name }}</strong>
        <span class="subtext">{{ $unreconciledCount > 0 ? $unreconciledCount.' bahan berselisih' : 'Rekonsiliasi seimbang' }}</span>
    </div>
</div>

{{-- Banner "Langkah Berikutnya" (Guided Next-Action Bar) --}}
@php
    $guideTone = 'is-ready';
    if ($work->status === 'closed') {
        $guideTone = 'is-complete';
    } elseif ($held || $transitShortfallsGuide->isNotEmpty() || $scrapProposedTotal > 0) {
        $guideTone = 'is-warning';
    } elseif ($work->status === 'materials' && ! $firstPendingStb) {
        $guideTone = 'is-waiting';
    } elseif ($handoverAvailableGuide > 0 || ($work->final_passed == $work->received && $work->received > 0 && $unreconciledCount === 0)) {
        $guideTone = 'is-complete';
    }
@endphp
<section class="next-action-bar {{ $guideTone }} section-gap" id="langkah-berikutnya" aria-label="Langkah berikutnya">
    @if($work->status === 'closed')
        <div class="next-action-copy">
            <span class="stat-icon tone-green"><x-icon name="check"/></span>
            <div>
                <strong>SPK Selesai dan Telah Ditutup</strong>
                <p>{{ $work->closing_reason }}</p>
            </div>
        </div>
        <div class="next-action-buttons">
            <a class="btn btn-outline btn-sm" href="#realisasi-bahan">Lihat Rekonsiliasi</a>
        </div>
    @elseif($held)
        <div class="next-action-copy">
            <span class="stat-icon tone-red"><x-icon name="clock"/></span>
            <div>
                <strong>SPK Ditahan Sementara oleh Revisi Pesanan</strong>
                <p>Pekerjaan baru dan pengeluaran bahan ditahan hingga revisi pesanan Custom {{ $order?->number }} diputuskan Kepala Produksi.</p>
            </div>
        </div>
        @if($order)
            @can('order.read', $order)
                <div class="next-action-buttons">
                    <a class="btn btn-primary" href="{{ auth()->user()->can('production.manage') && ! auth()->user()->can('sales.private') ? route('production.need', $work->productionRequest) : route('orders.show', $order) }}">Tinjau Revisi Pesanan</a>
                </div>
            @endcan
        @endif
    @elseif($transitShortfallsGuide->isNotEmpty())
        <div class="next-action-copy">
            <span class="stat-icon tone-red"><x-icon name="box"/></span>
            <div>
                <strong>Kekurangan bahan akibat selisih transit — ajukan bahan pengganti ke Gudang.</strong>
                <p>SPK tetap tertahan di status Menunggu bahan sampai bahan pengganti transit dikeluarkan Gudang dan diterima fisik Produksi.</p>
            </div>
        </div>
        <div class="next-action-buttons">
            @can('production.manage')
                <button type="button" class="btn btn-primary" data-dialog-open="dialog-request-addition" data-preset-reason="transit">Ajukan Bahan Pengganti (Transit)</button>
            @endcan
            <a class="btn btn-outline" href="#penerimaan-bahan">Lihat Status Bahan</a>
        </div>
    @elseif($firstPendingStb)
        <div class="next-action-copy">
            <span class="stat-icon tone-blue"><x-icon name="clipboard"/></span>
            <div>
                <strong>Bahan telah dikirim Gudang ({{ $firstPendingStb->number }}) — konfirmasi terima fisik sebelum produksi dimulai.</strong>
                <p>Periksa tanda tangan petugas Gudang dan konfirmasi jumlah fisik yang tiba agar tahap pertama dapat dibuka.</p>
            </div>
        </div>
        <div class="next-action-buttons">
            @if($canReceiveStb)
                <button type="button" class="btn btn-primary" data-dialog-open="dialog-stb-receive-{{ $firstPendingStb->id }}">Terima Bahan (STB)</button>
            @endif
            <a class="btn btn-outline" href="#penerimaan-bahan">Lihat Status Bahan</a>
        </div>
    @elseif($work->status === 'materials')
        <div class="next-action-copy">
            <span class="stat-icon tone-yellow"><x-icon name="box"/></span>
            <div>
                <strong>Kebutuhan bahan awal sudah otomatis masuk ke antrean Gudang saat SPK terbit. Menunggu Gudang mengirim bahan (STB).</strong>
                <p>Setelah Gudang mengeluarkan dokumen STB, konfirmasi terima fisik dilakukan di tab Bahan &amp; Gudang.</p>
            </div>
        </div>
        <div class="next-action-buttons">
            @can('warehouse.execute')
                @if($work->materials->contains(fn ($m) => $m->initial_remaining > 0))
                    <button type="button" class="btn btn-primary" data-dialog-open="dialog-prepare-stb">Siapkan Bahan Awal (STB)</button>
                @endif
                @if($firstPrepared = $transfersForGuide->first(fn ($t) => ! $t->issued_at && ! $t->cancelled_at))
                    <a class="btn btn-primary" href="{{ route('transfers.show', $firstPrepared) }}">Kirim STB {{ $firstPrepared->number }}</a>
                @endif
            @endcan
            @can('production.manage')
                <button type="button" class="btn btn-outline" data-dialog-open="dialog-request-addition">Ajukan Bahan Tambahan ke Gudang</button>
            @endcan
            <a class="btn btn-outline" href="#penerimaan-bahan">Lihat Status Bahan</a>
        </div>
    @elseif($handoverAvailableGuide > 0 && auth()->user()->canAny(['production.manage', 'production.operate']))
        <div class="next-action-copy">
            <span class="stat-icon tone-green"><x-icon name="check"/></span>
            <div>
                <strong>Hasil lolos QC final siap diserahkan ke Gudang ({{ $handoverAvailableGuide }} pcs).</strong>
                <p>Terbitkan dokumen Serah Terima Hasil (STH) agar Gudang dapat mencatat penerimaan fisik ke persediaan.</p>
            </div>
        </div>
        <div class="next-action-buttons">
            <button type="button" class="btn btn-primary" data-dialog-open="dialog-create-sth">Serahkan Hasil Jadi (STH) ke Gudang</button>
            <a class="btn btn-outline" href="#serah-hasil">Lihat STH</a>
        </div>
    @elseif($pendingSthUnitsGuide > 0 && auth()->user()->can('warehouse.execute'))
        <div class="next-action-copy">
            <span class="stat-icon tone-blue"><x-icon name="box"/></span>
            <div>
                <strong>Hasil jadi lolos QC final menunggu penerimaan Gudang ({{ $pendingSthUnitsGuide }} pcs).</strong>
                <p>Konfirmasi penerimaan fisik pada dokumen STH untuk menambah persediaan atau alokasi pesanan Custom.</p>
            </div>
        </div>
        <div class="next-action-buttons">
            <button type="button" class="btn btn-primary" data-dialog-open="dialog-receive-sth">Konfirmasi Terima Hasil (STH)</button>
        </div>
    @elseif($work->final_passed > 0 && $work->final_passed == $work->received && $unreconciledCount === 0 && $openSrbCount === 0 && $pendingQcTotal === 0 && $reworkTotal === 0 && $scrapProposedTotal === 0 && auth()->user()->can('production.manage'))
        <div class="next-action-copy">
            <span class="stat-icon tone-green"><x-icon name="check"/></span>
            <div>
                <strong>Seluruh hasil sudah diterima Gudang &amp; bahan siap direkonsiliasi.</strong>
                <p>Periksa ringkasan akhir dan tutup SPK {{ $work->number }}.</p>
            </div>
        </div>
        <div class="next-action-buttons">
            <button type="button" class="btn btn-primary" data-dialog-open="close-work-dialog">Rekonsiliasi &amp; Tutup SPK</button>
            <a class="btn btn-outline" href="#realisasi-bahan">Periksa Rekonsiliasi</a>
        </div>
    @elseif($activeStage)
        @php
            $actCap = $activeStage->position === 1 && ! $work->replacementMaterialsReady() ? $work->quantity : $work->stageCapacity($activeStage);
            $actFresh = $activeStage->remainingFresh($actCap);
            $actReworks = $activeStage->submissions->filter(fn ($sub) => $sub->availableForRework() > 0);
        @endphp
        <div class="next-action-copy">
            <span class="stat-icon tone-purple"><x-icon name="factory"/></span>
            <div>
                <strong>Tahap Aktif: {{ $activeStage->position }}. {{ $activeStage->name }}</strong>
                <p>
                    @if(! $activeStage->started_at)
                        Tahap siap dimulai oleh Operator {{ $work->operator->name }}.
                    @elseif($activeStage->submissions->sum('scrap_proposed') > 0)
                        Ada {{ $activeStage->submissions->sum('scrap_proposed') }} pcs usulan rusak permanen menunggu keputusan Kepala Produksi.
                    @elseif($activeStage->pending > 0)
                        Ada {{ $activeStage->pending }} pcs dalam antrean pemeriksaan Staf QC.
                    @elseif($actReworks->isNotEmpty())
                        Ada {{ $actReworks->sum(fn ($s) => $s->availableForRework()) }} pcs perbaikan (rework) siap dikerjakan ulang Operator.
                    @elseif($actFresh > 0)
                        Tersedia {{ $actFresh }} pcs siap {{ $activeStage->requires_qc ? 'dikirim ke pemeriksaan QC' : 'dicatat sebagai hasil tahap Non-QC' }}.
                    @else
                        Pantau progres tahap produksi dan log kerja harian.
                    @endif
                </p>
            </div>
        </div>
        <div class="next-action-buttons">
            @if($canOperateWork && ! $activeStage->started_at && $actCap > 0)
                <button type="button" class="btn btn-primary" data-dialog-open="stage-start-dialog-{{ $activeStage->id }}">Mulai Tahap</button>
            @elseif($canOperateWork && $activeStage->started_at && ($actFresh > 0 || $actReworks->isNotEmpty()))
                <button type="button" class="btn btn-primary" data-dialog-open="stage-submit-dialog-{{ $activeStage->id }}">
                    {{ $activeStage->requires_qc ? 'Kirim Hasil ke QC' : 'Catat Hasil Tahap' }}
                </button>
            @elseif(auth()->user()->can('quality.manage') && $activeStage->pending > 0)
                <a class="btn btn-primary" href="{{ route('quality.index') }}">Periksa Antrean QC</a>
            @elseif(auth()->user()->can('production.manage') && $scrapProposedTotal > 0)
                <a class="btn btn-danger" href="#tahap-{{ $activeStage->id }}">Putuskan Usulan Rusak</a>
            @else
                <a class="btn btn-outline" href="#tahap-{{ $activeStage->id }}">Buka Tahap Aktif</a>
            @endif
        </div>
    @else
        <div class="next-action-copy">
            <span class="stat-icon tone-blue"><x-icon name="clipboard"/></span>
            <div>
                <strong>SPK {{ $work->number }} · {{ $work->label }}</strong>
                <p>Lanjutkan pencatatan realisasi pemakaian bahan oleh Operator atau pengembalian sisa bahan (SRB) ke Gudang sebelum menutup SPK.</p>
            </div>
        </div>
        <div class="next-action-buttons">
            <a class="btn btn-outline" href="#realisasi-bahan">Lihat Rekonsiliasi Bahan</a>
        </div>
    @endif
</section>

{{-- 4 Tab Logis Detail SPK --}}
<nav class="work-tabs section-gap" data-work-tabs data-default-tab="{{ $defaultTab }}" aria-label="Kelompok panel kerja SPK">
    @can('production.view')
        <button type="button" class="work-tab" data-tab-target="tab-stages">1. Kerja &amp; Tahap</button>
    @endcan
    @if(auth()->user()->canAny(['transfers.view', 'production.manage']))
        <button type="button" class="work-tab" data-tab-target="tab-materials">2. Bahan &amp; Gudang</button>
    @endif
    <button type="button" class="work-tab" data-tab-target="tab-qc-sth">3. Mutu (QC) &amp; Hasil Jadi (STH)</button>
    <button type="button" class="work-tab" data-tab-target="tab-reconcile">4. Desain, Rekonsiliasi &amp; Tutup SPK</button>
</nav>

<div class="detail-layout production-detail section-gap">
    {{-- TAB 1: Tahap & Progres --}}
    @can('production.view')
        <div class="work-group-stack" data-work-group="tab-stages">
            <section class="panel" id="tahap-produksi">
                <div class="panel-header">
                    <div>
                        <h2>Tahap produksi &amp; pemeriksaan</h2>
                        <p>Potong &amp; Cetak bersifat Non-QC (Catat hasil tahap). Finishing pelipat, Finishing penali, dan Sebelum packing adalah 3 titik QC wajib.</p>
                    </div>
                    <span class="count-pill">{{ $work->stages->filter(fn ($s) => $s->passed > 0)->count() }} / {{ $work->stages->count() }} berjalan/lulus</span>
                </div>
                <div class="panel-body form-stack">
                    @foreach($work->stages as $stage)
                        @php
                            $qcPos = $stage->requires_qc ? ($qcStages->search(fn ($q) => $q->id === $stage->id) + 1) : null;
                            $capacity = $stage->position === 1 && ! $work->replacementMaterialsReady() ? $work->quantity : $work->stageCapacity($stage);
                            $fresh = $stage->remainingFresh($capacity);
                            $reworks = $stage->submissions->filter(fn ($submission) => $submission->availableForRework() > 0);
                        @endphp
                        <article class="stage-card" data-qc-required="{{ $stage->requires_qc ? 'true' : 'false' }}" id="tahap-{{ $stage->id }}">
                            <div class="stage-heading">
                                <h3><span>{{ $stage->position }}</span>{{ $stage->name }}</h3>
                                <div class="stage-head-right">
                                    @if($stage->requires_qc)
                                        <span class="tag tag-qc-checkpoint">Titik QC {{ $qcPos }}/{{ $qcTotal }} · {{ $stage->is_final ? 'QC FINAL' : 'QC Wajib' }}</span>
                                    @else
                                        <span class="tag tag-non-qc">Non-QC · Catat hasil tahap</span>
                                    @endif
                                    @if($stage->started_at)
                                        <span class="badge badge-blue">Mulai {{ $stage->started_at->format('d/m H:i') }}</span>
                                    @else
                                        <span class="badge badge-gray">Belum mulai</span>
                                    @endif
                                </div>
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
                                        <p class="subtext">Terkunci: Menunggu Gudang menyerahkan seluruh bahan awal dan Produksi mengonfirmasi penerimaan STB.</p>
                                    @elseif($capacity === 0)
                                        <p class="subtext">Menunggu hasil lolos dari tahap sebelumnya.</p>
                                    @elseif(! $stage->started_at)
                                        @can('production.operate')
                                            <div class="stage-action-bar">
                                                <button type="button" class="btn btn-primary btn-sm" data-dialog-open="stage-start-dialog-{{ $stage->id }}">Mulai tahap</button>
                                            </div>
                                            <x-dialog :id="'stage-start-dialog-'.$stage->id" :title="'Mulai tahap · '.$stage->name">
                                                <form method="post" action="{{ route('stages.action', [$stage, 'start']) }}" class="form-stack">
                                                    <x-token/>
                                                    <input type="hidden" name="_dialog" value="stage-start-dialog-{{ $stage->id }}">
                                                    <x-field label="Hambatan / catatan awal (opsional)" name="obstacle" type="textarea" :dialog="'stage-start-dialog-'.$stage->id"/>
                                                    <x-dialog-actions><button class="btn btn-primary">Mulai tahap sekarang</button></x-dialog-actions>
                                                </form>
                                            </x-dialog>
                                        @else
                                            <p class="subtext">Siap dimulai oleh {{ $work->operator->name }}.</p>
                                        @endcan
                                    @else
                                        @can('production.operate')
                                            <div class="stage-action-bar">
                                                @if($fresh > 0 || $reworks->isNotEmpty())
                                                    <button type="button" class="btn btn-primary btn-sm" data-dialog-open="stage-submit-dialog-{{ $stage->id }}">
                                                        {{ $stage->requires_qc ? 'Kirim hasil ke QC' : 'Catat hasil tahap' }}
                                                    </button>
                                                @endif
                                                <button type="button" class="btn btn-outline btn-sm" data-dialog-open="obstacle-dialog-{{ $stage->id }}">Catat / perbarui hambatan</button>
                                            </div>
                                            @if($fresh > 0 || $reworks->isNotEmpty())
                                                <x-dialog :id="'stage-submit-dialog-'.$stage->id" :title="($stage->requires_qc ? 'Kirim hasil ke QC · ' : 'Catat hasil tahap · ').$stage->name">
                                                    <form method="post" action="{{ route('stages.action', [$stage, 'submit']) }}" class="form-stack">
                                                        <x-token/>
                                                        <input type="hidden" name="_dialog" value="stage-submit-dialog-{{ $stage->id }}">
                                                        <div class="form-grid">
                                                            <x-field label="Sumber hasil" name="parent_id" :dialog="'stage-submit-dialog-'.$stage->id">
                                                                <select id="parent_id_{{ $stage->id }}" name="parent_id">
                                                                    @if($fresh > 0)<option value="">Hasil baru (maks. {{ $fresh }} pcs)</option>@endif
                                                                    @foreach($reworks as $submission)
                                                                        <option value="{{ $submission->id }}">Perbaikan hasil #{{ $submission->id }} (maks. {{ $submission->availableForRework() }} pcs)</option>
                                                                    @endforeach
                                                                </select>
                                                            </x-field>
                                                            <x-field :label="$stage->requires_qc ? 'Jumlah setoran QC (pcs)' : 'Jumlah hasil selesai (pcs)'" name="quantity" type="number" min="1" :dialog="'stage-submit-dialog-'.$stage->id" :required="true"/>
                                                        </div>
                                                        <x-field label="Catatan pekerjaan / tindakan perbaikan" name="notes" type="textarea" minlength="3" maxlength="2000" :dialog="'stage-submit-dialog-'.$stage->id" :required="true"/>
                                                        <x-dialog-actions>
                                                            <button class="btn btn-primary">{{ $stage->requires_qc ? 'Kirim hasil ke QC' : 'Catat hasil tahap' }}</button>
                                                        </x-dialog-actions>
                                                    </form>
                                                </x-dialog>
                                            @endif
                                            <x-dialog :id="'obstacle-dialog-'.$stage->id" :title="'Catat hambatan · '.$stage->name">
                                                <form method="post" action="{{ route('stages.action', [$stage, 'start']) }}" class="form-stack">
                                                    <x-token/>
                                                    <input type="hidden" name="_dialog" value="obstacle-dialog-{{ $stage->id }}">
                                                    <x-field label="Deskripsi hambatan / catatan tahap" name="obstacle" type="textarea" :value="$stage->obstacle" :dialog="'obstacle-dialog-'.$stage->id"/>
                                                    <x-dialog-actions><button class="btn btn-primary">Simpan hambatan</button></x-dialog-actions>
                                                </form>
                                            </x-dialog>
                                        @elseif($fresh > 0 || $reworks->isNotEmpty())
                                            <p class="subtext">Menunggu {{ $work->operator->name }} mengirim {{ $reworks->isNotEmpty() ? 'perbaikan atau hasil tahap ini' : 'hasil tahap ini' }}.</p>
                                        @endcan
                                    @endif
                                @endif

                                @foreach($stage->submissions as $submission)
                                    <details class="accordion" style="margin-top:10px" @if(auth()->user()->can('quality.manage') && $submission->reviewed < $submission->quantity) open @endif>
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
                                                    <div class="stage-action-bar">
                                                        @if($stage->requires_qc && $submission->reviewed < $submission->quantity)
                                                            <button type="button" class="btn btn-primary btn-sm" data-dialog-open="inspect-dialog-{{ $submission->id }}">Periksa QC ({{ $submission->quantity - $submission->reviewed }} pcs)</button>
                                                        @endif
                                                        @if($submission->availableForRework() > 0)
                                                            <button type="button" class="btn btn-danger btn-sm" data-dialog-open="propose-scrap-dialog-{{ $submission->id }}">Usulkan rusak permanen ({{ $submission->availableForRework() }} pcs)</button>
                                                        @endif
                                                    </div>
                                                    @if($stage->requires_qc && $submission->reviewed < $submission->quantity)
                                                        <x-dialog :id="'inspect-dialog-'.$submission->id" :title="'Pemeriksaan QC #'.$submission->id.' · '.$stage->name">
                                                            @include('production.quality-form')
                                                        </x-dialog>
                                                    @endif
                                                    @if($submission->availableForRework() > 0)
                                                        <x-dialog :id="'propose-scrap-dialog-'.$submission->id" :title="'Usulkan Rusak Permanen · Setoran #'.$submission->id">
                                                            <form method="post" class="form-stack" action="{{ route('quality.action', [$submission, 'propose']) }}">
                                                                <x-token/>
                                                                <input type="hidden" name="_dialog" value="propose-scrap-dialog-{{ $submission->id }}">
                                                                <x-field label="Usulan rusak permanen (pcs)" name="quantity" type="number" min="1" :max="$submission->availableForRework()" :dialog="'propose-scrap-dialog-'.$submission->id" :required="true"/>
                                                                <x-field label="Alasan tidak dapat diperbaiki" name="reason" type="textarea" minlength="5" :dialog="'propose-scrap-dialog-'.$submission->id" :required="true"/>
                                                                <x-dialog-actions><button class="btn btn-danger">Kirim usulan ke Kepala Produksi</button></x-dialog-actions>
                                                            </form>
                                                        </x-dialog>
                                                    @endif
                                                @endcan
                                                @can('production.manage')
                                                    @if($submission->scrap_proposed > 0)
                                                        @php $scrapDialogId = 'scrap-decide-dialog-'.$submission->id; @endphp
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
                </div>
            </section>

            @include('production.daily-logs')
        </div>
    @endcan

    {{-- TAB 2: Bahan & Gudang --}}
    @if(auth()->user()->canAny(['transfers.view', 'production.manage']))
        <div class="work-group-stack" data-work-group="tab-materials">
            @can('transfers.view')
                @include('production.material-handover')
            @endcan
            @unless(auth()->user()->can('quality.manage'))
                @include('production.material-additions')
            @endunless
        </div>
    @endif

    {{-- TAB 3: Mutu (QC) & Hasil Jadi (STH) --}}
    <div class="work-group-stack" data-work-group="tab-qc-sth">
        @can('production.view')
            <section class="panel" id="ringkasan-qc">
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
                        @php
                            $qcRows = $work->stages->where('requires_qc', true)->flatMap(fn ($s) => $s->submissions->map(fn ($sub) => ['stage' => $s, 'sub' => $sub]))->sortByDesc(fn ($row) => $row['sub']->id);
                        @endphp
                        @forelse($qcRows as $row)
                            @php
                                $s = $row['stage'];
                                $sub = $row['sub'];
                            @endphp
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

        @include('production.output-handover')
    </div>

    {{-- TAB 4: Desain, Rekonsiliasi & Tutup SPK --}}
    <div class="work-group-stack" data-work-group="tab-reconcile" id="ringkasan-desain">
        @can('production.view')
            @if($isCustom && ($work->agreement || $order?->draft_design_path || $order?->specification))
                @include('production.design-preview', [
                    'agreement' => $work->agreement,
                    'order' => $order,
                    'title' => 'Spesifikasi & pratinjau desain Custom',
                    'qualityStandard' => $work->quality_standard,
                ])
            @else
                <div class="inline-note"><strong>Standar mutu SPK:</strong> {{ $work->quality_standard }}</div>
            @endif
        @endcan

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
                                @if($work->status !== 'closed')
                                    <th class="text-right">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                        @foreach($work->materials as $m)
                            @php
                                $additional = round($m->quantity - $m->initial, 3);
                            @endphp
                            <tr>
                                <td>
                                    @can('warehouse.view')
                                        <a class="document-link" href="{{ route('inventory.show', $m->item) }}">{{ $m->item->name }}</a>
                                    @else
                                        <strong>{{ $m->item->name }}</strong>
                                    @endcan
                                    <span class="subtext">Bebas {{ App\Support\Format::qty($m->item->available) }} {{ $m->item->unit }}</span>
                                    @if($purchasePlans->has($m->item_id) && $work->status !== 'closed' && $m->quantity > $m->issued)
                                        @php $supply = $purchasePlans->get($m->item_id); @endphp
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
                                    <strong class="{{ $m->unreconciled != 0 ? 'text-red' : '' }}">{{ App\Support\Format::qty($m->unreconciled) }}</strong>
                                    <span class="subtext">{{ App\Support\Format::qty($m->consumed - $m->initial) }} terhadap awal</span>
                                </td>
                                @if($work->status !== 'closed')
                                    <td class="text-right">
                                        <div class="table-actions">
                                            @can('production.operate')
                                                @if($m->issued > 0)
                                                    <button type="button" class="btn btn-primary btn-sm" data-dialog-open="reconcile-dialog-{{ $m->id }}">Catat pemakaian</button>
                                                @endif
                                            @endcan
                                            @can('warehouse.execute')
                                                @if(($m->initial_remaining > 0 && ! $held) || $m->unreconciled > 0)
                                                    <button type="button" class="btn btn-outline btn-sm" data-dialog-open="wh-mat-dialog-{{ $m->id }}">Kelola fisik</button>
                                                @endif
                                            @endcan
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>

                @if($work->status !== 'closed')
                    @foreach($work->materials as $m)
                        @can('production.operate')
                            @if($m->issued > 0)
                                <x-dialog :id="'reconcile-dialog-'.$m->id" :title="'Realisasi Pemakaian · '.$m->item->name">
                                    <form method="post" action="{{ route('materials.reconcile', $m) }}" class="form-stack">
                                        <x-token/>
                                        <input type="hidden" name="_dialog" value="reconcile-dialog-{{ $m->id }}">
                                        <p class="inline-note">Diserahkan ke SPK: <strong>{{ App\Support\Format::qty($m->issued) }} {{ $m->item->unit }}</strong>. Catat total pemakaian dan waste kumulatif.</p>
                                        <div class="form-grid">
                                            <x-field label="Total terpakai ({{ $m->item->unit }})" name="consumed" type="number" step="0.001" min="0" :value="$m->consumed" :dialog="'reconcile-dialog-'.$m->id" :required="true"/>
                                            <x-field label="Total waste / rusak ({{ $m->item->unit }})" name="waste" type="number" step="0.001" :min="$m->transit_waste" :value="$m->waste" :hint="$m->transit_waste > 0 ? 'Termasuk '.App\Support\Format::qty($m->transit_waste).' waste transit STB.' : null" :dialog="'reconcile-dialog-'.$m->id" :required="true"/>
                                        </div>
                                        <x-dialog-actions><button class="btn btn-primary">Simpan realisasi kumulatif</button></x-dialog-actions>
                                    </form>
                                </x-dialog>
                            @endif
                        @endcan
                        @can('warehouse.execute')
                            @if(($m->initial_remaining > 0 && ! $held) || $m->unreconciled > 0)
                                <x-dialog :id="'wh-mat-dialog-'.$m->id" :title="'Serah / Terima Sisa Langsung · '.$m->item->name">
                                    <div class="form-stack">
                                        @if($m->initial_remaining > 0 && ! $held)
                                            <div>
                                                <p class="subtext">Pengeluaran bahan awal langsung (sisa {{ App\Support\Format::qty($m->initial_remaining) }} {{ $m->item->unit }}):</p>
                                                @include('warehouse.material-issue', ['issueUrl' => route('warehouse.material', [$m, 'issue']), 'quantity' => $m->initial_remaining, 'item' => $m->item])
                                            </div>
                                        @endif
                                        @if($m->unreconciled > 0)
                                            <form method="post" action="{{ route('warehouse.material', [$m, 'return']) }}" class="form-stack" data-confirm="Konfirmasi sisa bahan telah diterima dan layak kembali ke stok?">
                                                <x-token/>
                                                <input type="hidden" name="_dialog" value="wh-mat-dialog-{{ $m->id }}">
                                                <div class="form-grid">
                                                    <x-field label="Sisa diterima ({{ $m->item->unit }})" name="quantity" type="number" step="0.001" min="0.001" :max="$m->unreconciled" :dialog="'wh-mat-dialog-'.$m->id" :required="true"/>
                                                    <x-field label="Hasil pemeriksaan &amp; catatan" name="notes" :dialog="'wh-mat-dialog-'.$m->id" :required="true"/>
                                                </div>
                                                <x-dialog-actions><button class="btn btn-outline">Terima sisa bahan</button></x-dialog-actions>
                                            </form>
                                        @endif
                                    </div>
                                </x-dialog>
                            @endif
                        @endcan
                    @endforeach
                @endif
            </section>
        @endunless

        <div @class(['balanced-pair' => $order && $work->received > 0])>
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
                        @endif
                    </section>
                @endcan
            @else
                <section class="form-panel" id="penutupan-spk">
                    <h3>SPK ditutup</h3>
                    <p class="muted section-gap"><small>{{ $work->closing_reason }}</small></p>
                </section>
            @endif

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
        </div>

        @can('production.view')
            <section class="panel" id="jejak-produksi">
                <div class="panel-header"><h2>Jejak audit produksi</h2></div>
                <div class="panel-body"><x-timeline :events="$events"/></div>
            </section>
        @endcan
    </div>
</div>

@if($work->status !== 'closed')
    @can('production.manage')
        @if($unreconciledCount === 0 && $openSrbCount === 0 && $work->final_passed == $work->received)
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
    @endcan
@endif
@endsection

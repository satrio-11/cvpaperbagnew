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
    $usageDue = $work->final_passed >= $work->quantity;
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
    $handoverAvailableGuide = $work->handover_available;
    $issuedPendingSthUnitsGuide = max(0, (int) $handoversForGuide->sum('remaining'));
    $latestPendingSthGuide = $handoversForGuide->first(fn ($h) => $h->remaining > 0);
    $pendingSthUnitsGuide = $work->isReadyForOutputHandover() ? max(0, $work->final_passed - $work->received) : 0;
    $canOperateWork = auth()->user()->can('production.operate') && $work->operator_id === auth()->id();
    $canIssueSthGuide = auth()->user()->can('production.manage') || $canOperateWork;
    $canReceiveStb = $canOperateWork;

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
            <x-badge :value="$work->label" :tone="$work->status_tone"/>
            @if($work->priority === 'high')<x-badge value="Prioritas tinggi" tone="red"/>@endif
            @if($held)<x-badge value="Ditahan revisi pesanan" tone="red"/>@endif
        </div>
        <p>{{ $work->productionRequest->item->name }} · {{ $isCustom ? 'Custom' : 'Restock' }}</p>
    </div>
    <div class="heading-actions">
        @if($order)
            @can('order.read', $order)
                @can('sales.private')
                    <a class="btn btn-outline" href="{{ route('orders.show', $order) }}"><x-icon name="link"/>Pesanan {{ $order->number }}</a>
                @endcan
            @endcan
        @endif
        @can('production.print')
            <a class="btn btn-outline" href="{{ route('documents.show', ['work', $work->id]) }}" target="_blank" rel="noopener"><x-icon name="print"/>Cetak SPK</a>
        @endcan
    </div>
</div>

{{-- Kartu Ringkasan Horizontal --}}
<div class="summary-strip section-gap" aria-label="Ringkasan SPK">
    <div class="summary-kpi">
        <small>Target</small>
        <strong>{{ $work->quantity }} pcs</strong>
        @if($work->replacement_quantity > 0)<span class="subtext">+{{ $work->replacement_quantity }} pengganti</span>@endif
    </div>
    <div class="summary-kpi">
        <small>Lolos QC</small>
        <strong>{{ $work->final_passed }} / {{ $work->quantity }} pcs</strong>
        @if($pendingQcTotal > 0 || $reworkTotal > 0)
            <span class="subtext">{{ $pendingQcTotal }} antrean · {{ $reworkTotal }} rework</span>
        @elseif($work->scrapped > 0)
            <span class="subtext text-red">{{ $work->scrapped }} rusak</span>
        @endif
    </div>
    <div class="summary-kpi">
        <small>Diterima Gudang</small>
        <strong>{{ $work->received }} pcs</strong>
        @if($work->final_passed > $work->received)
            <span class="subtext">Sisa {{ $work->final_passed - $work->received }} pcs</span>
        @endif
    </div>
    <div class="summary-kpi">
        <small>Jadwal</small>
        <strong class="tabular-nums" title="{{ App\Support\Format::dateRange($work->start_date, $work->due_date, true) }}">{{ App\Support\Format::dateRange($work->start_date, $work->due_date) }}</strong>
        @if($workDueAlert)<span class="subtext {{ $workDueAlert['tone'] === 'red' ? 'text-red' : '' }}">{{ $workDueAlert['text'] }}</span>@elseif($matDueAlert)<span class="subtext {{ $matDueAlert['tone'] === 'red' ? 'text-red' : '' }}">{{ $matDueAlert['text'] }}</span>@endif
    </div>
    <div class="summary-kpi">
        <small>Operator</small>
        <strong>{{ $work->operator->name }}</strong>
        @if($usageDue && $unreconciledCount > 0)<span class="subtext">{{ $unreconciledCount }} bahan belum dicatat</span>@endif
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
            <a class="btn btn-outline btn-sm" href="#realisasi-bahan">Lihat pemakaian bahan</a>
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
                <strong>Bahan dikirim Gudang ({{ $firstPendingStb->number }}@if($firstPendingStb->material_delivery_id && $firstPendingStb->delivery) · {{ $firstPendingStb->delivery->number }}@endif) — konfirmasi penerimaan fisik.</strong>
            </div>
        </div>
        <div class="next-action-buttons">
            @if($canReceiveStb)
                @if($firstPendingStb->material_delivery_id && $firstPendingStb->delivery)
                    <a class="btn btn-primary" href="{{ route('transfers.delivery', $firstPendingStb->delivery) }}#konfirmasi-penerimaan">Terima bahan</a>
                @else
                    <button type="button" class="btn btn-primary" data-dialog-open="dialog-stb-receive-{{ $firstPendingStb->id }}">Terima bahan</button>
                @endif
            @else
                <a class="btn btn-outline" href="{{ $firstPendingStb->material_delivery_id && $firstPendingStb->delivery ? route('transfers.delivery', $firstPendingStb->delivery) : route('transfers.show', $firstPendingStb) }}">Lihat detail</a>
            @endif
        </div>
    @elseif($work->status === 'materials')
        @php
            $scheduledDeliveryItem = App\Models\MaterialDeliveryItem::with('delivery')
                ->where('work_order_id', $work->id)
                ->whereHas('delivery', fn ($q) => $q->whereNull('dispatched_at')->whereNull('cancelled_at'))
                ->first();
        @endphp
        <div class="next-action-copy">
            <span class="stat-icon tone-yellow"><x-icon name="box"/></span>
            <div>
                <strong>Menunggu pengiriman bahan dari Gudang.</strong>
                @if($scheduledDeliveryItem?->delivery)
                    <p>Terjadwal diantar: <strong>{{ $scheduledDeliveryItem->delivery->number }}</strong> pada {{ $scheduledDeliveryItem->delivery->scheduled_date->translatedFormat('d M Y') }} {{ $scheduledDeliveryItem->delivery->scheduled_time }} WIB.</p>
                @endif
                @foreach($materialSupplyAlerts ?? [] as $supplyAlert)
                    <p class="text-red" style="margin-top:4px">{{ $supplyAlert['message'] }}</p>
                @endforeach
            </div>
        </div>
        @if($scheduledDeliveryItem?->delivery || (! empty($materialSupplyAlerts) && $work->scheduleSlot && auth()->user()->can('production.manage')))
            <div class="next-action-buttons">
                @if($scheduledDeliveryItem?->delivery)
                    <a class="btn btn-outline" href="{{ route('transfers.delivery', $scheduledDeliveryItem->delivery) }}">Lihat jadwal {{ $scheduledDeliveryItem->delivery->number }}</a>
                @endif
                @if(! empty($materialSupplyAlerts) && $work->scheduleSlot && auth()->user()->can('production.manage'))
                    <a class="btn btn-outline" href="{{ route('schedule.index') }}">Tinjau / ubah jadwal</a>
                @endif
            </div>
        @endif
        @can('warehouse.execute')
            @if($work->materials->contains(fn ($m) => $m->initial_remaining > 0) || $transfersForGuide->contains(fn ($t) => ! $t->issued_at && ! $t->cancelled_at))
                <div class="next-action-buttons">
                    @if($work->materials->contains(fn ($m) => $m->initial_remaining > 0))
                        <button type="button" class="btn btn-primary" data-dialog-open="dialog-prepare-stb">Siapkan bahan</button>
                    @endif
                    @if($firstPrepared = $transfersForGuide->first(fn ($t) => ! $t->issued_at && ! $t->cancelled_at))
                        <a class="btn btn-primary" href="{{ route('transfers.show', $firstPrepared) }}">Kirim {{ $firstPrepared->number }}</a>
                    @endif
                </div>
            @endif
        @endcan
    @elseif($work->unplanned_replacement > 0 && auth()->user()->can('production.manage'))
        <div class="next-action-copy">
            <span class="stat-icon tone-red"><x-icon name="tool"/></span>
            <div>
                <strong>Kekurangan target {{ $work->unplanned_replacement }} pcs akibat rusak permanen.</strong>
                <p>
                    @if($isCustom)
                        Pastikan target pelanggan {{ $work->quantity }} pcs terpenuhi lewat produksi pengganti pada SPK yang sama, atau selesaikan perubahan jumlah melalui kesepakatan pelanggan.
                    @else
                        Rencanakan produksi pengganti pada SPK yang sama (cek sisa bahan Produksi dahulu), atau sesuaikan target Restock dengan alasan tercatat saat penutupan SPK.
                    @endif
                </p>
            </div>
        </div>
        <div class="next-action-buttons">
            <button type="button" class="btn btn-primary" data-dialog-open="dialog-plan-replacement">Rencanakan produksi pengganti</button>
            <button type="button" class="btn btn-outline" data-dialog-open="dialog-request-addition">Minta bahan tambahan</button>
        </div>
    @elseif($handoverAvailableGuide > 0 && $canIssueSthGuide)
        <div class="next-action-copy">
            <span class="stat-icon tone-green"><x-icon name="check"/></span>
            <div>
                <strong>{{ $handoverAvailableGuide }} pcs lolos QC final — masih di area Produksi.</strong>
                <p>Nyatakan pekerjaan selesai dan ajukan permintaan jemput ke Gudang beserta bukti agar Petugas Gudang mengambil barang jadi.</p>
            </div>
        </div>
        <div class="next-action-buttons">
            <button type="button" class="btn btn-primary" data-dialog-open="dialog-create-sth">Ajukan jemput Gudang</button>
        </div>
    @elseif($issuedPendingSthUnitsGuide > 0 && auth()->user()->can('warehouse.execute'))
        <div class="next-action-copy">
            <span class="stat-icon tone-blue"><x-icon name="box"/></span>
            <div>
                <strong>{{ $issuedPendingSthUnitsGuide }} pcs siap dijemput dari Produksi ({{ $latestPendingSthGuide?->number }}).</strong>
                <p>Produksi telah mengajukan selesai &amp; permintaan jemput. Ambil fisik barang lalu konfirmasi penerimaan Gudang beserta bukti.</p>
            </div>
        </div>
        <div class="next-action-buttons">
            <button type="button" class="btn btn-primary" data-dialog-open="dialog-receive-sth">Konfirmasi jemput &amp; terima</button>
        </div>
    @elseif($issuedPendingSthUnitsGuide > 0)
        <div class="next-action-copy">
            <span class="stat-icon tone-blue"><x-icon name="truck"/></span>
            <div>
                <strong>Permintaan jemput sudah dikirim ({{ $latestPendingSthGuide?->number }}) — menunggu Gudang menjemput {{ $issuedPendingSthUnitsGuide }} pcs.</strong>
                <p>Gudang menerima notifikasi penjemputan. Pantau bukti selesai &amp; konfirmasi penerimaan fisik di tab Mutu &amp; Hasil Jadi.</p>
            </div>
        </div>
        <div class="next-action-buttons">
            <a class="btn btn-outline" href="#serah-hasil">Lihat serah hasil</a>
        </div>
    @elseif($work->isReadyForOutputHandover() && $pendingSthUnitsGuide > 0)
        <div class="next-action-copy">
            <span class="stat-icon tone-yellow"><x-icon name="factory"/></span>
            <div>
                <strong>{{ $pendingSthUnitsGuide }} pcs lolos QC final siap di area Produksi.</strong>
                <p>Menunggu Produksi menyatakan selesai &amp; mengirim permintaan jemput sebelum diterima Gudang.</p>
            </div>
        </div>
    @elseif($work->final_passed >= $work->quantity && $work->final_passed > 0 && $work->final_passed == $work->received && $unreconciledCount === 0 && $openSrbCount === 0 && $pendingQcTotal === 0 && $reworkTotal === 0 && $scrapProposedTotal === 0 && auth()->user()->can('production.manage'))
        <div class="next-action-copy">
            <span class="stat-icon tone-green"><x-icon name="check"/></span>
            <div>
                <strong>Hasil sudah diterima Gudang &amp; pemakaian bahan lengkap.</strong>
                <p>SPK ini bisa ditutup. Penyerahan ke pelanggan dilanjutkan Penjualan dan Gudang.</p>
            </div>
        </div>
        <div class="next-action-buttons">
            <button type="button" class="btn btn-primary" data-dialog-open="close-work-dialog">Tutup SPK</button>
        </div>
    @elseif($activeStage)
        @php
            $actCap = $activeStage->position === 1 && ! $work->replacementMaterialsReady() ? $work->quantity : $work->stageCapacity($activeStage);
            $actFresh = $activeStage->remainingFresh($actCap);
            $actReworks = $activeStage->submissions->filter(fn ($sub) => $sub->availableForRework() > 0);
            $actSubmitLabel = $actFresh === 0 && $actReworks->isNotEmpty()
                ? 'Catat hasil perbaikan'
                : ($activeStage->requires_qc ? 'Catat & ajukan QC' : 'Catat hasil');
        @endphp
        <div class="next-action-copy">
            <span class="stat-icon tone-purple"><x-icon name="factory"/></span>
            <div>
                <strong>Tahap Aktif: {{ $activeStage->position }}. {{ $activeStage->name }}</strong>
                <p>
                    @if(! $activeStage->started_at)
                        Siap dimulai oleh {{ $work->operator->name }}.
                    @elseif($activeStage->submissions->sum('scrap_proposed') > 0)
                        {{ $activeStage->submissions->sum('scrap_proposed') }} pcs usulan rusak permanen menunggu keputusan Kepala Produksi. Pengajuan jemput Gudang menunggu seluruh {{ $work->quantity }} pcs lengkap.
                    @elseif($activeStage->pending > 0)
                        {{ $activeStage->pending }} pcs dalam antrean pemeriksaan Staf QC.
                    @elseif($actReworks->isNotEmpty())
                        {{ $actReworks->sum(fn ($s) => $s->availableForRework()) }} pcs perlu perbaikan ulang oleh Operator.
                    @elseif($actFresh > 0)
                        Sisa {{ $actFresh }} pcs siap {{ $activeStage->requires_qc ? 'dicatat dan diajukan ke QC' : 'dicatat sebagai hasil tahap' }}.
                    @else
                        Pekerjaan berjalan sesuai tahap aktif.
                    @endif
                </p>
            </div>
        </div>
        <div class="next-action-buttons">
            @if($canOperateWork && ! $activeStage->started_at && $actCap > 0)
                <button type="button" class="btn btn-primary" data-dialog-open="stage-start-dialog-{{ $activeStage->id }}">Mulai tahap</button>
            @elseif($canOperateWork && $activeStage->started_at && ($actFresh > 0 || $actReworks->isNotEmpty()))
                <button type="button" class="btn btn-primary" data-dialog-open="stage-submit-dialog-{{ $activeStage->id }}">{{ $actSubmitLabel }}</button>
            @elseif(auth()->user()->can('quality.manage') && $activeStage->pending > 0)
                <a class="btn btn-primary" href="{{ route('quality.index') }}">Periksa antrean QC</a>
            @elseif(auth()->user()->can('production.manage') && $scrapProposedTotal > 0)
                <a class="btn btn-danger" href="#tahap-{{ $activeStage->id }}">Tinjau hasil QC</a>
                <button type="button" class="btn btn-outline" data-dialog-open="dialog-request-addition">Minta bahan tambahan</button>
            @elseif(auth()->user()->can('production.manage'))
                <a class="btn btn-primary" href="#tahap-{{ $activeStage->id }}">Pantau pekerjaan</a>
                @if($work->final_passed < $work->quantity)
                    <button type="button" class="btn btn-outline" data-dialog-open="dialog-request-addition">Minta bahan tambahan</button>
                @endif
            @else
                <a class="btn btn-outline" href="#tahap-{{ $activeStage->id }}">Buka tahap aktif</a>
            @endif
        </div>
    @elseif($work->final_passed < $work->quantity && $work->status !== 'closed')
        <div class="next-action-copy">
            <span class="stat-icon tone-yellow"><x-icon name="clock"/></span>
            <div>
                <strong>Baru {{ $work->final_passed }} / {{ $work->quantity }} pcs lolos QC final.</strong>
                <p>Selesaikan unit yang tertahan hingga seluruh {{ $work->quantity }} pcs lolos QC final sebelum mengajukan jemput Gudang.</p>
            </div>
        </div>
        <div class="next-action-buttons">
            <a class="btn btn-outline" href="#tahap-{{ $work->stages->last()?->id ?? '' }}">Lihat tahap produksi</a>
            @can('production.manage')
                <button type="button" class="btn btn-primary" data-dialog-open="dialog-request-addition">Minta bahan tambahan</button>
            @endcan
        </div>
    @else
        <div class="next-action-copy">
            <span class="stat-icon tone-blue"><x-icon name="clipboard"/></span>
            <div>
                <strong>SPK {{ $work->number }} · {{ $work->label }}</strong>
                <p>Lengkapi pemakaian bahan dan kembalikan sisanya sebelum SPK ditutup.</p>
            </div>
        </div>
        <div class="next-action-buttons">
            <a class="btn btn-outline" href="#realisasi-bahan">Lihat pemakaian bahan</a>
        </div>
    @endif
</section>

{{-- Pelacakan pekerjaan Produksi --}}
@php
    $prodTimeline = App\Support\OrderTimeline::forProduction(
        $work->productionRequest->loadMissing(['workOrders.stages.submissions', 'workOrders.materials.transferLines.receipts', 'workOrders.outputHandovers.receipts', 'orderLine.order']),
        $work->scheduleSlot
    );
@endphp
<section class="panel order-workspace-card section-gap" aria-label="Pelacakan pekerjaan produksi">
    @include('production.tracking-steps', ['timeline' => $prodTimeline])
</section>

{{-- Tab Logis Detail SPK --}}
<nav class="work-tabs section-gap" data-work-tabs data-default-tab="{{ $defaultTab }}" aria-label="Kelompok panel kerja SPK">
    @can('production.view')
        <button type="button" class="work-tab" data-tab-target="tab-stages">Kerja &amp; Tahap</button>
    @endcan
    @if(auth()->user()->canAny(['transfers.view', 'production.manage']))
        <button type="button" class="work-tab" data-tab-target="tab-materials">Bahan &amp; Gudang</button>
    @endif
    <button type="button" class="work-tab" data-tab-target="tab-qc-sth">Mutu &amp; Hasil Jadi</button>
    <button type="button" class="work-tab" data-tab-target="tab-reconcile">Desain &amp; Pemakaian Bahan</button>
</nav>

<div class="detail-layout production-detail section-gap">
    {{-- TAB 1: Tahap & Progres --}}
    @can('production.view')
        <div class="work-group-stack" data-work-group="tab-stages">
            <section class="panel" id="tahap-produksi">
                <div class="panel-header">
                    <div>
                        <h2>Tahap produksi &amp; pemeriksaan</h2>
                    </div>
                    <span class="count-pill">{{ $work->stages->filter(fn ($s) => $s->passed > 0)->count() }} / {{ $work->stages->count() }} tahap</span>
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
                                        <span class="tag tag-qc-checkpoint">QC {{ $qcPos }}/{{ $qcTotal }}{{ $stage->is_final ? ' · Final' : '' }}</span>
                                    @else
                                        <span class="tag tag-non-qc">Tanpa QC</span>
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
                                    @if($stage->pending > 0)<span><strong>{{ $stage->pending }}</strong>menunggu QC</span>@endif
                                    @if($stage->rework > 0)<span><strong>{{ $stage->rework }}</strong>perlu perbaikan</span>@endif
                                    @if($stage->submissions->sum('scrapped') > 0)<span class="text-red"><strong>{{ $stage->submissions->sum('scrapped') }}</strong>rusak permanen</span>@endif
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
                                        <p class="subtext">Terkunci: Menunggu Gudang menyerahkan seluruh bahan awal dan Produksi mengonfirmasi penerimaannya.</p>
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
                                            @php
                                                $submitBtnLabel = $fresh === 0 && $reworks->isNotEmpty()
                                                    ? 'Catat hasil perbaikan'
                                                    : ($stage->requires_qc ? 'Catat & ajukan QC' : 'Catat hasil');
                                                $defaultSubmitQty = $fresh > 0 ? $fresh : ($reworks->first()?->availableForRework() ?? 1);
                                            @endphp
                                            <div class="stage-action-bar">
                                                @if($fresh > 0 || $reworks->isNotEmpty())
                                                    <button type="button" class="btn btn-primary btn-sm" data-dialog-open="stage-submit-dialog-{{ $stage->id }}">
                                                        {{ $submitBtnLabel }}
                                                    </button>
                                                @endif
                                                <button type="button" class="btn btn-outline btn-sm" data-dialog-open="obstacle-dialog-{{ $stage->id }}">{{ $stage->obstacle ? 'Ubah kendala' : 'Kendala' }}</button>
                                            </div>
                                            @if($fresh > 0 || $reworks->isNotEmpty())
                                                <x-dialog :id="'stage-submit-dialog-'.$stage->id" :title="$submitBtnLabel.' · '.$stage->name" :class="$stage->requires_qc ? 'dialog-payment' : ''">
                                                    <form method="post" action="{{ route('stages.action', [$stage, 'submit']) }}" class="payment-modal-form" enctype="multipart/form-data" @if($stage->requires_qc) data-proof-form="stage-submission" data-sample-url="{{ route('stages.sample-proof', $stage) }}" data-print-url="{{ route('stages.submission-preview', $stage) }}" data-order-number="{{ $work->number }}" @endif>
                                                        <x-token/>
                                                        <input type="hidden" name="_dialog" value="stage-submit-dialog-{{ $stage->id }}">
                                                        @if($stage->requires_qc)<input type="hidden" name="use_sample_proof" value="0" data-use-sample-proof>@endif
                                                        <div class="form-grid">
                                                            <x-field label="Sumber hasil" name="parent_id" :dialog="'stage-submit-dialog-'.$stage->id">
                                                                <select id="parent_id_{{ $stage->id }}" name="parent_id">
                                                                    @if($fresh > 0)<option value="">Hasil baru (maks. {{ $fresh }} pcs)</option>@endif
                                                                    @foreach($reworks as $submission)
                                                                        <option value="{{ $submission->id }}">Perbaikan #{{ $submission->id }} (maks. {{ $submission->availableForRework() }} pcs)</option>
                                                                    @endforeach
                                                                </select>
                                                            </x-field>
                                                            <x-field :label="$stage->requires_qc ? 'Jumlah diajukan (pcs)' : 'Jumlah selesai (pcs)'" name="quantity" type="number" min="1" :value="$defaultSubmitQty" :dialog="'stage-submit-dialog-'.$stage->id" :required="true"/>
                                                        </div>
                                                        <x-field label="Catatan (opsional)" name="notes" type="textarea" maxlength="2000" :dialog="'stage-submit-dialog-'.$stage->id"/>
                                                        @if($stage->requires_qc)
                                                            <x-proof-field
                                                                name="bukti_pengajuan"
                                                                :inputId="'stage-proof-'.$stage->id"
                                                                label="Bukti bertanda tangan Operator"
                                                                :required="true"
                                                                :sampleEnabled="\App\Support\SampleQcProof::enabled()"
                                                                :dialog="'stage-submit-dialog-'.$stage->id"
                                                                alt="Pratinjau bukti pengajuan QC"
                                                            >
                                                                <button type="button" class="btn btn-outline" data-proof-print><x-icon name="print"/>Cetak lembar</button>
                                                            </x-proof-field>
                                                        @endif
                                                        <x-dialog-actions>
                                                            <button class="btn btn-primary">{{ $submitBtnLabel }}</button>
                                                        </x-dialog-actions>
                                                    </form>
                                                </x-dialog>
                                            @endif
                                            <x-dialog :id="'obstacle-dialog-'.$stage->id" :title="'Catat kendala · '.$stage->name">
                                                <form method="post" action="{{ route('stages.action', [$stage, 'start']) }}" class="form-stack">
                                                    <x-token/>
                                                    <input type="hidden" name="_dialog" value="obstacle-dialog-{{ $stage->id }}">
                                                    <x-field label="Deskripsi kendala (opsional)" name="obstacle" type="textarea" :value="$stage->obstacle" :dialog="'obstacle-dialog-'.$stage->id"/>
                                                    <x-dialog-actions><button class="btn btn-primary">Simpan kendala</button></x-dialog-actions>
                                                </form>
                                            </x-dialog>
                                        @elseif($fresh > 0 || $reworks->isNotEmpty())
                                            <p class="subtext">Menunggu {{ $work->operator->name }} mencatat {{ $reworks->isNotEmpty() ? 'perbaikan atau hasil tahap ini' : 'hasil tahap ini' }}.</p>
                                        @endcan
                                    @endif
                                @endif

                                @foreach($stage->submissions as $submission)
                                    <details class="accordion" style="margin-top:10px" @if(auth()->user()->can('quality.manage') && $submission->reviewed < $submission->quantity) open @endif>
                                        <summary>#{{ $submission->id }} · {{ ! $stage->requires_qc ? 'Hasil tahap' : ($submission->parent_id ? 'QC ulang #'.$submission->parent_id : 'Setoran QC') }} · {{ $submission->quantity }} pcs{{ $stage->requires_qc ? ' · '.$submission->reviewed.' diperiksa' : '' }}</summary>
                                        <div class="accordion-content">
                                            <p class="inline-note">{{ $submission->notes }}<br>
                                                @if($submission->bukti_pengajuan_path)
                                                    <a class="document-link" href="{{ route('attachments.show', ['submission-proof', $submission->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Bukti Operator</a> · <a class="document-link" href="{{ route('documents.show', ['qc-submission', $submission->id]) }}" target="_blank" rel="noopener">Cetak lembar</a><br>
                                                @endif
                                                @if($stage->requires_qc)
                                                    Lolos {{ $submission->passed }} · Gagal {{ $submission->failed }} · Usulan rusak {{ $submission->scrap_proposed }} · Rusak permanen {{ $submission->scrapped }}
                                                @else
                                                    Hasil selesai {{ $submission->quantity }} pcs
                                                @endif
                                            </p>
                                @foreach($submission->inspections as $inspection)
                                    <p class="subtext">
                                        <strong>{{ $inspection->document_number }}</strong> · {{ $inspection->created_at->format('d/m H:i') }} · Diperiksa {{ $inspection->checked_qty }} (lolos {{ $inspection->passed }} / gagal {{ $inspection->failed }})
                                        @if($inspection->defect) · {{ $inspection->defect }}@endif
                                        @if($inspection->cause) · {{ \App\Support\QcTemplates::causeLabel($inspection->cause) }}@endif
                                        @if($inspection->notes) · Instruksi: {{ $inspection->notes }}@endif
                                        · <a class="document-link" href="{{ route('documents.show', ['qc', $inspection->id]) }}" target="_blank" rel="noopener">Lembar QC</a>
                                        @if($inspection->bukti_qc_path) · <a class="document-link" href="{{ route('attachments.show', ['qc-proof', $inspection->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Lihat bukti</a> @endif
                                    </p>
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
                @include('production.material-additions', ['renderMode' => 'panel'])
            @endunless
        </div>
    @endif

    {{-- TAB 3: Mutu (QC) & Hasil Jadi --}}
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
                                        <span class="subtext">
                                            {{ $insp->document_number }} · {{ $insp->created_at->format('d/m H:i') }} · {{ $insp->defect ?: ($insp->passed.' lolos') }} {{ $insp->cause ? '('.\App\Support\QcTemplates::causeLabel($insp->cause).')' : '' }}
                                            · <a class="document-link" href="{{ route('documents.show', ['qc', $insp->id]) }}" target="_blank" rel="noopener">Lembar QC</a>
                                            @if($insp->bukti_qc_path) · <a class="document-link" href="{{ route('attachments.show', ['qc-proof', $insp->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Lihat bukti</a> @endif
                                        </span>
                                    @empty
                                        <span class="subtext">{{ $sub->notes }}</span>
                                    @endforelse
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><x-empty title="Belum ada setoran ke titik QC" description="Setoran tampil setelah Operator mengajukan hasil pada tahap bertitik QC." icon="check"/></td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endcan

        @include('production.output-handover', ['renderMode' => 'panel'])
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
            @php
                $usageMaterials = $work->status !== 'closed' && $canOperateWork ? $work->materials->filter(fn ($m) => $m->issued > 0) : collect();
                $showPhysicalActions = $work->status !== 'closed' && auth()->user()->can('warehouse.execute');
            @endphp
            <section class="panel" id="realisasi-bahan">
                <div class="panel-header">
                    <div>
                        <h2>Pemakaian bahan</h2>
                        <p>Dicatat Operator setelah produksi selesai. Sisa bahan dikembalikan ke Gudang.</p>
                    </div>
                    @if($usageMaterials->isNotEmpty())
                        <div class="table-actions">
                            <button type="button" class="btn {{ $usageDue && $unreconciledCount > 0 ? 'btn-primary' : 'btn-outline' }}" data-dialog-open="material-usage-dialog">Catat pemakaian</button>
                        </div>
                    @endif
                </div>
                <div class="table-wrap">
                    <table class="work-table spk-reconcile-table">
                        <thead>
                            <tr>
                                <th>Bahan</th>
                                <th class="text-right">Diserahkan</th>
                                <th class="text-right">Terpakai</th>
                                <th class="text-right">Rusak</th>
                                <th class="text-right">Dikembalikan</th>
                                <th>Status</th>
                                @if($showPhysicalActions)
                                    <th class="text-right">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                        @foreach($work->materials as $m)
                            <tr>
                                <td>
                                    @can('warehouse.view')
                                        <a class="document-link" href="{{ route('inventory.show', $m->item) }}">{{ $m->item->name }}</a>
                                        <span class="subtext">Bebas {{ App\Support\Format::qty($m->item->available) }} {{ $m->item->unit }}</span>
                                    @else
                                        <strong>{{ $m->item->name }}</strong>
                                    @endcan
                                    @can('warehouse.view')
                                        @if($purchasePlans->has($m->item_id) && $work->status !== 'closed' && $m->quantity > $m->issued)
                                            @php $supply = $purchasePlans->get($m->item_id); @endphp
                                            @if($m->quantity - $m->issued > $m->item->available)
                                                <span class="subtext text-red">Kurang {{ App\Support\Format::qty($m->quantity - $m->issued - $m->item->available) }} {{ $m->item->unit }} untuk SPK ini</span>
                                            @endif
                                            @if($supply['ordered'] > 0)<span class="subtext">PO aktif {{ App\Support\Format::qty($supply['ordered']) }}</span>@endif
                                            @if($supply['deadline_gap'] > 0)<span class="subtext text-red">Periksa tenggat pasokan</span>@endif
                                        @endif
                                    @endcan
                                </td>
                                <td class="text-right tabular-nums"><strong>{{ App\Support\Format::qty($m->issued) }}</strong> <span class="muted">{{ $m->item->unit }}</span></td>
                                <td class="text-right tabular-nums">{{ App\Support\Format::qty($m->consumed) }}</td>
                                <td class="text-right tabular-nums">
                                    {{ App\Support\Format::qty($m->waste) }}
                                    @if($m->transit_waste > 0)
                                        <span class="subtext">{{ App\Support\Format::qty($m->transit_waste) }} saat dikirim</span>
                                    @endif
                                    @if((float) $m->transit_loss > 0)
                                        <span class="subtext">{{ App\Support\Format::qty($m->transit_loss) }} kurang kirim</span>
                                    @endif
                                </td>
                                <td class="text-right tabular-nums">{{ App\Support\Format::qty($m->returned) }}</td>
                                <td>
                                    @if((float) $m->issued <= 0)
                                        <x-badge value="Belum diserahkan" tone="gray"/>
                                    @elseif($m->unreconciled == 0)
                                        <x-badge value="Selesai" tone="green"/>
                                    @elseif((float) $m->consumed === 0.0 && $m->production_waste === 0.0)
                                        <x-badge value="Belum dicatat" :tone="$usageDue ? 'yellow' : 'gray'"/>
                                    @else
                                        <x-badge :value="'Sisa '.App\Support\Format::qty($m->unreconciled).' '.$m->item->unit" tone="yellow"/>
                                    @endif
                                </td>
                                @if($showPhysicalActions)
                                    <td class="text-right">
                                        <div class="table-actions">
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

                @if($usageMaterials->isNotEmpty())
                    <x-dialog id="material-usage-dialog" title="Catat pemakaian bahan" class="dialog-payment">
                        <form method="post" action="{{ route('production.material-usage', $work) }}" class="form-stack" data-material-usage>
                            <x-token/>
                            <input type="hidden" name="_dialog" value="material-usage-dialog">
                            <p class="subtext">Jumlah terpakai diisi awal sebanyak bahan yang diserahkan. Ubah jika ada yang rusak atau tersisa.</p>
                            @foreach($usageMaterials as $m)
                                @php
                                    $usable = max(0.0, round((float) $m->issued - (float) $m->returned - (float) $m->transit_loss, 3));
                                    $unrecorded = (float) $m->consumed === 0.0 && $m->production_waste === 0.0;
                                    $consumedDefault = $unrecorded ? max(0.0, round($usable - (float) $m->waste, 3)) : (float) $m->consumed;
                                @endphp
                                <fieldset class="usage-row" data-usable="{{ $usable }}" data-unit="{{ $m->item->unit }}">
                                    <legend>{{ $m->item->name }}</legend>
                                    <span class="usage-row-left" data-usage-left aria-live="polite">Diserahkan {{ App\Support\Format::qty($m->issued) }} {{ $m->item->unit }}</span>
                                    <div class="form-grid">
                                        <x-field label="Terpakai ({{ $m->item->unit }})" name="materials[{{ $m->id }}][consumed]" type="number" step="0.001" min="0" :max="$usable" :value="$consumedDefault" dialog="material-usage-dialog" :required="true" data-usage-consumed=""/>
                                        <x-field label="Rusak ({{ $m->item->unit }})" name="materials[{{ $m->id }}][waste]" type="number" step="0.001" :min="$m->transit_waste" :max="$usable" :value="(float) $m->waste" :hint="$m->transit_waste > 0 ? 'Termasuk '.App\Support\Format::qty($m->transit_waste).' rusak saat dikirim.' : null" dialog="material-usage-dialog" :required="true" data-usage-waste=""/>
                                    </div>
                                </fieldset>
                            @endforeach
                            <x-dialog-actions><button class="btn btn-primary">Simpan pemakaian</button></x-dialog-actions>
                        </form>
                    </x-dialog>
                @endif

                @if($showPhysicalActions)
                    @foreach($work->materials as $m)
                        @can('warehouse.execute')
                            @if(($m->initial_remaining > 0 && ! $held) || $m->unreconciled > 0)
                                <x-dialog :id="'wh-mat-dialog-'.$m->id" :title="'Serah / Terima Sisa Langsung · '.$m->item->name" class="dialog-payment">
                                    <div class="form-stack">
                                        @if($m->initial_remaining > 0 && ! $held)
                                            <div>
                                                <p class="subtext" style="margin-bottom:8px">Pengeluaran bahan awal langsung (sisa {{ App\Support\Format::qty($m->initial_remaining) }} {{ $m->item->unit }}):</p>
                                                @include('warehouse.material-issue', [
                                                    'inputPrefix' => 'spk-mat-'.$m->id,
                                                    'issueUrl' => route('warehouse.material', [$m, 'issue']),
                                                    'previewUrl' => route('warehouse.material.preview', $m),
                                                    'sampleUrl' => route('warehouse.material.sample-proof', $m),
                                                    'quantity' => $m->initial_remaining,
                                                    'item' => $m->item,
                                                    'requirement' => $m,
                                                    'workOrder' => $work,
                                                ])
                                            </div>
                                        @endif
                                        @if($m->unreconciled > 0)
                                            <form method="post" action="{{ route('warehouse.material', [$m, 'return']) }}" class="form-stack" data-confirm="Konfirmasi sisa bahan telah diterima dan layak kembali ke stok?">
                                                <x-token/>
                                                <input type="hidden" name="_dialog" value="wh-mat-dialog-{{ $m->id }}">
                                                <div class="form-grid">
                                                    <x-field label="Sisa diterima ({{ $m->item->unit }})" name="quantity" type="number" step="0.001" min="0.001" :max="$m->unreconciled" :dialog="'wh-mat-dialog-'.$m->id" :required="true"/>
                                                    <x-field label="Hasil pemeriksaan dan catatan" name="notes" :dialog="'wh-mat-dialog-'.$m->id" :required="true"/>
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
                            <p class="subtext section-gap">{{ $unreconciledCount }} bahan belum selesai dicatat. Operator mencatat yang terpakai dan rusak, lalu sisanya dikembalikan ke Gudang.</p>
                            <a class="btn-link section-gap" href="#realisasi-bahan">Lihat pemakaian bahan <x-icon name="arrow"/></a>
                        @elseif($openSrbCount > 0)
                            <p class="subtext section-gap">Masih ada {{ $openSrbCount }} pengembalian bahan menunggu konfirmasi fisik Gudang atau pembatalan.</p>
                            <a class="btn-link section-gap" href="#pengembalian-sisa-bahan">Lihat pengembalian <x-icon name="arrow"/></a>
                        @elseif($work->final_passed != $work->received)
                            <p class="subtext section-gap">Masih ada {{ $work->final_passed - $work->received }} pcs lolos final yang belum diterima Gudang.</p>
                            <a class="btn-link section-gap" href="#serah-hasil">Lihat serah hasil <x-icon name="arrow"/></a>
                        @else
                            <p class="subtext section-gap">Seluruh hasil lolos sudah diterima Gudang dan pemakaian bahan lengkap.</p>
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

@include('production.output-handover', ['renderMode' => 'dialogs'])
@unless(auth()->user()->can('quality.manage'))
    @include('production.material-additions', ['renderMode' => 'dialogs'])
@endunless

@if($work->status !== 'closed')
    @can('production.manage')
        @if($unreconciledCount === 0 && $openSrbCount === 0 && $work->final_passed == $work->received)
            <x-dialog id="close-work-dialog" title="Tutup SPK {{ $work->number }}">
                <form method="post" action="{{ route('production.close', $work) }}" class="form-stack" data-confirm="Tutup SPK setelah QC, penerimaan, dan pemakaian bahan selesai?">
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

@extends('layouts.app')
@section('title','Ringkasan')
@section('content')
<div class="page-heading">
    <h1>Ringkasan operasional</h1>
    <div class="heading-actions">
        <span class="date-pill"><x-icon name="calendar"/>{{ now()->translatedFormat('l, d M Y') }}</span>
        @can('sales.manage')
            <a class="btn btn-primary" href="{{ route('orders.create') }}"><x-icon name="plus"/>Buat pesanan</a>
        @endcan
    </div>
</div>

<div @class(['stats-grid dashboard-metrics', 'is-five' => count($cards) === 5])>
    @foreach($cards as $card)
        <a href="{{ $card['href'] }}" class="stat-card">
            <div class="stat-top">
                <span>{{ $card['label'] }}</span>
                <span class="stat-icon tone-{{ $card['tone'] }}"><x-icon :name="$card['icon']"/></span>
            </div>
            <strong class="stat-number">{{ $card['value'] }}</strong>
            <span class="stat-note">{{ $card['note'] }}</span>
        </a>
    @endforeach
</div>

<div class="dashboard-grid">
    <section class="panel">
        @if($role === 'sales')
            @include('dashboard.sales-chart')
        @elseif($role === 'qc')
            <div class="panel-header">
                <div>
                    <h2>Antrean pemeriksaan aktif</h2>
                    <p>Pengajuan hasil produksi dari Operator yang menunggu diperiksa</p>
                </div>
                <a class="btn-link" href="{{ route('quality.index') }}">Buka antrean QC <x-icon name="arrow"/></a>
            </div>
            <div class="chart-work">
                @forelse($pendingQcSubmissions->take(5) as $sub)
                    @php
                        $st = $sub->stage;
                        $wk = $st->workOrder;
                        $rem = max(0, (int) $sub->quantity - (int) $sub->reviewed);
                    @endphp
                    <a class="chart-work-item" href="{{ route('quality.index') }}" style="display:block">
                        <div>
                            <strong>{{ $wk->number }} · {{ $wk->productionRequest?->item?->name }}</strong>
                            <span>{{ $st->name }} · {{ $sub->submitter?->name ?? $wk->operator?->name ?? 'Operator' }} · <strong class="text-red">{{ $rem }} pcs belum diperiksa</strong></span>
                        </div>
                        <div class="progress-track"><div class="progress-fill" style="width:{{ $sub->quantity > 0 ? min(100, round($sub->reviewed / $sub->quantity * 100)) : 0 }}%"></div></div>
                    </a>
                @empty
                    <x-empty title="Antrean QC kosong" description="Pengajuan tampil di sini setelah Operator menyetor hasil pada titik QC." icon="check"/>
                @endforelse
            </div>
        @elseif($role === 'warehouse')
            <div class="panel-header">
                <div>
                    <h2>Jadwal pengiriman bahan kolektif</h2>
                    <p>Perjalanan kirim bahan gabungan lintas SPK dan penerimaan hasil jadi</p>
                </div>
                <a class="btn-link" href="{{ route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan', 'sub' => 'pengiriman']) }}">Lihat pengiriman <x-icon name="arrow"/></a>
            </div>
            <div class="chart-work">
                @forelse($activeDeliveries->take(5) as $deliv)
                    <a class="chart-work-item" href="{{ route('warehouse.deliveries.show', $deliv) }}" style="display:block">
                        <div>
                            <strong>{{ $deliv->number }} · {{ $deliv->scheduled_date->translatedFormat('d M') }} {{ $deliv->scheduled_time }} WIB</strong>
                            <span>{{ $deliv->spk_count }} SPK · {{ $deliv->material_kind_count }} jenis bahan · {{ $deliv->assignee?->name ?? 'Belum ditugaskan' }} · {{ $deliv->label }}</span>
                        </div>
                    </a>
                @empty
                    <x-empty title="Belum ada pengiriman bahan aktif" description="Jadwalkan pengiriman kolektif dari tab Kebutuhan bahan." icon="truck"/>
                @endforelse
            </div>
        @elseif($role === 'clerk')
            <div class="panel-header">
                <div>
                    <h2>Pengiriman bahan yang ditugaskan</h2>
                    <p>Tugas pengiriman kolektif menuju Area Produksi</p>
                </div>
                <a class="btn-link" href="{{ route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan', 'sub' => 'pengiriman']) }}">Lihat tugas <x-icon name="arrow"/></a>
            </div>
            <div class="chart-work">
                @forelse($assignedDeliveries->take(4) as $deliv)
                    <a class="chart-work-item" href="{{ route('warehouse.deliveries.show', $deliv) }}" style="display:block">
                        <div>
                            <strong>{{ $deliv->number }} · {{ $deliv->scheduled_date->translatedFormat('d M') }} {{ $deliv->scheduled_time }} WIB</strong>
                            <span>{{ $deliv->spk_count }} SPK · {{ $deliv->material_kind_count }} jenis bahan · {{ $deliv->label }}</span>
                        </div>
                    </a>
                @empty
                    @forelse($clerkReceivableOutputs->take(4) as $outWork)
                        <a class="chart-work-item" href="{{ route('warehouse.tasks', ['group' => 'in', 'tab' => 'produksi']) }}" style="display:block">
                            <div>
                                <strong>STH · {{ $outWork->number }}</strong>
                                <span>{{ $outWork->productionRequest?->item?->name }} · Siap diterima {{ max(0, $outWork->final_passed - $outWork->received) }} pcs</span>
                            </div>
                        </a>
                    @empty
                        <x-empty title="Belum ada tugas pengiriman bahan" description="Pengiriman bahan yang ditugaskan atau hasil produksi siap terima akan tampil di sini." icon="truck"/>
                    @endforelse
                @endforelse
            </div>
        @elseif($role === 'operator')
            <div class="panel-header">
                <div>
                    <h2>Pekerjaan saya &amp; langkah berikutnya</h2>
                    <p>SPK aktif yang ditugaskan kepada Anda beserta status bahan</p>
                </div>
                <a class="btn-link" href="{{ route('production.index') }}">Lihat semua <x-icon name="arrow"/></a>
            </div>
            <div class="chart-work">
                @forelse($works->take(5) as $work)
                    @php
                        $metrics = \App\Services\DailyCapacity::workMetrics($work);
                        $hasPendingDelivery = $operatorPendingDeliveries->first(fn ($d) => $d->transfers->contains('work_order_id', $work->id));
                        $targetUrl = $hasPendingDelivery
                            ? route('transfers.delivery', $hasPendingDelivery).'#konfirmasi-penerimaan'
                            : route('production.show', $work);
                    @endphp
                    <a class="chart-work-item" href="{{ $targetUrl }}" style="display:block">
                        <div>
                            <strong>{{ $work->number }} · {{ $work->productionRequest?->item?->name }}</strong>
                            <span>
                                @if($hasPendingDelivery)
                                    Bahan tiba ({{ $hasPendingDelivery->number }}) — klik untuk Terima bahan
                                @else
                                    {{ $work->label }} · Realisasi {{ $metrics['realized_qty'] }} / {{ $work->quantity }} pcs · Lolos QC final {{ $work->final_passed }} pcs
                                @endif
                            </span>
                        </div>
                        <div class="progress-track"><div class="progress-fill" style="width:{{ $work->quantity > 0 ? min(100, round($metrics['realized_qty'] / $work->quantity * 100)) : 0 }}%"></div></div>
                    </a>
                @empty
                    <x-empty title="Belum ada SPK ditugaskan" description="SPK yang ditugaskan kepada Anda akan tampil di sini." icon="factory"/>
                @endforelse
            </div>
        @else
            {{-- Kepala Produksi --}}
            <div class="panel-header">
                <div>
                    <h2>Progres pekerjaan &amp; kapasitas hari ini</h2>
                    <p>
                        @if($todayCapacity)
                            Beban lini hari ini: {{ number_format((int) round($todayCapacity['used_load']), 0, ',', '.') }} / {{ number_format($todayCapacity['daily_capacity'], 0, ',', '.') }} pcs ({{ $todayCapacity['job_count'] }} SPK terjadwal)
                        @else
                            Realisasi produksi dan hasil lolos QC final terhadap target SPK
                        @endif
                    </p>
                </div>
                <a class="btn-link" href="{{ route('production.index') }}">Lihat pekerjaan <x-icon name="arrow"/></a>
            </div>
            <div class="chart-work">
                @forelse($works->take(4) as $work)
                    @php($m = \App\Services\DailyCapacity::workMetrics($work))
                    <a class="chart-work-item" href="{{ route('production.show', $work) }}" style="display:block">
                        <div>
                            <strong>{{ $work->number }} · {{ $work->productionRequest?->item?->name }}</strong>
                            <span>{{ $work->label }} · Realisasi {{ $m['realized_qty'] }} · Lolos QC final {{ $work->final_passed }} · Diterima Gudang {{ $work->received }} / {{ $work->quantity }} pcs</span>
                        </div>
                        <div class="progress-track"><div class="progress-fill" style="width:{{ $work->quantity > 0 ? min(100, round($m['realized_qty'] / $work->quantity * 100)) : 0 }}%"></div></div>
                    </a>
                @empty
                    <x-empty title="Belum ada SPK aktif" description="SPK yang diterbitkan akan muncul di sini."/>
                @endforelse
            </div>
        @endif
    </section>

    <section class="panel" id="priorities">
        <div class="panel-header">
            <h2 class="panel-title-icon"><x-icon name="clock"/>Perlu perhatian</h2>
            <span class="count-pill">{{ count($priorities) }}</span>
        </div>
        <div class="priority-list">
            @forelse($priorities as $priority)
                <a class="priority-item" href="{{ $priority['href'] }}">
                    <span class="stat-icon tone-{{ $priority['tone'] }}"><x-icon :name="$priority['icon']"/></span>
                    <div>
                        <strong>{{ $priority['title'] }}</strong>
                        <p>{{ $priority['description'] }}</p>
                    </div>
                    <x-icon name="chevron"/>
                </a>
            @empty
                <x-empty title="Semua tertangani" description="Tidak ada pekerjaan mendesak saat ini." icon="check"/>
            @endforelse
        </div>
    </section>
</div>

<div @class(['dashboard-grid', 'is-single' => ! auth()->user()->canAny(['sales.view', 'warehouse.execute'])])>
    @canany(['sales.view', 'warehouse.execute'])
        @include('dashboard.recent-orders')
    @endcanany
    <section class="panel">
        <div class="panel-header"><h2>Aktivitas terbaru</h2></div>
        <div class="panel-body"><x-timeline :events="$events"/></div>
    </section>
</div>
@endsection

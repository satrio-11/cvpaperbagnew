@extends('layouts.app')
@section('title', 'Detail kebutuhan produksi')
@section('content')
<a class="back-link" href="{{ route('production.index') }}"><x-icon name="arrow"/>Kembali ke produksi</a>

@php
    $isCustom = $need->type === 'custom';
    $statusInfo = App\Support\ProductionStatus::forNeed($need, $slot);
    $timeline = App\Support\OrderTimeline::forProduction($need, $slot);
    $receivedTotal = (int) $need->workOrders->sum('received');
    $works = $need->workOrders;
    $revisions = $order ? $order->revisions->reject(fn ($r) => ($r->proposal['jenis'] ?? null) === 'pengiriman') : collect();
    $orderReady = ! $order || $order->status === 'confirmed';
@endphp

<section class="panel order-hero-card section-gap" aria-label="Ringkasan kebutuhan produksi">
    <div class="order-hero-top">
        <div class="order-hero-title">
            <div class="detail-title">
                <h1>{{ $need->number }}</h1>
                <x-badge :value="$statusInfo['label']" :tone="$statusInfo['tone']"/>
                <x-badge :value="$isCustom ? 'Custom' : 'Restock'" :tone="$isCustom ? 'purple' : 'blue'"/>
            </div>
            <p class="order-hero-sub">
                {{ $need->item->name }}
                @if($order)
                    · {{ $order->number }} · <strong>{{ $order->customer_name }}</strong>
                    @if($isCustom) · v{{ $order->version }}@endif
                @endif
            </p>
            @if(! $orderReady)
                <p class="order-hero-alert is-warning">
                    {{ $order?->status === 'revision' ? 'Menunggu tinjauan revisi sebelum penjadwalan dilanjutkan.' : 'Pesanan belum siap direncanakan Produksi (menunggu penyelesaian tahap Penjualan).' }}
                </p>
            @endif
        </div>
        <div class="next-action-buttons order-hero-actions">
            @if($orderReady && $need->remaining > 0)
                @if(! $slot)
                    <a class="btn btn-outline" href="{{ route('schedule.index', $order ? ['order' => $order->id] : []) }}"><x-icon name="calendar"/>Tentukan jadwal</a>
                @endif
                <a class="btn btn-primary" href="{{ route('production.create', $need) }}"><x-icon name="plus"/>Terbitkan SPK</a>
            @elseif($works->isNotEmpty())
                <a class="btn btn-primary" href="{{ route('production.show', $works->last()) }}">Lihat pekerjaan</a>
            @endif
        </div>
    </div>

    <dl class="order-hero-kpis">
        <div>
            <dt>Target produksi</dt>
            <dd class="tabular-nums">{{ App\Support\Format::qty($need->quantity) }} pcs</dd>
        </div>
        <div>
            <dt>Sisa direncanakan</dt>
            <dd class="tabular-nums">{{ App\Support\Format::qty($need->remaining) }} pcs</dd>
        </div>
        <div>
            <dt>Jadwal produksi</dt>
            <dd class="tabular-nums">{{ $slot ? $slot->start_date->translatedFormat('d M').' – '.$slot->end_date->translatedFormat('d M Y') : 'Menunggu penjadwalan' }}</dd>
        </div>
        <div>
            <dt>Target selesai</dt>
            <dd class="tabular-nums">{{ $need->due_date ? \Carbon\Carbon::parse($need->due_date)->translatedFormat('d M Y') : 'Belum ditentukan' }}</dd>
        </div>
        <div>
            <dt>Diterima Gudang</dt>
            <dd class="tabular-nums">{{ App\Support\Format::qty($receivedTotal) }} / {{ App\Support\Format::qty($need->quantity) }} pcs</dd>
        </div>
    </dl>
</section>

<section class="panel order-workspace-card section-gap" aria-label="Detail kebutuhan produksi">
    <section class="order-tracking-embedded" aria-label="Pelacakan pekerjaan produksi">
        <div class="order-tracking-embedded-head">
            <h2>Pelacakan pesanan &amp; pekerjaan Produksi</h2>
        </div>
        <div class="order-tracking-embedded-body">
            <ol class="order-timeline-grid">
                @foreach($timeline as $step)
                    <li class="timeline-step is-{{ $step['state'] }}">
                        <div class="timeline-step-head">
                            <strong>{{ $step['label'] }}</strong>
                            @if($step['state'] === 'done')
                                <span class="badge badge-green">Selesai</span>
                            @elseif($step['state'] === 'active')
                                <span class="badge badge-blue">Berjalan</span>
                            @elseif($step['state'] === 'blocked')
                                <span class="badge badge-red">Tertahan</span>
                            @else
                                <span class="badge badge-yellow">Menunggu</span>
                            @endif
                        </div>
                        <p class="subtext">{{ $step['detail'] }}</p>
                        @if(! empty($step['time']))
                            <span class="timeline-step-time">{{ $step['time'] }}</span>
                        @endif
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    <nav class="order-focus-tabs" data-work-tabs data-default-tab="ringkasan" aria-label="Bagian kebutuhan produksi">
        <button type="button" class="order-focus-tab is-active" data-tab-target="ringkasan">Ringkasan</button>
        @if($isCustom && $order)
            <button type="button" class="order-focus-tab" data-tab-target="spesifikasi">
                Spesifikasi &amp; desain
                @if($order->current_agreement)
                    <span class="order-tab-dot is-done" aria-hidden="true"></span>
                @endif
            </button>
        @endif
        <button type="button" class="order-focus-tab" data-tab-target="aktivitas">
            Aktivitas produksi
            @if($works->isNotEmpty())
                <span class="order-tab-count">{{ $works->count() }}</span>
            @endif
        </button>
    </nav>

    <div class="order-focus-body">
        {{-- TAB 1: RINGKASAN --}}
        <div class="order-tab-pane" data-work-group="ringkasan">
            <div class="table-wrap order-focus-table-wrap">
                <table class="order-items-table">
                    <thead>
                        <tr>
                            <th>Produk</th>
                            <th>Jenis</th>
                            <th class="text-right">Target</th>
                            <th class="text-right">Direncanakan</th>
                            <th class="text-right">Diterima Gudang</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><strong>{{ $need->item->name }}</strong><span class="subtext">{{ $need->item->code }}</span></td>
                            <td><x-badge :value="$isCustom ? 'Custom' : 'Restock'" :tone="$isCustom ? 'purple' : 'blue'"/></td>
                            <td class="text-right tabular-nums">{{ App\Support\Format::qty($need->quantity) }} pcs</td>
                            <td class="text-right tabular-nums">{{ App\Support\Format::qty($need->quantity - $need->remaining) }} pcs</td>
                            <td class="text-right tabular-nums">{{ App\Support\Format::qty($receivedTotal) }} pcs</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            @if($works->isNotEmpty())
                <div class="order-focus-subsection">
                    <div class="order-tab-section-head">
                        <h3>SPK terkait</h3>
                    </div>
                    @foreach($works as $work)
                        <div class="chart-work-item">
                            <div>
                                <a class="document-link" href="{{ route('production.show', $work) }}">{{ $work->number }}</a>
                                <x-badge :value="$work->label" :tone="$work->status_tone"/>
                            </div>
                            <p class="subtext">Target {{ $work->quantity }} · Lolos final {{ $work->final_passed }} · Diterima Gudang {{ $work->received }} pcs</p>
                            <div class="progress-track"><div class="progress-fill" style="width:{{ $work->quantity > 0 ? min(100, $work->received / $work->quantity * 100) : 0 }}%"></div></div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- TAB 2: SPESIFIKASI & DESAIN (tanpa harga/bukti bayar) --}}
        @if($isCustom && $order)
            <div class="order-tab-pane" data-work-group="spesifikasi" hidden>
                @include('production.design-preview', [
                    'agreement' => $order->current_agreement,
                    'order' => $order,
                    'specification' => $specification,
                    'title' => 'Spesifikasi & desain akhir Custom',
                    'compact' => true,
                ])
            </div>
        @endif

        {{-- TAB 3: AKTIVITAS PRODUKSI --}}
        <div class="order-tab-pane" data-work-group="aktivitas" hidden>
            @if($revisions->isNotEmpty())
                <div class="order-tab-section-head">
                    <h3>Peninjauan perubahan Custom</h3>
                </div>
                @foreach($revisions as $revision)
                    <div class="inline-note" style="margin-bottom:14px">
                        <strong>Permintaan #{{ $revision->id }} · {{ ['pending' => 'Menunggu penilaian Produksi', 'accepted' => 'Diterima', 'rejected' => 'Ditolak'][$revision->status] }}</strong>
                        <p>{{ $revision->reason }}</p>
                        <p>Usulan: {{ $revision->proposal['quantity'] }} pcs · target {{ $revision->proposal['due_date'] }}.</p>
                        @if($revision->decision_reason)<p>Keputusan: {{ $revision->decision_reason }}</p>@endif
                        @if($revision->status === 'pending')
                            <form method="post" class="section-gap" action="{{ route('revisions.decide', $revision) }}" data-confirm="Simpan keputusan revisi ini?">
                                <x-token/>
                                <x-field label="Penilaian dampak &amp; alasan keputusan" name="reason" type="textarea" :required="true"/>
                                <div class="heading-actions">
                                    <button class="btn btn-primary btn-sm" name="decision" value="accept">Terima, minta kesepakatan baru</button>
                                    <button class="btn btn-outline btn-sm" name="decision" value="reject">Lanjutkan versi lama</button>
                                </div>
                            </form>
                        @endif
                    </div>
                @endforeach
            @endif

            <div class="order-tab-section-head">
                <h3>Jejak pekerjaan Produksi</h3>
            </div>
            <x-timeline :events="$events"/>
        </div>
    </div>
</section>
@endsection

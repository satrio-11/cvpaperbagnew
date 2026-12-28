@extends('layouts.app')
@section('title','Produksi')
@section('content')
@include('production.revisions')
<div class="page-heading">
    <div>
        <h1>Produksi &amp; pekerjaan</h1>
        <p>Rencanakan kebutuhan, pantau penerimaan bahan, kendalikan QC 3 titik wajib, dan terbitkan STH ke Gudang.</p>
    </div>
    <div class="heading-actions">
        @can('schedule.view')
            <a class="btn btn-outline" href="{{ route('schedule.index') }}"><x-icon name="calendar"/>Jadwal bersama</a>
        @endcan
        @can('quality.manage')
            <a class="btn btn-primary" href="{{ route('quality.index') }}"><x-icon name="check"/>Buka antrean QC</a>
        @endcan
    </div>
</div>

@can('production.manage')
<section class="panel section-gap" id="needs">
    <div class="panel-header">
        <div>
            <h2>Kebutuhan belum direncanakan</h2>
            <p>SPK = Surat Perintah Kerja. Terbitkan dari pesanan Custom yang sah atau permintaan Restock Gudang.</p>
        </div>
        <span class="count-pill">{{ $needs->count() }}</span>
    </div>
    <div class="table-wrap">
        <table class="work-table">
            <thead>
                <tr>
                    <th>Sumber kebutuhan</th>
                    <th>Produk</th>
                    <th>Jenis</th>
                    <th>Jadwal slot</th>
                    <th>Sisa rencana</th>
                    <th>Target</th>
                    <th class="text-right">Tindakan</th>
                </tr>
            </thead>
            <tbody>
            @forelse($needs as $need)
                @php
                    $slot = $need->type === 'custom'
                        ? $needSlots->first(fn ($s) => $s->order_id === $need->orderLine?->order_id && (int) $s->order_version === (int) $need->orderLine?->order?->version)
                        : $needSlots->firstWhere('production_request_id', $need->id);
                @endphp
                <tr>
                    <td>
                        <strong>{{ $need->number }}</strong>
                        @if($need->orderLine)
                            <a class="subtext document-link" href="{{ route('orders.show', $need->orderLine->order_id) }}">{{ $need->orderLine->order->number }}</a>
                        @endif
                    </td>
                    <td>{{ $need->item->name }}</td>
                    <td><x-badge :value="$need->type === 'custom' ? 'Custom' : 'Restock'" :tone="$need->type === 'custom' ? 'purple' : 'blue'"/></td>
                    <td>
                        @if($slot)
                            <strong>{{ $slot->start_date->format('d/m') }} – {{ $slot->end_date->format('d/m/Y') }}</strong>
                            <span class="subtext">{{ $slot->resource->name }} · bahan {{ $slot->material_due_date->format('d/m') }}</span>
                        @else
                            <span class="subtext">{{ $need->orderLine?->order?->requires_schedule ? 'Belum terkonfirmasi' : 'Tanpa slot khusus' }}</span>
                        @endif
                    </td>
                    <td><strong>{{ $need->remaining }} pcs</strong></td>
                    @php
                        $needAlert = App\Support\DeadlineAlert::forDate(\Carbon\Carbon::parse($need->due_date), false);
                    @endphp
                    <td>{{ \Carbon\Carbon::parse($need->due_date)->format('d/m/Y') }}@if($needAlert)<span class="subtext"><x-badge :value="$needAlert['text']" :tone="$needAlert['tone']"/></span>@endif</td>
                    <td class="text-right"><a class="btn btn-primary btn-sm" href="{{ route('production.create', $need) }}"><x-icon name="plus"/>Terbitkan SPK</a></td>
                </tr>
            @empty
                <tr><td colspan="7"><x-empty title="Semua kebutuhan sudah direncanakan" description="Pesanan Custom yang sah dan Restock dari Gudang muncul otomatis di sini." icon="check"/></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endcan

<section class="panel" id="spk">
    <div class="panel-header">
        <div>
            <h2>Daftar SPK</h2>
            <p>Tabel kerja operasional produksi, status QC, rework aktif, dan serah hasil STH.</p>
        </div>
    </div>
    <x-filter-bar :action="route('production.index')" :reset="request()->anyFilled(['q', 'status']) ? route('production.index') : null" :count="$works->total().' SPK'" label="Filter SPK">
        <x-search-input label="Cari nomor SPK, produk, atau pesanan" :value="request('q')"/>
        <select name="status" aria-label="Status SPK">
            <option value="">Semua status</option>
            <option value="open" @selected(request('status') === 'open')>Semua SPK aktif</option>
            <option value="materials" @selected(request('status') === 'materials')>Menunggu penerimaan bahan</option>
            <option value="ready" @selected(request('status') === 'ready')>SPK siap mulai</option>
            <option value="running" @selected(request('status') === 'running')>Sedang diproses</option>
            <option value="qc" @selected(request('status') === 'qc')>Menunggu pemeriksaan QC</option>
            <option value="rework" @selected(request('status') === 'rework')>Rework aktif</option>
            <option value="scrap" @selected(request('status') === 'scrap')>Usulan rusak permanen</option>
            <option value="handover" @selected(request('status') === 'handover')>Siap serah / STH</option>
            <option value="closed" @selected(request('status') === 'closed')>Selesai</option>
        </select>
    </x-filter-bar>
    <div class="table-wrap">
        <table class="work-table" aria-label="Daftar SPK produksi">
            <thead>
                <tr>
                    <th>SPK &amp; Produk</th>
                    <th>Status &amp; Prioritas</th>
                    <th>Jadwal &amp; Operator</th>
                    <th>Progres Mutu &amp; Serah</th>
                    <th class="text-right">Tindakan</th>
                </tr>
            </thead>
            <tbody>
            @forelse($works as $work)
                @php
                    $pendingQc = $work->stages->sum(fn ($s) => $s->pending);
                    $reworkActive = $work->stages->sum(fn ($s) => $s->submissions->sum(fn ($sub) => $sub->availableForRework()));
                    $scrapProposed = $work->stages->sum(fn ($s) => $s->submissions->sum('scrap_proposed'));
                    $listQuery = request()->only(['q', 'status', 'page']);
                    $showUrl = route('production.show', ['work' => $work, 'list' => $listQuery]);
                @endphp
                <tr>
                    <td>
                        <a class="document-link" href="{{ $showUrl }}">{{ $work->number }}</a>
                        @if($work->priority === 'high')
                            <x-badge value="Prioritas tinggi" tone="red"/>
                        @endif
                        <div class="work-table-title">{{ $work->productionRequest->item->name }}</div>
                        <span class="subtext">
                            {{ ucfirst($work->productionRequest->type) }}
                            @if($work->productionRequest->orderLine?->order)
                                · {{ $work->productionRequest->orderLine->order->number }}
                            @endif
                        </span>
                    </td>
                    <td>
                        <x-badge :value="$work->label" :tone="match(true) {
                            $work->status === 'closed' => 'gray',
                            $scrapProposed > 0 => 'red',
                            $reworkActive > 0 || $pendingQc > 0 || $work->status === 'materials' => 'yellow',
                            $work->final_passed > $work->received => 'green',
                            default => 'blue',
                        }"/>
                        @if($pendingQc > 0)<span class="subtext">{{ $pendingQc }} pcs antrean QC</span>@endif
                        @if($reworkActive > 0)<span class="subtext">{{ $reworkActive }} pcs rework aktif</span>@endif
                        @if($scrapProposed > 0)<span class="subtext text-red">{{ $scrapProposed }} pcs usulan rusak</span>@endif
                    </td>
                    <td>
                        @php
                            $workDueAlert = App\Support\DeadlineAlert::forDate($work->due_date, $work->status === 'closed');
                            $matDueAlert = $work->status === 'materials' ? App\Support\DeadlineAlert::forDate($work->scheduleSlot?->material_due_date, false, 'Bahan') : null;
                        @endphp
                        <strong>{{ $work->operator->name }}</strong>
                        <span class="subtext">{{ $work->start_date->format('d/m') }} – {{ $work->due_date->format('d/m/Y') }}</span>
                        @if($work->scheduleSlot?->resource)
                            <span class="subtext">{{ $work->scheduleSlot->resource->name }}</span>
                        @endif
                        @if($workDueAlert)<span class="subtext"><x-badge :value="$workDueAlert['text']" :tone="$workDueAlert['tone']"/></span>@endif
                        @if($matDueAlert)<span class="subtext"><x-badge :value="$matDueAlert['text']" :tone="$matDueAlert['tone']"/></span>@endif
                    </td>
                    <td>
                        <strong>{{ $work->final_passed }} / {{ $work->quantity }} pcs lolos final</strong>
                        <span class="subtext">{{ $work->received }} pcs diterima Gudang @if($work->outputHandovers->isNotEmpty())· {{ $work->outputHandovers->count() }} dok. STH @endif</span>
                        <div class="progress-track table-progress"><div class="progress-fill {{ $work->received >= $work->quantity ? 'complete' : '' }}" style="width:{{ min(100, $work->quantity > 0 ? $work->received / $work->quantity * 100 : 0) }}%"></div></div>
                    </td>
                    <td class="text-right">
                        <a class="btn btn-outline btn-sm" href="{{ $showUrl }}">Buka pekerjaan <x-icon name="arrow"/></a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5"><x-empty title="Belum ada SPK" description="Sesuaikan filter atau terbitkan SPK baru dari kebutuhan Custom/Restock." icon="factory"/></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $works->links() }}
</section>
@endsection

@extends('layouts.app')
@section('title', auth()->user()->role === 'operator' ? 'Pekerjaan saya' : 'SPK & pekerjaan')
@section('content')
@php
    $canManage = auth()->user()->can('production.manage');
    $isOperator = auth()->user()->role === 'operator';
    $isMonthView = $calendarView === 'month';
    $prevMonth = $monthAnchor->copy()->subMonth()->format('Y-m');
    $nextMonth = $monthAnchor->copy()->addMonth()->format('Y-m');
    $thisMonth = today()->format('Y-m');
    $isCurrentMonth = $monthAnchor->format('Y-m') === $thisMonth;

    $prevWeek = $weekStart->copy()->subWeek()->toDateString();
    $nextWeek = $weekStart->copy()->addWeek()->toDateString();
    $thisWeek = today()->startOfWeek(\Carbon\Carbon::MONDAY)->toDateString();
    $isCurrentWeek = $weekStart->isSameDay(today()->startOfWeek(\Carbon\Carbon::MONDAY));
    $calBase = ['tab' => 'jadwal'];
    $calNav = $isMonthView
        ? ['view' => 'month', 'month' => $monthAnchor->format('Y-m')]
        : ['view' => 'week', 'week' => $weekStart->toDateString()];
@endphp

@include('production.revisions')

<div class="page-heading">
    <div>
        <h1>{{ $isOperator ? 'Pekerjaan saya' : 'SPK & pekerjaan' }}</h1>
        <p>{{ $isOperator ? 'Daftar pekerjaan produksi yang ditugaskan kepada Anda.' : 'Kelola SPK, kebutuhan produksi, dan jadwal kapasitas harian.' }}</p>
    </div>
    <div class="heading-actions">
        @can('quality.manage')
            <a class="btn btn-primary" href="{{ route('quality.index') }}"><x-icon name="check"/>Buka antrean QC</a>
        @endcan
    </div>
</div>

@if($isOperator && ($pendingDeliveries ?? collect())->isNotEmpty())
    <section class="panel section-gap" style="padding:14px 18px;border-color:#bfdbfe;background:#eff6ff">
        <div class="panel-header" style="margin-bottom:8px">
            <div>
                <strong style="color:#1e3a8a">Pengiriman bahan dari Gudang menunggu penerimaan Anda</strong>
                <p class="subtext">Konfirmasi seluruh bahan untuk SPK Anda dalam satu formulir penerimaan.</p>
            </div>
            <span class="count-pill">{{ $pendingDeliveries->count() }}</span>
        </div>
        <div class="table-actions" style="flex-wrap:wrap">
            @foreach($pendingDeliveries as $pDeliv)
                @php
                    $opSpks = $pDeliv->transfers
                        ->filter(fn ($t) => ! $t->cancelled_at && (int) ($t->workOrder?->operator_id) === (int) auth()->id() && $t->lines->contains(fn ($l) => $l->remaining > 0))
                        ->map(fn ($t) => $t->workOrder->number)
                        ->unique()
                        ->values();
                @endphp
                <a class="btn btn-primary btn-sm" href="{{ route('transfers.delivery', $pDeliv) }}#konfirmasi-penerimaan">
                    Terima bahan · {{ $pDeliv->number }} ({{ $opSpks->implode(', ') }})
                </a>
            @endforeach
        </div>
    </section>
@endif

<section class="panel" id="spk">
    @if($canManage)
        <nav class="tabs" aria-label="Tampilan produksi">
            <a class="tab {{ $activeTab === 'spk' ? 'active' : '' }}"
                @if($activeTab === 'spk') aria-current="page" @endif
                href="{{ route('production.index', array_filter(['q' => request('q'), 'status' => $status])) }}">Daftar pekerjaan</a>
            <a class="tab {{ $activeTab === 'jadwal' ? 'active' : '' }}"
                @if($activeTab === 'jadwal') aria-current="page" @endif
                href="{{ route('production.index', ['tab' => 'jadwal']) }}">Jadwal</a>
        </nav>
    @endif

    @if($activeTab === 'jadwal' && $canManage && $primaryResource)
            <div class="spk-calendar-section" aria-label="Kalender kapasitas produksi">
                <div class="week-strip-header">
                    <div class="week-strip-title">
                        <h2>{{ $periodLabel }}</h2>
                        <span class="subtext">Kapasitas {{ number_format($capacitySettings['daily_capacity'], 0, ',', '.') }} pcs/hari · lembur +{{ number_format($capacitySettings['overtime_limit'], 0, ',', '.') }}</span>
                        @if($selectedDate)
                            <a class="week-date-chip" href="{{ route('production.index', $calBase + $calNav) }}" title="Hapus filter tanggal">
                                {{ \App\Support\Format::dateShort($selectedDate, true) }} ×
                            </a>
                        @endif
                    </div>
                    <div class="week-strip-nav">
                        <div class="cal-view-switch" role="group" aria-label="Mode kalender">
                            <a class="cal-view-btn {{ ! $isMonthView ? 'is-active' : '' }}" href="{{ route('production.index', array_filter($calBase + ['view' => 'week', 'week' => $weekStart->toDateString(), 'date' => $selectedDate?->toDateString()])) }}">Minggu</a>
                            <a class="cal-view-btn {{ $isMonthView ? 'is-active' : '' }}" href="{{ route('production.index', array_filter($calBase + ['view' => 'month', 'month' => $monthAnchor->format('Y-m'), 'date' => $selectedDate?->toDateString()])) }}">Bulan</a>
                        </div>
                        @if($isMonthView)
                            <a class="btn btn-outline btn-sm" href="{{ route('production.index', $calBase + ['view' => 'month', 'month' => $prevMonth]) }}" aria-label="Bulan sebelumnya">‹</a>
                            @if(! $isCurrentMonth)
                                <a class="btn btn-outline btn-sm" href="{{ route('production.index', $calBase + ['view' => 'month', 'month' => $thisMonth]) }}">Bulan ini</a>
                            @endif
                            <a class="btn btn-outline btn-sm" href="{{ route('production.index', $calBase + ['view' => 'month', 'month' => $nextMonth]) }}" aria-label="Bulan berikutnya">›</a>
                        @else
                            <a class="btn btn-outline btn-sm" href="{{ route('production.index', $calBase + ['view' => 'week', 'week' => $prevWeek]) }}" aria-label="Minggu sebelumnya">‹</a>
                            @if(! $isCurrentWeek)
                                <a class="btn btn-outline btn-sm" href="{{ route('production.index', $calBase + ['view' => 'week', 'week' => $thisWeek]) }}">Hari ini</a>
                            @endif
                            <a class="btn btn-outline btn-sm" href="{{ route('production.index', $calBase + ['view' => 'week', 'week' => $nextWeek]) }}" aria-label="Minggu berikutnya">›</a>
                        @endif
                    </div>
                </div>

                @if($isMonthView)
                    <div class="month-weekdays" aria-hidden="true">
                        @foreach(['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $wd)
                            <span>{{ $wd }}</span>
                        @endforeach
                    </div>
                    <div class="month-cal-grid">
                        @foreach($calendarDays as $day)
                            @php
                                $dayQuery = array_filter($calBase + [
                                    'view' => 'month',
                                    'month' => $day->date->format('Y-m'),
                                    'date' => $day->is_selected ? null : $day->date_string,
                                ]);
                            @endphp
                            <a href="{{ route('production.index', $dayQuery) }}"
                                class="month-day-cell is-{{ $day->tone }} {{ ! $day->in_month ? 'is-outside' : '' }} {{ $day->is_today ? 'is-today' : '' }} {{ $day->is_selected ? 'is-selected' : '' }}"
                                @if($day->is_selected) aria-current="date" @endif>
                                <div class="week-day-top">
                                    <span class="month-day-num">{{ $day->day_num }}</span>
                                    @if($day->is_today)
                                        <span class="week-today-dot">Hari ini</span>
                                    @elseif($day->count > 0)
                                        <span class="month-spk-dot">{{ $day->count }} SPK</span>
                                    @endif
                                </div>
                                @if(! $day->is_working)
                                    <span class="month-cap-text is-holiday">Libur</span>
                                @else
                                    <strong class="month-cap-text tabular-nums">{{ number_format($day->used_qty, 0, ',', '.') }} / {{ number_format($day->daily_capacity, 0, ',', '.') }}</strong>
                                @endif
                            </a>
                        @endforeach
                    </div>
                @else
                    <div class="week-strip-grid">
                        @foreach($calendarDays as $day)
                            @php
                                $dayQuery = array_filter($calBase + [
                                    'view' => 'week',
                                    'week' => $weekStart->toDateString(),
                                    'date' => $day->is_selected ? null : $day->date_string,
                                ]);
                            @endphp
                            <a href="{{ route('production.index', $dayQuery) }}"
                                class="week-day-card is-{{ $day->tone }} {{ $day->is_today ? 'is-today' : '' }} {{ $day->is_selected ? 'is-selected' : '' }}"
                                @if($day->is_selected) aria-current="date" @endif>
                                <div class="week-day-top">
                                    <span class="week-day-name">{{ $day->day_short }}</span>
                                    @if($day->is_today)
                                        <span class="week-today-dot" title="Hari ini">Hari ini</span>
                                    @elseif($day->count > 0)
                                        <span class="week-spk-pill">{{ $day->count }} SPK</span>
                                    @endif
                                </div>
                                <div class="week-day-date">
                                    <strong>{{ $day->day_num }}</strong>
                                    <span>{{ $day->month_short }}</span>
                                </div>
                                @if(! $day->is_working)
                                    <div class="week-cap-bar" aria-hidden="true"></div>
                                    <span class="week-day-meta">Libur</span>
                                @else
                                    <div class="week-cap-bar" aria-hidden="true">
                                        <span class="week-cap-fill is-{{ $day->tone }}" style="width: {{ min(100, (int) $day->pct) }}%"></span>
                                    </div>
                                    <span class="week-day-meta tabular-nums">{{ number_format($day->used_qty, 0, ',', '.') }} / {{ number_format($day->daily_capacity, 0, ',', '.') }}</span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                @endif

                <div class="cap-legend" aria-label="Keterangan kapasitas">
                    <span><i class="cap-dot is-available"></i>Tersedia</span>
                    <span><i class="cap-dot is-busy"></i>Padat ≥80%</span>
                    <span><i class="cap-dot is-full"></i>Penuh</span>
                    <span><i class="cap-dot is-overtime"></i>Lembur</span>
                    <span><i class="cap-dot is-holiday"></i>Libur</span>
                </div>
            </div>
        @endif

        @if($activeTab === 'spk')
            @php
                $totalItems = $needs->count() + ($status === 'needs' ? 0 : $works->total());
            @endphp
            <x-filter-bar :action="route('production.index')" :reset="request()->anyFilled(['q', 'status']) || request('tab') === 'needs' ? route('production.index') : null" :count="$totalItems.' pekerjaan'" label="Filter pekerjaan">
                <x-search-input label="Cari nomor SPK, kebutuhan, atau produk" placeholder="Cari nomor SPK atau produk" :value="request('q')"/>
                <select name="status" aria-label="Status pekerjaan">
                    <option value="">Semua status</option>
                    @if($canManage)
                        <option value="needs" @selected($status === 'needs')>Belum ada SPK</option>
                    @endif
                    <option value="open" @selected($status === 'open')>SPK aktif</option>
                    <option value="materials" @selected($status === 'materials')>Menunggu bahan</option>
                    <option value="ready" @selected($status === 'ready')>Siap mulai</option>
                    <option value="running" @selected($status === 'running')>Dalam produksi</option>
                    <option value="qc" @selected($status === 'qc')>Menunggu QC</option>
                    <option value="rework" @selected($status === 'rework')>Perlu perbaikan</option>
                    <option value="scrap" @selected($status === 'scrap')>Usulan rusak</option>
                    <option value="handover" @selected($status === 'handover')>Siap serah (STH)</option>
                    <option value="closed" @selected($status === 'closed')>Selesai</option>
                </select>
            </x-filter-bar>
        @endif

        <div class="table-wrap" id="needs">
            <table class="work-table spk-list-table" aria-label="Daftar pekerjaan produksi">
                <thead>
                    <tr>
                        <th>Produk</th>
                        <th>Jadwal</th>
                        <th>Progres</th>
                        <th>Status</th>
                        <th class="text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($needs as $need)
                    @php
                        $needDue = $need->due_date ? \Carbon\Carbon::parse($need->due_date) : null;
                        $needAlert = $needDue ? App\Support\DeadlineAlert::forDate($needDue, false) : null;
                    @endphp
                    <tr>
                        <td>
                            <a class="schedule-product-name" href="{{ route('production.need', $need) }}" title="{{ $need->item->name }}">{{ $need->item->name }}</a>
                            <span class="subtext">{{ $need->type === 'custom' ? 'Custom' : 'Restock' }} · {{ $need->number }}</span>
                        </td>
                        <td>
                            <span class="tabular-nums schedule-date-range">{{ $needDue ? 'Target '.App\Support\Format::dateShort($needDue, true) : 'Belum dijadwalkan' }}</span>
                            @if($needAlert)
                                <span class="subtext {{ $needAlert['tone'] === 'red' ? 'text-red' : '' }}">{{ $needAlert['text'] }}</span>
                            @endif
                        </td>
                        <td class="tabular-nums">0 / {{ App\Support\Format::qty($need->remaining) }} pcs</td>
                        <td><x-badge value="Belum ada SPK" tone="blue"/></td>
                        <td class="text-right">
                            <div class="table-actions schedule-row-actions">
                                <a class="btn btn-primary btn-sm" style="white-space:nowrap" href="{{ route('production.create', $need) }}">Terbitkan SPK</a>
                            </div>
                        </td>
                    </tr>
                @endforeach
                @foreach($works as $work)
                    @php
                        $pendingQc = $work->stages->sum(fn ($s) => $s->pending);
                        $reworkActive = $work->stages->sum(fn ($s) => $s->submissions->sum(fn ($sub) => $sub->availableForRework()));
                        $scrapProposed = $work->stages->sum(fn ($s) => $s->submissions->sum('scrap_proposed'));
                        $listQuery = request()->only(['tab', 'q', 'status', 'page']);
                        $showUrl = route('production.show', ['work' => $work, 'list' => $listQuery]);
                        $workDueAlert = App\Support\DeadlineAlert::forDate($work->due_date, $work->status === 'closed');
                        $matDueAlert = $work->status === 'materials' ? App\Support\DeadlineAlert::forDate($work->scheduleSlot?->material_due_date, false, 'Bahan') : null;
                        $slot = $work->scheduleSlot;
                        $canEditSlot = $canManage && $slot && $slot->status === 'confirmed' && $work->status !== 'closed';
                        $dayAlloc = ($selectedDate && $slot && $slot->allocations->isNotEmpty())
                            ? $slot->allocations->first(fn ($a) => $a->work_date->isSameDay($selectedDate))
                            : null;
                    @endphp
                    <tr>
                        <td>
                            <a class="schedule-product-name" href="{{ $showUrl }}" title="{{ $work->productionRequest->item->name }}">{{ $work->productionRequest->item->name }}</a>
                            <span class="subtext">{{ $work->productionRequest->type === 'custom' ? 'Custom' : 'Restock' }} · {{ $work->number }}@if($work->priority === 'high') · <span class="text-red">Prioritas tinggi</span>@endif</span>
                        </td>
                        <td>
                            @if($dayAlloc)
                                <strong class="tabular-nums">{{ number_format($dayAlloc->quantity, 0, ',', '.') }} pcs</strong>
                                <span class="subtext">{{ App\Support\Format::dateRange($work->start_date, $work->due_date) }}@if($dayAlloc->overtime_qty > 0) · Lembur +{{ number_format($dayAlloc->overtime_qty, 0, ',', '.') }}@endif</span>
                            @else
                                <span class="tabular-nums schedule-date-range" title="{{ App\Support\Format::dateRange($work->start_date, $work->due_date, true) }}">{{ App\Support\Format::dateRange($work->start_date, $work->due_date) }}</span>
                                @php
                                    $primaryAlert = ($work->status === 'materials' && $matDueAlert) ? $matDueAlert : $workDueAlert;
                                @endphp
                                @if($primaryAlert)
                                    <span class="subtext {{ $primaryAlert['tone'] === 'red' ? 'text-red' : '' }}">{{ $primaryAlert['text'] }}</span>
                                @endif
                            @endif
                        </td>
                        <td class="tabular-nums">{{ $work->final_passed }} / {{ $work->quantity }} pcs</td>
                        <td>
                            <x-badge :value="$work->label" :tone="match(true) {
                                $work->status === 'closed' => 'gray',
                                $scrapProposed > 0 => 'red',
                                $reworkActive > 0 || $pendingQc > 0 || $work->status === 'materials' => 'yellow',
                                $work->final_passed > $work->received => 'green',
                                default => 'blue',
                            }"/>
                        </td>
                        <td class="text-right">
                            <div class="table-actions schedule-row-actions">
                                <a class="btn btn-outline btn-sm" style="white-space:nowrap" href="{{ $showUrl }}">Buka</a>
                                @if($canEditSlot)
                                    <button type="button" class="btn btn-outline btn-sm" data-dialog-open="edit-schedule-{{ $slot->id }}">Ubah</button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                @if($needs->isEmpty() && $works->isEmpty())
                    <tr><td colspan="5"><x-empty title="Tidak ada pekerjaan yang sesuai" description="{{ $selectedDate ? 'Tidak ada SPK terjadwal pada tanggal ini.' : 'Pesanan Custom yang sah dan Restock dari Gudang muncul otomatis di sini.' }}" icon="factory"/></td></tr>
                @endif
                </tbody>
            </table>
        </div>
        {{ $works->links() }}
</section>

@if(($reworkTasks ?? collect())->isNotEmpty())
    <section class="panel section-gap" id="daftar-perbaikan-qc" aria-label="Pekerjaan perlu diperbaiki">
        <div class="panel-header">
            <div>
                <h2>Daftar pekerjaan perlu diperbaiki (Rework QC)</h2>
                <p>Unit gagal QC yang perlu diperbaiki lalu diajukan QC ulang pada tahap asal.</p>
            </div>
            <span class="count-pill">{{ $reworkTasks->sum(fn ($s) => $s->availableForRework()) }} pcs</span>
        </div>
        <div class="table-wrap">
            <table class="work-table">
                <thead>
                    <tr>
                        <th>Nomor SPK</th>
                        <th>Nama produk</th>
                        <th>Tahapan QC gagal</th>
                        <th class="text-right">Perlu diperbaiki</th>
                        <th>Jenis cacat</th>
                        <th class="text-right">Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($reworkTasks as $rwSub)
                    @php
                        $rwStage = $rwSub->stage;
                        $rwWork = $rwStage->workOrder;
                        $rwInsp = $rwSub->inspections->where('failed', '>', 0)->last() ?? $rwSub->inspections->last();
                    @endphp
                    <tr>
                        <td><a class="document-link" href="{{ route('production.show', $rwWork) }}#tahap-{{ $rwStage->id }}">{{ $rwWork->number }}</a></td>
                        <td>{{ $rwWork->productionRequest?->item?->name ?? 'Produk' }}</td>
                        <td>{{ $rwStage->name }}</td>
                        <td class="text-right tabular-nums"><x-badge :value="$rwSub->availableForRework().' pcs'" tone="red"/></td>
                        <td>
                            <strong>{{ $rwInsp?->defect ?: 'Tidak sesuai standar mutu' }}</strong>
                            @if($rwInsp?->notes)
                                <span class="subtext">{{ $rwInsp->notes }}</span>
                            @endif
                        </td>
                        <td class="text-right">
                            <a class="btn btn-primary btn-sm" href="{{ route('production.show', $rwWork) }}#tahap-{{ $rwStage->id }}">Catat perbaikan</a>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif

@if($canManage)
    @foreach($works as $work)
        @php
            $slot = $work->scheduleSlot;
            $canEditSlot = $slot && $slot->status === 'confirmed' && $work->status !== 'closed';
        @endphp
        @if($canEditSlot)
            @php
                $editDialogId = 'edit-schedule-'.$slot->id;
                $earliest = $slot->earliestProgressDate();
                $latest = $slot->latestProgressDate();
                $isRunningSlot = $work->status === 'running' || $earliest !== null;
                $hasOvertime = $slot->allocations->sum('overtime_qty') > 0;
            @endphp
            <x-dialog :id="$editDialogId" title="Ubah jadwal · {{ $work->number }}">
                <form method="post" action="{{ route('schedule.reschedule', $slot) }}" class="form-stack">
                    <x-token/>
                    <input type="hidden" name="_dialog" value="{{ $editDialogId }}">
                    @if(! $showLineColumn)
                        <input type="hidden" name="schedule_resource_id" value="{{ $slot->schedule_resource_id }}">
                    @endif
                    @if($isRunningSlot)
                        <div class="inline-note is-warning">
                            <strong>SPK berjalan ({{ $work->number }}):</strong>
                            @if($earliest || $latest)
                                Progres tercatat{{ $earliest ? ' sejak '.$earliest->format('d/m/Y') : '' }}{{ $latest ? ' hingga '.$latest->format('d/m/Y') : '' }}. Tanggal tidak boleh memotong progres.
                            @else
                                Perubahan tanggal tidak mengubah progres atau hasil QC.
                            @endif
                        </div>
                    @endif
                    @if($slot->allocations->isNotEmpty())
                        <div class="alloc-chips" aria-label="Pembagian alokasi harian">
                            @foreach($slot->allocations as $a)
                                <span class="alloc-chip {{ $a->overtime_qty > 0 ? 'is-overtime' : '' }}">
                                    {{ \App\Support\Format::dateShort($a->work_date) }}: {{ number_format($a->quantity, 0, ',', '.') }} pcs
                                    @if($a->overtime_qty > 0)
                                        (+{{ number_format($a->overtime_qty, 0, ',', '.') }} OT)
                                    @endif
                                </span>
                            @endforeach
                        </div>
                    @endif
                    @if($showLineColumn)
                        <x-field label="Lini produksi" name="schedule_resource_id" :dialog="$editDialogId" :required="true">
                            <select name="schedule_resource_id" id="edit-res-{{ $slot->id }}" required>
                                @foreach($resources as $resource)
                                    <option value="{{ $resource->id }}" @selected($slot->schedule_resource_id == $resource->id)>{{ $resource->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    @endif
                    <div class="form-grid">
                        <x-field label="Rencana mulai" name="start_date" type="date" :value="$slot->start_date->toDateString()" :dialog="$editDialogId" :required="true"/>
                        <x-field label="Rencana selesai" name="end_date" type="date" :value="$slot->end_date->toDateString()" :dialog="$editDialogId" :required="true"/>
                    </div>
                    <label class="checkbox-inline">
                        <input type="checkbox" name="allow_overtime" value="1" @checked($hasOvertime)>
                        <span>Setujui lembur jika diperlukan (maks. +{{ number_format($capacitySettings['overtime_limit'], 0, ',', '.') }} pcs/hari)</span>
                    </label>
                    <x-field label="Alasan perubahan" name="reason" type="textarea" rows="3" minlength="5" :dialog="$editDialogId" :required="true"/>
                    <x-dialog-actions>
                        <button type="submit" class="btn btn-primary">Simpan perubahan</button>
                    </x-dialog-actions>
                </form>
            </x-dialog>
        @endif
    @endforeach
@endif
@endsection

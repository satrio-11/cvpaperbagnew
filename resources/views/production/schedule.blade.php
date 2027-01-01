@extends('layouts.app')
@section('title','Jadwal produksi')
@section('content')
@php
    $canManage = auth()->user()->can('production.manage');
    $showOperatorColumn = $showOperatorColumn ?? (auth()->user()->role !== 'sales');
    $isMonthView = $calendarView === 'month';
    $prevMonth = $monthAnchor->copy()->subMonth()->format('Y-m');
    $nextMonth = $monthAnchor->copy()->addMonth()->format('Y-m');
    $thisMonth = today()->format('Y-m');
    $isCurrentMonth = $monthAnchor->format('Y-m') === $thisMonth;

    $prevWeek = $weekStart->copy()->subWeek()->toDateString();
    $nextWeek = $weekStart->copy()->addWeek()->toDateString();
    $thisWeek = today()->startOfWeek(\Carbon\Carbon::MONDAY)->toDateString();
    $isCurrentWeek = $weekStart->isSameDay(today()->startOfWeek(\Carbon\Carbon::MONDAY));

    $baseQuery = array_filter([
        'filter' => $activeFilter !== 'active' ? $activeFilter : null,
        'state' => $stateFilter,
    ]);
    $navContext = $isMonthView
        ? ['view' => 'month', 'month' => $monthAnchor->format('Y-m')]
        : ['view' => 'week', 'week' => $weekStart->toDateString()];
    $hasAnyFilter = $activeFilter !== 'active' || $stateFilter !== null || $selectedDate !== null;
    $filterOptions = ['active' => 'Jadwal aktif', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan', 'all' => 'Semua riwayat'];
    if ($tentativeCount > 0 || $activeFilter === 'tentative') {
        $filterOptions = ['active' => 'Jadwal aktif', 'completed' => 'Selesai', 'tentative' => 'Tentatif (lama)', 'cancelled' => 'Dibatalkan', 'all' => 'Semua riwayat'];
    }
@endphp

<div class="page-heading">
    <div>
        <h1>Jadwal produksi</h1>
        <p>Kapasitas normal {{ number_format($capacitySettings['daily_capacity'], 0, ',', '.') }} pcs/hari · lembur maks. +{{ number_format($capacitySettings['overtime_limit'], 0, ',', '.') }} pcs.</p>
    </div>
    @if($canManage)
        <div class="heading-actions">
            @if($primaryResource)
                <button type="button" class="btn btn-outline" data-dialog-open="dialog-capacity-settings">Kapasitas</button>
            @endif
            <button type="button" class="btn btn-primary" data-dialog-open="dialog-set-schedule"><x-icon name="plus"/>Tetapkan jadwal</button>
        </div>
    @endif
</div>

<nav class="summary-strip is-three section-gap" aria-label="Ringkasan jadwal aktif">
    <a class="summary-kpi schedule-kpi {{ $stateFilter === 'waiting' ? 'is-active' : '' }}"
        href="{{ route('schedule.index', array_filter($baseQuery + $navContext + ['date' => $selectedDate?->toDateString(), 'state' => $stateFilter === 'waiting' ? null : 'waiting'])) }}"
        @if($stateFilter === 'waiting') aria-current="true" @endif>
        <small>Menunggu mulai</small>
        <strong>{{ $kpis['waiting'] }}</strong>
    </a>
    <a class="summary-kpi schedule-kpi {{ $stateFilter === 'running' ? 'is-active' : '' }}"
        href="{{ route('schedule.index', array_filter($baseQuery + $navContext + ['date' => $selectedDate?->toDateString(), 'state' => $stateFilter === 'running' ? null : 'running'])) }}"
        @if($stateFilter === 'running') aria-current="true" @endif>
        <small>Dalam produksi</small>
        <strong>{{ $kpis['running'] }}</strong>
    </a>
    <a class="summary-kpi schedule-kpi {{ $kpis['overdue'] > 0 ? 'is-alert' : '' }} {{ $stateFilter === 'overdue' ? 'is-active' : '' }}"
        href="{{ route('schedule.index', array_filter($baseQuery + $navContext + ['date' => $selectedDate?->toDateString(), 'state' => $stateFilter === 'overdue' ? null : 'overdue'])) }}"
        @if($stateFilter === 'overdue') aria-current="true" @endif>
        <small>Melewati tenggat</small>
        <strong>{{ $kpis['overdue'] }}</strong>
    </a>
</nav>

<section class="panel section-gap week-strip-panel" aria-label="Kalender kapasitas produksi">
    <div class="week-strip-header">
        <div class="week-strip-title">
            <h2>{{ $periodLabel }}</h2>
            @if($selectedDate)
                <a class="week-date-chip" href="{{ route('schedule.index', array_filter($baseQuery + $navContext)) }}" title="Hapus filter tanggal">
                    {{ \App\Support\Format::dateShort($selectedDate, true) }} ×
                </a>
            @endif
        </div>
        <div class="week-strip-nav">
            <div class="cal-view-switch" role="group" aria-label="Mode kalender">
                <a class="cal-view-btn {{ ! $isMonthView ? 'is-active' : '' }}" href="{{ route('schedule.index', array_filter($baseQuery + ['view' => 'week', 'week' => $weekStart->toDateString(), 'date' => $selectedDate?->toDateString()])) }}">Minggu</a>
                <a class="cal-view-btn {{ $isMonthView ? 'is-active' : '' }}" href="{{ route('schedule.index', array_filter($baseQuery + ['view' => 'month', 'month' => $monthAnchor->format('Y-m'), 'date' => $selectedDate?->toDateString()])) }}">Bulan</a>
            </div>
            @if($isMonthView)
                <a class="btn btn-outline btn-sm" href="{{ route('schedule.index', array_filter($baseQuery + ['view' => 'month', 'month' => $prevMonth])) }}" aria-label="Bulan sebelumnya">‹</a>
                @if(! $isCurrentMonth)
                    <a class="btn btn-outline btn-sm" href="{{ route('schedule.index', array_filter($baseQuery + ['view' => 'month', 'month' => $thisMonth])) }}">Bulan ini</a>
                @endif
                <a class="btn btn-outline btn-sm" href="{{ route('schedule.index', array_filter($baseQuery + ['view' => 'month', 'month' => $nextMonth])) }}" aria-label="Bulan berikutnya">›</a>
            @else
                <a class="btn btn-outline btn-sm" href="{{ route('schedule.index', array_filter($baseQuery + ['view' => 'week', 'week' => $prevWeek])) }}" aria-label="Minggu sebelumnya">‹</a>
                @if(! $isCurrentWeek)
                    <a class="btn btn-outline btn-sm" href="{{ route('schedule.index', array_filter($baseQuery + ['view' => 'week', 'week' => $thisWeek])) }}">Hari ini</a>
                @endif
                <a class="btn btn-outline btn-sm" href="{{ route('schedule.index', array_filter($baseQuery + ['view' => 'week', 'week' => $nextWeek])) }}" aria-label="Minggu berikutnya">›</a>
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
                    $dayQuery = array_filter($baseQuery + [
                        'view' => 'month',
                        'month' => $day->date->format('Y-m'),
                        'date' => $day->is_selected ? null : $day->date_string,
                    ]);
                @endphp
                <a href="{{ route('schedule.index', $dayQuery) }}"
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
                    $dayQuery = array_filter($baseQuery + [
                        'view' => 'week',
                        'week' => $weekStart->toDateString(),
                        'date' => $day->is_selected ? null : $day->date_string,
                    ]);
                @endphp
                <a href="{{ route('schedule.index', $dayQuery) }}"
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
                            <span class="week-cap-fill is-{{ $day->tone }}" style="width:{{ $day->pct }}%"></span>
                        </div>
                        <span class="week-cap-foot tabular-nums">
                            {{ number_format($day->used_qty, 0, ',', '.') }} / {{ number_format($day->daily_capacity, 0, ',', '.') }}
                        </span>
                    @endif
                </a>
            @endforeach
        </div>
    @endif

    <div class="cap-legend" aria-label="Keterangan warna kapasitas">
        <span><i class="cap-dot is-available"></i>Tersedia</span>
        <span><i class="cap-dot is-busy"></i>Padat ≥80%</span>
        <span><i class="cap-dot is-full"></i>Penuh</span>
        <span><i class="cap-dot is-overtime"></i>Lembur</span>
        <span><i class="cap-dot is-holiday"></i>Libur</span>
    </div>
</section>

<section class="panel section-gap schedule-panel">
    @if(! $showOperatorColumn)
        <p class="inline-note" style="margin-bottom:14px">
            <strong>Mode pantau estimasi (read-only):</strong> Gunakan kalender kapasitas dan daftar di bawah jadwal ini untuk melihat beban produksi aktif (total <strong>{{ number_format($activeTotalQty ?? 0, 0, ',', '.') }} pcs</strong> pada <strong>{{ $activeCount ?? 0 }} jadwal aktif</strong>) sebelum menentukan target tanggal selesai pelanggan.
        </p>
    @endif
    <div class="schedule-list-bar">
        <div class="schedule-list-title">
            <h2>{{ $selectedDate ? 'Jadwal · '.\App\Support\Format::dateShort($selectedDate, true) : 'Daftar jadwal' }}</h2>
            <span class="count-pill">{{ $slots->total() }}</span>
        </div>
        <div class="schedule-list-controls">
            @if($hasAnyFilter)
                <a class="btn-link" href="{{ route('schedule.index', $navContext) }}">Tampilkan semua</a>
            @endif
            <form method="get" action="{{ route('schedule.index') }}">
                <input type="hidden" name="view" value="{{ $calendarView }}">
                @if($isMonthView)
                    <input type="hidden" name="month" value="{{ $monthAnchor->format('Y-m') }}">
                @else
                    <input type="hidden" name="week" value="{{ $weekStart->toDateString() }}">
                @endif
                @if($selectedDate)
                    <input type="hidden" name="date" value="{{ $selectedDate->toDateString() }}">
                @endif
                <select name="filter" aria-label="Tampilan jadwal" onchange="this.form.submit()">
                    @foreach($filterOptions as $key => $label)
                        <option value="{{ $key }}" @selected($activeFilter === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </form>
        </div>
    </div>

    <div class="table-wrap">
        <table class="schedule-table work-table {{ $showLineColumn ? 'has-line' : '' }}" role="table" aria-label="Jadwal produksi">
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">Produk</th>
                    @if($showLineColumn)
                        <th scope="col" role="columnheader">Lini</th>
                    @endif
                    <th scope="col" role="columnheader">Jadwal</th>
                    @if($showOperatorColumn)
                        <th scope="col" role="columnheader">Petugas</th>
                    @endif
                    <th scope="col" role="columnheader">Status</th>
                    <th scope="col" role="columnheader" class="schedule-actions-col text-right">Aksi</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                @forelse($slots as $entry)
                    <tr role="row">
                        <td role="cell">
                            <strong class="schedule-product-name" title="{{ $entry->product_name }}">{{ $entry->product_name }}</strong>
                            <span class="subtext">
                                {{ $entry->kind_label }} · {{ $entry->ref_code }}
                                @if($entry->total_qty > 0)
                                    · {{ number_format($entry->total_qty, 0, ',', '.') }} pcs
                                @endif
                            </span>
                        </td>
                        @if($showLineColumn)
                            <td role="cell">
                                <span class="schedule-cell-label" aria-hidden="true">Lini</span>
                                <span class="schedule-line-text">{{ $entry->line_name }}</span>
                            </td>
                        @endif
                        <td role="cell">
                            <span class="schedule-cell-label" aria-hidden="true">Jadwal</span>
                            @if($selectedDate && $entry->day_qty !== null)
                                <strong class="tabular-nums schedule-date-range">{{ number_format($entry->day_qty, 0, ',', '.') }} pcs</strong>
                                <span class="subtext">
                                    {{ $entry->date_short }}
                                    @if($entry->day_overtime_qty > 0)
                                        · Lembur +{{ number_format($entry->day_overtime_qty, 0, ',', '.') }}
                                    @endif
                                </span>
                            @else
                                <strong class="tabular-nums schedule-date-range" title="{{ $entry->date_full }}">{{ $entry->date_short }}</strong>
                                @if($entry->shortfall)
                                    <span class="subtext text-red">Kurang {{ number_format($entry->shortfall['shortfall'], 0, ',', '.') }} pcs</span>
                                @elseif($entry->is_overdue)
                                    <span class="subtext text-red">Lewat tenggat</span>
                                @elseif($entry->has_overtime)
                                    <span class="subtext">Lembur +{{ number_format($entry->overtime_qty, 0, ',', '.') }} pcs</span>
                                @elseif($entry->material_note)
                                    <span class="subtext {{ $entry->is_material_late ? 'text-red' : '' }}">{{ $entry->material_note }}</span>
                                @elseif($entry->reschedule_count > 0)
                                    <span class="subtext">Diubah {{ $entry->reschedule_count }}×</span>
                                @endif
                            @endif
                        </td>
                        @if($showOperatorColumn)
                            <td role="cell">
                                <span class="schedule-cell-label" aria-hidden="true">Petugas</span>
                                <span class="{{ $entry->work ? '' : 'muted' }}">{{ $entry->operator_name }}</span>
                            </td>
                        @endif
                        <td role="cell">
                            <span class="schedule-cell-label" aria-hidden="true">Status</span>
                            <x-badge :value="$entry->status_label" :tone="$entry->status_tone"/>
                        </td>
                        <td role="cell" class="schedule-actions">
                            <div class="table-actions schedule-row-actions">
                                @if($entry->open_url)
                                    <a class="btn btn-outline btn-sm" href="{{ $entry->open_url }}">{{ $entry->open_label }}</a>
                                @endif
                                @if($entry->can_edit)
                                    <button type="button" class="btn btn-outline btn-sm" data-dialog-open="edit-schedule-{{ $entry->slot->id }}">Ubah</button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr role="row">
                        <td role="cell" colspan="{{ 4 + ($showLineColumn ? 1 : 0) + ($showOperatorColumn ? 1 : 0) }}">
                            <x-empty title="Tidak ada jadwal yang cocok" description="{{ $selectedDate ? 'Tidak ada SPK aktif yang dialokasikan pada tanggal ini.' : 'Jadwal otomatis tercatat saat SPK diterbitkan atau ditetapkan.' }}"/>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
{{ $slots->links() }}

@if($canManage)
    {{-- Modal Pengaturan Kapasitas Harian --}}
    @if($primaryResource)
        <x-dialog id="dialog-capacity-settings" title="Kapasitas produksi harian">
            <form class="form-stack" method="post" action="{{ route('schedule.capacity', $primaryResource) }}">
                <x-token/>
                <input type="hidden" name="_dialog" value="dialog-capacity-settings">
                <div class="form-grid">
                    <x-field label="Kapasitas normal (pcs/hari)" name="daily_capacity" type="number" min="1" :value="$capacitySettings['daily_capacity']" dialog="dialog-capacity-settings" :required="true"/>
                    <x-field label="Batas lembur (pcs/hari)" name="overtime_limit" type="number" min="0" :value="$capacitySettings['overtime_limit']" dialog="dialog-capacity-settings" :required="true"/>
                </div>
                <div class="field">
                    <label>Hari kerja</label>
                    <div class="weekday-checks">
                        @foreach(\App\Services\DailyCapacity::WEEKDAY_LABELS as $iso => $label)
                            <label class="weekday-check">
                                <input type="checkbox" name="work_days[]" value="{{ $iso }}" @checked(in_array($iso, $capacitySettings['work_days'], true))>
                                <span>{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <div class="form-grid three">
                    <x-field label="Paperbag / hari" name="category_capacities[paperbag]" type="number" min="1" :value="$capacitySettings['category_capacities']['paperbag']" dialog="dialog-capacity-settings"/>
                    <x-field label="Box / hari" name="category_capacities[box]" type="number" min="1" :value="$capacitySettings['category_capacities']['box']" dialog="dialog-capacity-settings"/>
                    <x-field label="Spunbond / hari" name="category_capacities[spunbond]" type="number" min="1" :value="$capacitySettings['category_capacities']['spunbond']" dialog="dialog-capacity-settings"/>
                </div>
                <x-dialog-actions>
                    <button type="submit" class="btn btn-primary">Simpan kapasitas</button>
                </x-dialog-actions>
            </form>
        </x-dialog>
    @endif

    {{-- Modal Ubah Jadwal SPK --}}
    @foreach($slots as $entry)
        @if($entry->can_edit)
            @php
                $slot = $entry->slot;
                $editDialogId = 'edit-schedule-'.$slot->id;
                $earliest = $slot->earliestProgressDate();
                $latest = $slot->latestProgressDate();
                $isRunningSlot = $slot->workOrder && ($slot->workOrder->status === 'running' || $earliest !== null);
                $dialogRef = $slot->workOrder?->number ?? $entry->product_name;
            @endphp
            <x-dialog :id="$editDialogId" title="Ubah jadwal · {{ $dialogRef }}">
                <form method="post" action="{{ route('schedule.reschedule', $slot) }}" class="form-stack">
                    <x-token/>
                    <input type="hidden" name="_dialog" value="{{ $editDialogId }}">
                    @if(! $showLineColumn)
                        <input type="hidden" name="schedule_resource_id" value="{{ $slot->schedule_resource_id }}">
                    @endif
                    @if($isRunningSlot)
                        <div class="inline-note is-warning">
                            <strong>Peringatan dampak SPK berjalan ({{ $slot->workOrder->number }}):</strong>
                            @if($earliest || $latest)
                                Progres tercatat{{ $earliest ? ' sejak '.$earliest->format('d/m/Y') : '' }}{{ $latest ? ' hingga '.$latest->format('d/m/Y') : '' }}. Tanggal tidak boleh memotong progres.
                            @else
                                SPK sedang berjalan; perubahan tanggal tidak mengubah progres atau hasil QC.
                            @endif
                        </div>
                    @endif
                    @if($entry->shortfall)
                        <div class="inline-note is-warning">
                            <strong>Sisa belum selesai: {{ number_format($entry->shortfall['shortfall'], 0, ',', '.') }} pcs.</strong>
                            Rekomendasi selesai: {{ \App\Support\Format::dateShort($entry->shortfall['plan_normal']['end_date'], true) }}
                            @if($entry->shortfall['suggest_overtime'])
                                (atau {{ \App\Support\Format::dateShort($entry->shortfall['plan_overtime']['end_date'], true) }} dengan lembur)
                            @endif.
                        </div>
                    @endif
                    @if($entry->allocations->isNotEmpty())
                        <div class="alloc-chips" aria-label="Pembagian alokasi harian">
                            @foreach($entry->allocations as $a)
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
                                    <option value="{{ $resource->id }}" @selected(old('_dialog') === $editDialogId ? old('schedule_resource_id') == $resource->id : $slot->schedule_resource_id == $resource->id)>{{ $resource->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    @endif
                    <div class="form-grid">
                        <x-field label="Rencana mulai" name="start_date" type="date" :value="$slot->start_date->toDateString()" :dialog="$editDialogId" :required="true"/>
                        <x-field label="Rencana selesai" name="end_date" type="date" :value="$slot->end_date->toDateString()" :dialog="$editDialogId" :required="true"/>
                    </div>
                    <label class="checkbox-inline">
                        <input type="checkbox" name="allow_overtime" value="1" @checked($entry->has_overtime)>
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

    {{-- Modal Tetapkan Jadwal Baru (opsional sebelum SPK) --}}
    <x-dialog id="dialog-set-schedule" title="Tetapkan jadwal produksi" class="dialog-wide">
        <form class="form-stack" method="post" action="{{ route('schedule.store') }}">
            <x-token/>
            <input type="hidden" name="_dialog" value="dialog-set-schedule">
            @if(! $showLineColumn && $resources->isNotEmpty())
                <input type="hidden" name="schedule_resource_id" value="{{ $resources->first()->id }}">
            @endif
            <div class="form-grid">
                <x-field label="Pesanan Custom (pilih salah satu)" name="order_id" dialog="dialog-set-schedule">
                    <select name="order_id">
                        <option value="">Pilih pesanan Custom</option>
                        @foreach($orders as $order)
                            <option value="{{ $order->id }}" @selected((string)request('order')===(string)$order->id || (old('_dialog')==='dialog-set-schedule' && (string)old('order_id')===(string)$order->id))>
                                {{ $order->title }} · {{ $order->number }}
                            </option>
                        @endforeach
                    </select>
                </x-field>
                <x-field label="Atau kebutuhan Restock" name="production_request_id" dialog="dialog-set-schedule">
                    <select name="production_request_id">
                        <option value="">Pilih Restock</option>
                        @foreach($restocks as $restock)
                            <option value="{{ $restock->id }}" @selected(old('_dialog')==='dialog-set-schedule' && (string)old('production_request_id')===(string)$restock->id)>
                                {{ $restock->item->name }} ({{ $restock->remaining }} pcs)
                            </option>
                        @endforeach
                    </select>
                </x-field>
            </div>
            @if($showLineColumn)
                <x-field label="Lini produksi" name="schedule_resource_id" dialog="dialog-set-schedule" :required="true">
                    <select name="schedule_resource_id" required>
                        @foreach($resources as $resource)
                            <option value="{{ $resource->id }}" @selected(old('_dialog')==='dialog-set-schedule' && (string)old('schedule_resource_id')===(string)$resource->id)>{{ $resource->name }}</option>
                        @endforeach
                    </select>
                </x-field>
            @endif
            <div class="form-grid">
                <x-field label="Rencana mulai" name="start_date" type="date" :min="today()->toDateString()" :value="today()->toDateString()" dialog="dialog-set-schedule" :required="true"/>
                <x-field label="Rencana selesai" name="end_date" type="date" :min="today()->toDateString()" :value="today()->addDays(3)->toDateString()" dialog="dialog-set-schedule" :required="true"/>
            </div>
            <label class="checkbox-inline">
                <input type="checkbox" name="allow_overtime" value="1">
                <span>Setujui lembur jika diperlukan (maks. +{{ number_format($capacitySettings['overtime_limit'], 0, ',', '.') }} pcs/hari)</span>
            </label>
            <x-field label="Catatan jadwal" name="reason" minlength="5" dialog="dialog-set-schedule" :required="true"/>
            <x-dialog-actions>
                <button type="submit" class="btn btn-primary">Simpan jadwal</button>
            </x-dialog-actions>
        </form>
    </x-dialog>
@endif
@endsection

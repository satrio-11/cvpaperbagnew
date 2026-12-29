@extends('layouts.app')
@section('title','Jadwal produksi')
@section('content')
@php
    $canManage = auth()->user()->can('production.manage');
    $prevWeek = $weekStart->copy()->subWeek()->toDateString();
    $nextWeek = $weekStart->copy()->addWeek()->toDateString();
    $thisWeek = today()->startOfWeek(\Carbon\Carbon::MONDAY)->toDateString();
    $isCurrentWeek = $weekStart->isSameDay(today()->startOfWeek(\Carbon\Carbon::MONDAY));
    $baseQuery = array_filter([
        'filter' => $activeFilter !== 'active' ? $activeFilter : null,
        'state' => $stateFilter,
        'from' => request('from'),
        'to' => request('to'),
    ]);
    $hasAnyFilter = $activeFilter !== 'active' || $stateFilter !== null || $selectedDate !== null || request()->anyFilled(['from', 'to']);
    $filterOptions = ['active' => 'Jadwal aktif', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan', 'all' => 'Semua riwayat'];
    if ($tentativeCount > 0 || $activeFilter === 'tentative') {
        $filterOptions = ['active' => 'Jadwal aktif', 'completed' => 'Selesai', 'tentative' => 'Tentatif (lama)', 'cancelled' => 'Dibatalkan', 'all' => 'Semua riwayat'];
    }
@endphp

<div class="page-heading">
    <div>
        <h1>Jadwal produksi</h1>
        <p>{{ $canManage ? 'Rencana pelaksanaan SPK aktif dan pantauan mingguan.' : 'Pantau rencana pelaksanaan pekerjaan yang aktif.' }}</p>
    </div>
    @if($canManage)
        <div class="heading-actions">
            <button type="button" class="btn btn-outline" data-dialog-open="dialog-new-resource"><x-icon name="plus"/>Lini produksi</button>
            <button type="button" class="btn btn-primary" data-dialog-open="dialog-set-schedule"><x-icon name="plus"/>Tetapkan jadwal</button>
        </div>
    @endif
</div>

<nav class="summary-strip is-three section-gap" aria-label="Ringkasan jadwal aktif">
    <a class="summary-kpi schedule-kpi {{ $stateFilter === 'waiting' ? 'is-active' : '' }}"
        href="{{ route('schedule.index', array_filter($baseQuery + ['week' => request('week'), 'date' => $selectedDate?->toDateString(), 'state' => $stateFilter === 'waiting' ? null : 'waiting'])) }}"
        @if($stateFilter === 'waiting') aria-current="true" @endif>
        <small>Menunggu mulai</small>
        <strong>{{ $kpis['waiting'] }}</strong>
    </a>
    <a class="summary-kpi schedule-kpi {{ $stateFilter === 'running' ? 'is-active' : '' }}"
        href="{{ route('schedule.index', array_filter($baseQuery + ['week' => request('week'), 'date' => $selectedDate?->toDateString(), 'state' => $stateFilter === 'running' ? null : 'running'])) }}"
        @if($stateFilter === 'running') aria-current="true" @endif>
        <small>Dalam produksi</small>
        <strong>{{ $kpis['running'] }}</strong>
    </a>
    <a class="summary-kpi schedule-kpi {{ $kpis['overdue'] > 0 ? 'is-alert' : '' }} {{ $stateFilter === 'overdue' ? 'is-active' : '' }}"
        href="{{ route('schedule.index', array_filter($baseQuery + ['week' => request('week'), 'date' => $selectedDate?->toDateString(), 'state' => $stateFilter === 'overdue' ? null : 'overdue'])) }}"
        @if($stateFilter === 'overdue') aria-current="true" @endif>
        <small>Melewati tenggat</small>
        <strong>{{ $kpis['overdue'] }}</strong>
    </a>
</nav>

<section class="panel section-gap week-strip-panel" aria-label="Kalender ringkas 7 hari">
    <div class="week-strip-header">
        <div class="week-strip-title">
            <h2>{{ $weekPeriodLabel }}</h2>
            @if($selectedDate)
                <a class="week-date-chip" href="{{ route('schedule.index', array_filter($baseQuery + ['week' => $weekStart->toDateString()])) }}" title="Hapus filter tanggal">
                    {{ \App\Support\Format::dateShort($selectedDate, true) }} ×
                </a>
            @endif
        </div>
        <div class="week-strip-nav">
            <a class="btn btn-outline btn-sm" href="{{ route('schedule.index', array_filter($baseQuery + ['week' => $prevWeek])) }}" aria-label="Minggu sebelumnya">‹ Sebelumnya</a>
            @if(! $isCurrentWeek)
                <a class="btn btn-outline btn-sm" href="{{ route('schedule.index', array_filter($baseQuery + ['week' => $thisWeek])) }}">Hari ini</a>
            @endif
            <a class="btn btn-outline btn-sm" href="{{ route('schedule.index', array_filter($baseQuery + ['week' => $nextWeek])) }}" aria-label="Minggu berikutnya">Berikutnya ›</a>
        </div>
    </div>
    <div class="week-strip-grid">
        @foreach($weekDays as $day)
            @php
                $dayQuery = array_filter($baseQuery + [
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
                    @endif
                </div>
                <strong class="week-day-num">{{ $day->day_num }}</strong>
                <span class="week-day-meta">
                    @if($day->count > 0)
                        {{ $day->count }} SPK{{ $day->has_alert ? ' · Kendala' : '' }}
                    @else
                        Belum ada jadwal
                    @endif
                </span>
            </a>
        @endforeach
    </div>
</section>

<section class="panel section-gap schedule-panel">
    <x-filter-bar :action="route('schedule.index')" :reset="$hasAnyFilter ? route('schedule.index') : null" :count="$slots->total().' jadwal'">
        @if($selectedDate)
            <input type="hidden" name="date" value="{{ $selectedDate->toDateString() }}">
        @endif
        @if(request('week'))
            <input type="hidden" name="week" value="{{ request('week') }}">
        @endif
        <select name="filter" aria-label="Tampilan jadwal">
            @foreach($filterOptions as $key => $label)
                <option value="{{ $key }}" @selected($activeFilter === $key)>{{ $label }}</option>
            @endforeach
        </select>
        <label>Dari <input type="date" name="from" value="{{ request('from') }}"></label>
        <label>Sampai <input type="date" name="to" value="{{ request('to') }}"></label>
    </x-filter-bar>

    <div class="table-wrap">
        <table class="schedule-table work-table {{ $showLineColumn ? 'has-line' : '' }}" role="table" aria-label="Jadwal produksi">
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">Produk</th>
                    @if($showLineColumn)
                        <th scope="col" role="columnheader">Lini</th>
                    @endif
                    <th scope="col" role="columnheader">Jadwal</th>
                    <th scope="col" role="columnheader">Petugas</th>
                    <th scope="col" role="columnheader">Status</th>
                    <th scope="col" role="columnheader" class="schedule-actions-col">Aksi</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                @forelse($slots as $entry)
                    <tr role="row">
                        <td role="cell">
                            <strong class="schedule-product-name" title="{{ $entry->product_name }}">{{ $entry->product_name }}</strong>
                            <span class="subtext">{{ $entry->kind_label }} · {{ $entry->ref_code }}</span>
                        </td>
                        @if($showLineColumn)
                            <td role="cell">
                                <span class="schedule-cell-label" aria-hidden="true">Lini</span>
                                <span class="schedule-line-text">{{ $entry->line_name }}</span>
                            </td>
                        @endif
                        <td role="cell">
                            <span class="schedule-cell-label" aria-hidden="true">Jadwal</span>
                            <strong class="tabular-nums schedule-date-range" title="{{ $entry->date_full }}">{{ $entry->date_short }}</strong>
                            @if($entry->is_overdue)
                                <span class="subtext text-red">Lewat tenggat</span>
                            @elseif($entry->material_note)
                                <span class="subtext {{ $entry->is_material_late ? 'text-red' : '' }}">{{ $entry->material_note }}</span>
                            @elseif($entry->reschedule_count > 0)
                                <span class="subtext">Diubah {{ $entry->reschedule_count }}×</span>
                            @endif
                        </td>
                        <td role="cell">
                            <span class="schedule-cell-label" aria-hidden="true">Petugas</span>
                            <span class="{{ $entry->work ? '' : 'muted' }}">{{ $entry->operator_name }}</span>
                        </td>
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
                        <td role="cell" colspan="{{ $showLineColumn ? 6 : 5 }}">
                            <x-empty title="Tidak ada jadwal yang cocok" description="{{ $selectedDate ? 'Tidak ada SPK aktif yang dijadwalkan pada tanggal ini.' : 'Jadwal otomatis tercatat saat SPK diterbitkan atau ditetapkan.' }}"/>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
{{ $slots->links() }}

@if($canManage)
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
            <x-field label="Catatan jadwal" name="reason" minlength="5" dialog="dialog-set-schedule" :required="true"/>
            <x-dialog-actions>
                <button type="submit" class="btn btn-primary">Simpan jadwal</button>
            </x-dialog-actions>
        </form>
    </x-dialog>

    {{-- Modal Tambah Lini Produksi --}}
    <x-dialog id="dialog-new-resource" title="Tambah lini produksi">
        <form class="form-stack" method="post" action="{{ route('schedule.resource') }}">
            <x-token/>
            <input type="hidden" name="_dialog" value="dialog-new-resource">
            <x-field label="Nama lini" name="name" placeholder="Contoh: Lini 2" maxlength="100" dialog="dialog-new-resource" :required="true"/>
            <x-field label="Keterangan kapasitas" name="notes" type="textarea" rows="3" dialog="dialog-new-resource" :required="true"/>
            <x-dialog-actions>
                <button type="submit" class="btn btn-primary">Simpan lini</button>
            </x-dialog-actions>
        </form>
    </x-dialog>
@endif
@endsection

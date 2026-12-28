@extends('layouts.app')
@section('title','Jadwal produksi bersama')
@section('content')
<div class="page-heading">
    <div><h1>Jadwal produksi bersama</h1><p>Pantau antrean kerja dan tanggal bahan harus siap.</p></div>
    @can('schedule.request')
        <a class="btn btn-primary" href="#ajukan-slot"><x-icon name="plus"/>Ajukan slot</a>
    @endcan
</div>
<nav class="schedule-overview" aria-label="Filter cepat status jadwal">
    @foreach([
        'tentative' => ['Tentatif', 'clock', 'yellow'],
        'confirmed' => ['Dikonfirmasi', 'check', 'green'],
        'cancelled' => ['Dibatalkan', 'close', 'blue'],
    ] as $status => [$label, $icon, $tone])
        <a class="schedule-summary" href="{{ route('schedule.index', array_filter(request()->only(['from', 'to']) + ['status' => request('status') === $status ? null : $status])) }}"
            @if(request('status') === $status) aria-current="true" @endif>
            <span class="stat-icon tone-{{ $tone }}"><x-icon :name="$icon"/></span>
            <span>{{ $label }}<strong>{{ $statusCounts[$status] ?? 0 }}</strong></span>
        </a>
    @endforeach
</nav>
<section class="panel section-gap schedule-panel">
    <x-filter-bar :action="route('schedule.index')" :reset="request()->anyFilled(['status','from','to']) ? route('schedule.index') : null" :count="$slots->total().' jadwal'">
        <select name="status" aria-label="Status jadwal">
            <option value="">Semua status</option>
            @foreach(['tentative'=>'Tentatif','confirmed'=>'Dikonfirmasi','cancelled'=>'Dibatalkan'] as $key=>$label)
                <option value="{{ $key }}" @selected(request('status')===$key)>{{ $label }}</option>
            @endforeach
        </select>
        <label>Dari <input type="date" name="from" value="{{ request('from') }}"></label>
        <label>Sampai <input type="date" name="to" value="{{ request('to') }}"></label>
    </x-filter-bar>

    <div class="table-wrap">
        <table class="schedule-table" role="table" aria-label="Jadwal produksi">
            <thead role="rowgroup">
                <tr role="row">
                    @foreach(['Sumber', 'Antrean', 'Mulai → selesai', 'Bahan siap', 'Status', 'Tindak lanjut'] as $column)
                        <th scope="col" role="columnheader">{{ $column }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody role="rowgroup">
                @forelse($slots as $slot)
                    <tr role="row">
                        <td role="cell">
                            <strong>{{ $slot->order?->number ?? $slot->productionRequest?->number }}</strong>
                            <span class="subtext">{{ $slot->order_id ? 'Custom v'.$slot->order_version : 'Restock' }} · {{ $slot->order?->title ?? $slot->productionRequest?->item?->name }}</span>
                            @if($slot->workOrder)<span class="subtext">SPK {{ $slot->workOrder->number }}</span>@endif
                        </td>
                        <td role="cell"><span class="schedule-cell-label" aria-hidden="true">Antrean</span>{{ $slot->resource->name }}</td>
                        <td role="cell">
                            <span class="schedule-cell-label" aria-hidden="true">Mulai → selesai</span>
                            {{ $slot->start_date->format('d M Y') }}<br>{{ $slot->end_date->format('d M Y') }}
                            @if($slot->reschedule_count > 0)
                                <span class="subtext">Diubah {{ $slot->reschedule_count }}× · {{ $slot->rescheduler?->name ?? 'Kepala Produksi' }}</span>
                            @endif
                            @if($slot->status==='confirmed' && $slot->end_date->lt(today()) && $slot->workOrder?->status!=='closed')
                                <span class="subtext text-red">Lewat rencana selesai; periksa realisasi</span>
                            @endif
                        </td>
                        <td role="cell"><span class="schedule-cell-label" aria-hidden="true">Bahan siap</span>{{ $slot->material_due_date->format('d M Y') }}</td>
                        <td role="cell">
                            <span class="schedule-cell-label" aria-hidden="true">Status</span><x-badge :value="$slot->label" :tone="match($slot->status) {'confirmed' => 'green', 'tentative' => 'yellow', default => null}"/>
                            @if($slot->status==='tentative')
                                <span class="subtext">{{ $slot->expires_at?->isPast() ? 'Kedaluwarsa, ajukan ulang' : 'Berlaku hingga '.$slot->expires_at?->format('d/m H:i') }}</span>
                            @endif
                        </td>
                        <td role="cell" class="schedule-actions">
                            @if($slot->workOrder)
                                @can('work.read',$slot->workOrder)<a class="btn-link" href="{{ route('production.show',$slot->workOrder) }}">Buka pekerjaan</a>@endcan
                            @elseif($slot->order)
                                @can('sales.manage')<a class="btn-link" href="{{ route('orders.show',$slot->order) }}">Buka pesanan</a>@endcan
                            @endif
                            @can('production.manage')
                                @if(!$slot->work_order_id && $slot->status!=='cancelled' && !$slot->order?->current_agreement)
                                    <details>
                                        <summary>Keputusan jadwal</summary>
                                        <form method="post" class="compact-form" action="{{ route('schedule.decide',$slot) }}">
                                            <x-token/>
                                            <x-field label="Alasan keputusan" name="reason" :required="true"/>
                                            <div class="heading-actions">
                                                @if($slot->status==='tentative' && $slot->expires_at?->isFuture())
                                                    <button class="btn btn-primary btn-sm" name="decision" value="confirm">Konfirmasi slot</button>
                                                @endif
                                                <button class="btn btn-outline btn-sm" name="decision" value="cancel">Batalkan slot</button>
                                            </div>
                                        </form>
                                    </details>
                                @endif
                                @if($slot->status !== 'cancelled' && (! $slot->workOrder || $slot->workOrder->status !== 'closed'))
                                    @php
                                        $resDialogId = 'reschedule-dialog-'.$slot->id;
                                        $earliest = $slot->earliestProgressDate();
                                        $latest = $slot->latestProgressDate();
                                        $isRunningSlot = $slot->workOrder && ($slot->workOrder->status === 'running' || $earliest !== null);
                                    @endphp
                                    <button type="button" class="btn btn-outline btn-sm" data-dialog-open="{{ $resDialogId }}">Reschedule slot</button>
                                    <x-dialog :id="$resDialogId" title="Reschedule jadwal · {{ $slot->workOrder?->number ?? $slot->order?->number ?? $slot->productionRequest?->number }}">
                                        <form method="post" action="{{ route('schedule.reschedule', $slot) }}" class="form-stack">
                                            <x-token/>
                                            <input type="hidden" name="_dialog" value="{{ $resDialogId }}">
                                            @if($isRunningSlot)
                                                <div class="inline-note is-warning">
                                                    <strong>Peringatan dampak SPK berjalan ({{ $slot->workOrder->number }}):</strong>
                                                    @if($earliest || $latest)
                                                        Progres/batch telah tercatat{{ $earliest ? ' sejak '.$earliest->format('d/m/Y') : '' }}{{ $latest ? ' hingga '.$latest->format('d/m/Y') : '' }}. Pemotongan tanggal melewati progres tercatat dilarang oleh server.
                                                    @else
                                                        SPK sudah aktif berjalan. Tinjau kesiapan bahan dan kapasitas antrean sebelum mengubah jadwal.
                                                    @endif
                                                </div>
                                            @endif
                                            <x-field label="Antrean kerja eksklusif" name="schedule_resource_id" :dialog="$resDialogId" :required="true">
                                                <select name="schedule_resource_id" id="resched-res-{{ $slot->id }}" data-select-search="Cari antrean kerja" required>
                                                    @foreach($resources as $resource)
                                                        <option value="{{ $resource->id }}" @selected(old('_dialog') === $resDialogId ? old('schedule_resource_id') == $resource->id : $slot->schedule_resource_id == $resource->id)>{{ $resource->name }}</option>
                                                    @endforeach
                                                </select>
                                            </x-field>
                                            <div class="form-grid">
                                                <x-field label="Tanggal mulai baru" name="start_date" type="date" :value="$slot->start_date->toDateString()" :dialog="$resDialogId" :required="true"/>
                                                <x-field label="Tanggal selesai baru" name="end_date" type="date" :value="$slot->end_date->toDateString()" :dialog="$resDialogId" :required="true"/>
                                                <x-field label="Bahan harus siap" name="material_due_date" type="date" :value="$slot->material_due_date->toDateString()" :dialog="$resDialogId" :required="true"/>
                                            </div>
                                            <x-field label="Alasan perubahan jadwal" name="reason" type="textarea" minlength="5" :dialog="$resDialogId" :required="true"/>
                                            <x-dialog-actions>
                                                <button class="btn btn-primary">Simpan jadwal baru</button>
                                            </x-dialog-actions>
                                        </form>
                                    </x-dialog>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr role="row"><td role="cell" colspan="6"><x-empty title="Belum ada jadwal" description="Ajukan slot dari draf Custom atau kebutuhan Restock sebelum menjanjikan waktu produksi."/></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
{{ $slots->links() }}
@can('schedule.request')<section class="panel section-gap" id="ajukan-slot"><div class="panel-header"><div><h2>Ajukan slot tentatif</h2><p>Slot berlaku 48 jam dan perlu dikonfirmasi Kepala Produksi.</p></div></div><form class="panel-body form-grid" method="post" action="{{ route('schedule.store') }}"><x-token/><x-field label="Pesanan Custom (pilih salah satu sumber)" name="order_id"><select name="order_id" data-select-search="Cari pesanan Custom"><option value="">Pilih pesanan</option>@foreach($orders as $order)<option value="{{ $order->id }}" @selected((string)request('order')===(string)$order->id)>{{ $order->number }} · {{ $order->title }} · target {{ $order->due_date->format('d/m/Y') }}</option>@endforeach</select></x-field>@can('production.manage')<x-field label="Atau kebutuhan Restock" name="production_request_id"><select name="production_request_id" data-select-search="Cari kebutuhan Restock"><option value="">Pilih Restock</option>@foreach($restocks as $restock)<option value="{{ $restock->id }}">{{ $restock->number }} · {{ $restock->item->name }}</option>@endforeach</select></x-field>@endcan<x-field label="Antrean kerja" name="schedule_resource_id"><select name="schedule_resource_id" data-select-search="Cari antrean kerja" required>@foreach($resources as $resource)<option value="{{ $resource->id }}">{{ $resource->name }}</option>@endforeach</select></x-field><x-field label="Rencana mulai" name="start_date" type="date" :min="today()->toDateString()" :required="true"/><x-field label="Rencana selesai" name="end_date" type="date" :min="today()->toDateString()" :required="true"/><x-field label="Bahan harus siap" name="material_due_date" type="date" :required="true"/><x-field label="Dasar estimasi / alasan perubahan" name="reason" :required="true"/><button class="btn btn-primary">Periksa bentrok & ajukan slot</button></form></section>@endcan
@can('production.manage')<details class="accordion section-gap"><summary>Daftarkan antrean kerja terpisah</summary><form class="accordion-content form-grid" method="post" action="{{ route('schedule.resource') }}"><x-token/><x-field label="Nama lini / kelompok kerja" name="name" maxlength="100" :required="true"/><x-field label="Dasar kapasitas & tanggung jawab" name="notes" type="textarea" hint="Antrean yang terpisah berarti pekerjaan dapat berjalan bersamaan. Jangan membuat resource semu untuk melewati bentrok." :required="true"/><button class="btn btn-outline">Simpan antrean kerja</button></form></details>@endcan
@endsection

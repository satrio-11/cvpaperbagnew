@extends('layouts.app')
@section('title','Jadwal produksi bersama')
@section('content')
@php
    $isSalesViewer = auth()->user()->role === 'sales';
    $tentativeCount = (int) ($statusCounts['tentative'] ?? 0);
@endphp
<div class="page-heading">
    <div>
        <h1>Jadwal produksi bersama</h1>
        <p>{{ $isSalesViewer ? 'Pantau kepadatan antrean produksi sebelum menjanjikan tanggal selesai ke pelanggan.' : 'Pantau antrean kerja, jadwal terkonfirmasi, dan tenggat kesiapan bahan.' }}</p>
    </div>
    @can('production.manage')
        <div class="heading-actions">
            <button type="button" class="btn btn-outline" data-dialog-open="dialog-new-resource"><x-icon name="plus"/>Antrean kerja</button>
            <button type="button" class="btn btn-primary" data-dialog-open="dialog-set-schedule"><x-icon name="plus"/>Tetapkan jadwal</button>
        </div>
    @endcan
</div>

<nav class="summary-strip section-gap" aria-label="Ringkasan dan filter cepat status jadwal">
    <a class="summary-kpi schedule-kpi {{ request('status') === 'confirmed' ? 'is-active' : '' }}"
        href="{{ route('schedule.index', array_filter(request()->only(['from', 'to']) + ['status' => request('status') === 'confirmed' ? null : 'confirmed'])) }}"
        @if(request('status') === 'confirmed') aria-current="true" @endif>
        <small>Dikonfirmasi</small>
        <strong>{{ $statusCounts['confirmed'] ?? 0 }} jadwal</strong>
        <span class="subtext">Aktif &amp; mengunci antrean</span>
    </a>
    @if($tentativeCount > 0 || request('status') === 'tentative')
        <a class="summary-kpi schedule-kpi {{ request('status') === 'tentative' ? 'is-active' : '' }}"
            href="{{ route('schedule.index', array_filter(request()->only(['from', 'to']) + ['status' => request('status') === 'tentative' ? null : 'tentative'])) }}"
            @if(request('status') === 'tentative') aria-current="true" @endif>
            <small>Tentatif (lama)</small>
            <strong>{{ $tentativeCount }} jadwal</strong>
            <span class="subtext">Perlu keputusan Kepala Produksi</span>
        </a>
    @endif
    <a class="summary-kpi schedule-kpi {{ request('status') === 'cancelled' ? 'is-active' : '' }}"
        href="{{ route('schedule.index', array_filter(request()->only(['from', 'to']) + ['status' => request('status') === 'cancelled' ? null : 'cancelled'])) }}"
        @if(request('status') === 'cancelled') aria-current="true" @endif>
        <small>Dibatalkan</small>
        <strong>{{ $statusCounts['cancelled'] ?? 0 }} jadwal</strong>
        <span class="subtext">Riwayat pembatalan slot</span>
    </a>
    <div class="summary-kpi">
        <small>Antrean Kerja Aktif</small>
        <strong>{{ $resources->count() }} lini</strong>
        <span class="subtext">{{ $isSalesViewer ? 'Tampilan pantau (baca saja)' : 'Resource eksklusif anti-bentrok' }}</span>
    </div>
</nav>

<section class="panel section-gap schedule-panel">
    <x-filter-bar :action="route('schedule.index')" :reset="request()->anyFilled(['status','from','to']) ? route('schedule.index') : null" :count="$slots->total().' jadwal'">
        <select name="status" aria-label="Status jadwal">
            <option value="">Semua status</option>
            @foreach(['confirmed'=>'Dikonfirmasi','cancelled'=>'Dibatalkan'] + ($tentativeCount > 0 ? ['tentative'=>'Tentatif (lama)'] : []) as $key=>$label)
                <option value="{{ $key }}" @selected(request('status')===$key)>{{ $label }}</option>
            @endforeach
        </select>
        <label>Dari <input type="date" name="from" value="{{ request('from') }}"></label>
        <label>Sampai <input type="date" name="to" value="{{ request('to') }}"></label>
    </x-filter-bar>

    <div class="table-wrap">
        <table class="schedule-table work-table" role="table" aria-label="Jadwal produksi">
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
                            <strong>{{ $slot->start_date->format('d M Y') }}</strong> – {{ $slot->end_date->format('d M Y') }}
                            @if($slot->reschedule_count > 0)
                                <span class="subtext">Diubah {{ $slot->reschedule_count }}× · {{ $slot->rescheduler?->name ?? 'Kepala Produksi' }}</span>
                            @endif
                            @if($slot->status==='confirmed' && $slot->end_date->lt(today()) && $slot->workOrder?->status!=='closed')
                                <span class="subtext text-red">Lewat rencana selesai; periksa realisasi</span>
                            @endif
                        </td>
                        <td role="cell"><span class="schedule-cell-label" aria-hidden="true">Bahan siap</span>{{ $slot->material_due_date->format('d M Y') }}</td>
                        <td role="cell">
                            <span class="schedule-cell-label" aria-hidden="true">Status</span>
                            <x-badge :value="$slot->label" :tone="match($slot->status) {'confirmed' => 'green', 'tentative' => 'yellow', default => 'gray'}"/>
                            @if($slot->status==='tentative')
                                <span class="subtext">{{ $slot->expires_at?->isPast() ? 'Kedaluwarsa' : 'Hingga '.$slot->expires_at?->format('d/m H:i') }}</span>
                            @endif
                        </td>
                        <td role="cell" class="schedule-actions">
                            <div class="table-actions">
                                @if($slot->workOrder)
                                    @can('work.read',$slot->workOrder)<a class="btn btn-outline btn-sm" href="{{ route('production.show',$slot->workOrder) }}">Buka SPK</a>@endcan
                                @elseif($slot->productionRequest && auth()->user()->can('production.manage'))
                                    <a class="btn btn-outline btn-sm" href="{{ route('production.need', $slot->productionRequest) }}">Detail kebutuhan</a>
                                @elseif($slot->order)
                                    @can('order.read',$slot->order)
                                        @php
                                            $slotNeed = $slot->order->lines->map->productionRequest->filter()->first();
                                        @endphp
                                        @if(auth()->user()->can('production.manage') && ! auth()->user()->can('sales.private') && $slotNeed)
                                            <a class="btn btn-outline btn-sm" href="{{ route('production.need', $slotNeed) }}">Detail kebutuhan</a>
                                        @else
                                            <a class="btn btn-outline btn-sm" href="{{ route('orders.show',$slot->order) }}">Buka pesanan</a>
                                        @endif
                                    @endcan
                                @endif
                                @can('production.manage')
                                    @if(!$slot->work_order_id && $slot->status!=='cancelled')
                                        @php $decideDialogId = 'decide-slot-'.$slot->id; @endphp
                                        <button type="button" class="btn btn-outline btn-sm" data-dialog-open="{{ $decideDialogId }}">
                                            {{ $slot->status === 'tentative' ? 'Putuskan slot' : 'Batalkan' }}
                                        </button>
                                    @endif
                                    @if($slot->status !== 'cancelled' && (! $slot->workOrder || $slot->workOrder->status !== 'closed'))
                                        @php $resDialogId = 'reschedule-dialog-'.$slot->id; @endphp
                                        <button type="button" class="btn btn-outline btn-sm" data-dialog-open="{{ $resDialogId }}">Reschedule slot</button>
                                    @endif
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr role="row"><td role="cell" colspan="6"><x-empty title="Belum ada jadwal" description="Jadwal otomatis tercatat saat Kepala Produksi menerbitkan SPK atau menetapkan jadwal produksi."/></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
{{ $slots->links() }}

@can('production.manage')
    {{-- Modals Keputusan & Reschedule per slot --}}
    @foreach($slots as $slot)
        @if(!$slot->work_order_id && $slot->status!=='cancelled')
            @php $decideDialogId = 'decide-slot-'.$slot->id; @endphp
            <x-dialog :id="$decideDialogId" :title="($slot->status === 'tentative' ? 'Keputusan slot · ' : 'Batalkan jadwal · ').($slot->order?->number ?? $slot->productionRequest?->number)">
                <form method="post" class="form-stack" action="{{ route('schedule.decide',$slot) }}">
                    <x-token/>
                    <input type="hidden" name="_dialog" value="{{ $decideDialogId }}">
                    <x-field label="Alasan keputusan" name="reason" type="textarea" minlength="5" :dialog="$decideDialogId" :required="true"/>
                    <x-dialog-actions>
                        @if($slot->status==='tentative' && $slot->expires_at?->isFuture())
                            <button class="btn btn-primary" name="decision" value="confirm">Konfirmasi slot</button>
                        @endif
                        <button class="btn btn-danger" name="decision" value="cancel">Batalkan slot</button>
                    </x-dialog-actions>
                </form>
            </x-dialog>
        @endif
        @if($slot->status !== 'cancelled' && (! $slot->workOrder || $slot->workOrder->status !== 'closed'))
            @php
                $resDialogId = 'reschedule-dialog-'.$slot->id;
                $earliest = $slot->earliestProgressDate();
                $latest = $slot->latestProgressDate();
                $isRunningSlot = $slot->workOrder && ($slot->workOrder->status === 'running' || $earliest !== null);
            @endphp
            <x-dialog :id="$resDialogId" title="Reschedule jadwal · {{ $slot->workOrder?->number ?? $slot->order?->number ?? $slot->productionRequest?->number }}" class="dialog-wide">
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
                    <div class="form-grid three">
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
    @endforeach

    {{-- Modal Tetapkan Jadwal Baru (langsung status confirmed) --}}
    <x-dialog id="dialog-set-schedule" title="Tetapkan jadwal produksi" class="dialog-wide">
        <form class="form-stack" method="post" action="{{ route('schedule.store') }}">
            <x-token/>
            <input type="hidden" name="_dialog" value="dialog-set-schedule">
            <p class="inline-note">Jadwal yang ditetapkan Kepala Produksi langsung berstatus <strong>Dikonfirmasi</strong> setelah lulus cek anti-bentrok antrean eksklusif.</p>
            <div class="form-grid">
                <x-field label="Pesanan Custom (pilih salah satu sumber)" name="order_id" dialog="dialog-set-schedule">
                    <select name="order_id" data-select-search="Cari pesanan Custom">
                        <option value="">Pilih pesanan Custom</option>
                        @foreach($orders as $order)
                            <option value="{{ $order->id }}" @selected((string)request('order')===(string)$order->id || (old('_dialog')==='dialog-set-schedule' && (string)old('order_id')===(string)$order->id))>
                                {{ $order->number }} · {{ $order->title }} · target {{ $order->due_date->format('d/m/Y') }}
                            </option>
                        @endforeach
                    </select>
                </x-field>
                <x-field label="Atau kebutuhan Restock" name="production_request_id" dialog="dialog-set-schedule">
                    <select name="production_request_id" data-select-search="Cari kebutuhan Restock">
                        <option value="">Pilih Restock</option>
                        @foreach($restocks as $restock)
                            <option value="{{ $restock->id }}" @selected(old('_dialog')==='dialog-set-schedule' && (string)old('production_request_id')===(string)$restock->id)>
                                {{ $restock->number }} · {{ $restock->item->name }} ({{ $restock->remaining }} pcs)
                            </option>
                        @endforeach
                    </select>
                </x-field>
            </div>
            <x-field label="Antrean kerja eksklusif" name="schedule_resource_id" dialog="dialog-set-schedule" :required="true">
                <select name="schedule_resource_id" data-select-search="Cari antrean kerja" required>
                    @foreach($resources as $resource)
                        <option value="{{ $resource->id }}" @selected(old('_dialog')==='dialog-set-schedule' && (string)old('schedule_resource_id')===(string)$resource->id)>{{ $resource->name }}</option>
                    @endforeach
                </select>
            </x-field>
            <div class="form-grid three">
                <x-field label="Rencana mulai" name="start_date" type="date" :min="today()->toDateString()" :value="today()->toDateString()" dialog="dialog-set-schedule" :required="true"/>
                <x-field label="Rencana selesai" name="end_date" type="date" :min="today()->toDateString()" :value="today()->addDays(3)->toDateString()" dialog="dialog-set-schedule" :required="true"/>
                <x-field label="Bahan harus siap" name="material_due_date" type="date" :value="today()->toDateString()" dialog="dialog-set-schedule" :required="true"/>
            </div>
            <x-field label="Dasar estimasi / catatan jadwal" name="reason" minlength="5" dialog="dialog-set-schedule" :required="true"/>
            <x-dialog-actions>
                <button class="btn btn-primary">Periksa bentrok &amp; tetapkan jadwal</button>
            </x-dialog-actions>
        </form>
    </x-dialog>

    {{-- Modal Daftarkan Antrean Kerja Terpisah --}}
    <x-dialog id="dialog-new-resource" title="Daftarkan antrean kerja terpisah">
        <form class="form-stack" method="post" action="{{ route('schedule.resource') }}">
            <x-token/>
            <input type="hidden" name="_dialog" value="dialog-new-resource">
            <x-field label="Nama lini / kelompok kerja" name="name" maxlength="100" dialog="dialog-new-resource" :required="true"/>
            <x-field label="Dasar kapasitas &amp; tanggung jawab" name="notes" type="textarea" hint="Antrean yang terpisah berarti pekerjaan dapat berjalan bersamaan. Jangan membuat resource semu untuk melewati bentrok." dialog="dialog-new-resource" :required="true"/>
            <x-dialog-actions>
                <button class="btn btn-primary">Simpan antrean kerja</button>
            </x-dialog-actions>
        </form>
    </x-dialog>
@endcan
@endsection

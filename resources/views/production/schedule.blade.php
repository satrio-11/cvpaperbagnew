@extends('layouts.app')
@section('title','Jadwal produksi bersama')
@section('content')
<div class="page-heading">
    <div><h1>Jadwal produksi bersama</h1><p>Pantau antrean kerja dan tanggal bahan harus siap.</p></div>
</div>
<nav class="schedule-overview" aria-label="Filter cepat status jadwal">
    @foreach([
        'tentative' => ['Menunggu konfirmasi', 'clock', 'yellow'],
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
                            @can('production.manage')
                                @php($source = $slot->order ?? $slot->productionRequest)
                                @php($spec = $slot->order?->specification ?? [])
                                <span class="subtext">{{ $slot->order?->lines->sum('quantity') ?? $slot->productionRequest?->quantity }} pcs · Target {{ $source?->due_date ? \Illuminate\Support\Carbon::parse($source->due_date)->format('d/m/Y') : '—' }}</span>
                                @if($spec)<span class="subtext">{{ collect($spec)->only(['material','grammage','dimensions','handle','finishing'])->join(' · ') }}</span>@endif
                                @if($source?->due_date && $slot->end_date->gt($source->due_date))<span class="subtext text-red">Usulan melampaui target pelanggan.</span>@endif
                                <span class="subtext">{{ $materialRisks[$slot->id] }}</span>
                            @endcan
                            @if($slot->workOrder)<span class="subtext">SPK {{ $slot->workOrder->number }}</span>@endif
                        </td>
                        <td role="cell"><span class="schedule-cell-label" aria-hidden="true">Antrean</span>{{ $slot->resource->name }}</td>
                        <td role="cell">
                            <span class="schedule-cell-label" aria-hidden="true">Mulai → selesai</span>
                            {{ $slot->start_date->format('d M Y') }}<br>{{ $slot->end_date->format('d M Y') }}
                            @if($slot->preparation_date)<span class="subtext">Persiapan {{ $slot->preparation_date->format('d/m/Y') }}</span>@endif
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
                                    <form method="post" class="schedule-decision" action="{{ route('schedule.decide',$slot) }}">
                                        <x-token/>
                                        @if($slot->status === 'tentative' && $slot->expires_at?->isFuture())
                                            <button class="btn btn-primary schedule-confirm" name="decision" value="confirm">Konfirmasi jadwal</button>
                                        @elseif($slot->status === 'tentative')
                                            <button class="btn btn-outline schedule-confirm" name="decision" value="renew">Perbarui permintaan</button>
                                        @endif
                                        <details @if($errors->has('operation') && old('schedule_slot_id') == $slot->id) open @endif>
                                            <summary>Ubah rencana</summary>
                                            <input type="hidden" name="schedule_slot_id" value="{{ $slot->id }}">
                                            <label>Antrean <select name="schedule_resource_id">
                                                @foreach($resources as $resource)<option value="{{ $resource->id }}" @selected(old('schedule_slot_id') == $slot->id ? old('schedule_resource_id') == $resource->id : $slot->schedule_resource_id == $resource->id)>{{ $resource->name }}</option>@endforeach
                                            </select></label>
                                            @foreach(['preparation_date'=>'Mulai persiapan','material_due_date'=>'Bahan siap','end_date'=>'Target selesai'] as $field => $label)
                                                <label>{{ $label }} <input type="date" name="{{ $field }}" value="{{ old('schedule_slot_id') == $slot->id ? old($field) : '' }}"></label>
                                            @endforeach
                                            <label>Alasan <input name="reason" maxlength="2000" value="{{ old('schedule_slot_id') == $slot->id ? old('reason') : '' }}"></label>
                                            <p class="subtext">{{ $slot->reason }}. Isi tanggal hanya untuk mengubah usulan.</p>
                                            <button class="btn btn-outline schedule-confirm" name="decision" value="cancel">Batalkan</button>
                                        </details>
                                    </form>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr role="row"><td role="cell" colspan="6"><x-empty :title="request('status') === 'tentative' ? 'Tidak ada jadwal tentatif' : 'Tidak ada jadwal sesuai filter'"/>
                        @can('production.manage')
                            @if(request('status') === 'tentative' && ($statusCounts['confirmed'] ?? 0) > 0)
                                <a class="btn-link" href="{{ route('schedule.index',['status'=>'confirmed']) }}">Lihat jadwal yang dikonfirmasi</a>
                            @endif
                        @endcan
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
{{ $slots->links() }}
@can('production.manage')<details class="accordion section-gap"><summary>Daftarkan antrean kerja terpisah</summary><form class="accordion-content form-grid" method="post" action="{{ route('schedule.resource') }}"><x-token/><x-field label="Nama lini / kelompok kerja" name="name" maxlength="100" :required="true"/><x-field label="Dasar kapasitas & tanggung jawab" name="notes" type="textarea" hint="Antrean yang terpisah berarti pekerjaan dapat berjalan bersamaan. Jangan membuat resource semu untuk melewati bentrok." :required="true"/><button class="btn btn-outline">Simpan antrean kerja</button></form></details>@endcan
@endsection

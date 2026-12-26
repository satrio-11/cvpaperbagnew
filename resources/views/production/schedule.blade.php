@extends('layouts.app')
@section('title','Jadwal produksi bersama')
@section('content')
<div class="page-heading">
    <div>
        <h1>Jadwal produksi bersama</h1>
        <p>Koordinasi antrean produksi Custom &amp; Restock antara Penjualan, Produksi, dan tanggal siap bahan Gudang.</p>
    </div>
    <div class="heading-actions">
        @can('production.manage')<a class="btn btn-outline" href="{{ route('production.index') }}#needs"><x-icon name="factory"/>Kebutuhan &amp; SPK</a>@endcan
        @can('warehouse.view')<a class="btn btn-outline" href="{{ route('warehouse.tasks',['group'=>'out']) }}"><x-icon name="truck"/>Tugas bahan Gudang</a>@endcan
    </div>
</div>

<div class="metric-row">
    <div class="metric"><small>Antrean terjadwal aktif</small><strong>{{ $queueSummary['active_count'] }} slot</strong></div>
    <div class="metric"><small>Kebutuhan menunggu SPK</small><strong>{{ $queueSummary['unscheduled_needs'] }} item</strong></div>
    <div class="metric"><small>Perkiraan mulai slot baru</small><strong>{{ $queueSummary['earliest_start']->translatedFormat('d M Y') }}</strong></div>
</div>

<section class="panel filter-panel">
    <nav class="tabs" aria-label="Filter jenis jadwal">
        <a class="tab {{ !$type ? 'active' : '' }}" href="{{ route('production.schedule') }}">Semua jadwal</a>
        <a class="tab {{ $type==='custom' ? 'active' : '' }}" href="{{ route('production.schedule',['type'=>'custom']) }}">Custom</a>
        <a class="tab {{ $type==='restock' ? 'active' : '' }}" href="{{ route('production.schedule',['type'=>'restock']) }}">Restock</a>
    </nav>
</section>

@if($unscheduled->isNotEmpty())
<section class="panel section-gap">
    <div class="panel-header"><div><h2>Kebutuhan belum dijadwalkan</h2><p>Tetapkan rencana mulai, target selesai, dan tanggal bahan siap oleh Gudang.</p></div><span class="count-pill">{{ $unscheduled->count() }}</span></div>
    <div class="table-wrap"><table><thead><tr><th>Kebutuhan</th><th>Jenis</th><th>Jumlah</th><th>Tenggat</th><th>Jadwalkan</th></tr></thead><tbody>
    @foreach($unscheduled as $need)
        <tr>
            <td><strong>{{ $need->number }}</strong><span class="subtext">{{ $need->item->name }}</span></td>
            <td>{{ ucfirst($need->type) }}</td>
            <td>{{ $need->remaining }} pcs</td>
            <td>{{ \Carbon\Carbon::parse($need->due_date)->format('d/m/Y') }}</td>
            <td>
                @can('production.schedule.manage')
                    <details class="accordion"><summary>Atur jadwal</summary>
                        <form method="post" action="{{ route('production.schedule.need',$need) }}" class="accordion-content compact-form">
                            <x-token/>
                            <x-field label="Bahan siap" name="material_due_date" type="date" :value="today()->toDateString()" :required="true"/>
                            <x-field label="Mulai" name="planned_start" type="date" :value="today()->addDay()->toDateString()" :required="true"/>
                            <x-field label="Selesai" name="planned_end" type="date" :value="\Carbon\Carbon::parse($need->due_date)->toDateString()" :required="true"/>
                            <div><button class="btn btn-primary btn-sm">Simpan jadwal</button></div>
                        </form>
                    </details>
                @else
                    <span class="muted">Menunggu jadwal Kepala Produksi</span>
                @endcan
            </td>
        </tr>
    @endforeach
    </tbody></table></div>
</section>
@endif

<section class="panel section-gap">
    <div class="panel-header"><div><h2>Daftar jadwal produksi</h2><p>Tanggal bahan siap menjadi acuan Gudang agar pengadaan dan serah bahan tidak terlambat.</p></div></div>
    <div class="table-wrap"><table><thead><tr><th>Pekerjaan / SPK</th><th>Jenis</th><th>Bahan wajib siap</th><th>Mulai – selesai</th><th>Status</th><th>Tindakan</th></tr></thead><tbody>
    @forelse($schedules as $slot)
        <tr>
            <td>
                @if($slot->workOrder && auth()->user()->can('work.read', $slot->workOrder))
                    <a class="document-link" href="{{ route('production.show',$slot->workOrder) }}">{{ $slot->workOrder->number }} · {{ $slot->title }}</a>
                @else
                    <strong>{{ $slot->workOrder?->number ?? $slot->productionRequest?->number ?? 'Jadwal' }} · {{ $slot->title }}</strong>
                @endif
                @if($slot->workOrder)<span class="subtext">Operator: {{ $slot->workOrder->operator->name }}</span>@endif
                @if($slot->reschedule_reason)<span class="subtext">Reschedule: {{ $slot->reschedule_reason }}</span>@endif
            </td>
            <td>{{ ucfirst($slot->schedule_type) }}</td>
            <td><strong>{{ $slot->material_due_date?->format('d/m/Y') ?? '—' }}</strong></td>
            <td>{{ $slot->planned_start->format('d/m/Y') }} – {{ $slot->planned_end->format('d/m/Y') }}</td>
            <td><x-badge :value="$slot->label"/></td>
            <td>
                @can('production.schedule.manage')
                    @if($slot->status !== 'completed')
                        <details class="accordion"><summary>Reschedule</summary>
                            <form method="post" action="{{ route('production.schedule.reschedule',$slot) }}" class="accordion-content compact-form">
                                <x-token/>
                                <x-field label="Bahan siap" name="material_due_date" type="date" :value="$slot->material_due_date?->toDateString() ?? $slot->planned_start->toDateString()" :required="true"/>
                                <x-field label="Mulai baru" name="planned_start" type="date" :value="$slot->planned_start->toDateString()" :required="true"/>
                                <x-field label="Selesai baru" name="planned_end" type="date" :value="$slot->planned_end->toDateString()" :required="true"/>
                                <div class="full-width"><x-field label="Alasan reschedule" name="reason" minlength="5" :required="true"/></div>
                                <button class="btn btn-primary btn-sm full-width">Simpan perubahan</button>
                            </form>
                        </details>
                    @else
                        <span class="muted">Selesai</span>
                    @endif
                @else
                    <span class="muted">Terlihat lintas divisi</span>
                @endcan
            </td>
        </tr>
    @empty
        <tr><td colspan="6"><x-empty title="Belum ada jadwal produksi" description="Terbitkan SPK atau jadwalkan kebutuhan produksi untuk mengisi kalender kerja bersama." icon="calendar"/></td></tr>
    @endforelse
    </tbody></table></div>
    {{ $schedules->links() }}
</section>
@endsection

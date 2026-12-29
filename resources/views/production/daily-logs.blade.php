@if($dailyLogs->isNotEmpty())
<section class="panel" id="hasil-harian">
    <div class="panel-header">
        <div>
            <h2>Riwayat hasil harian</h2>
            <p>Tercatat otomatis saat Operator mencatat hasil atau mengajukan QC.</p>
        </div>
        <span class="count-pill">{{ $dailyLogs->count() }} catatan</span>
    </div>
    <div class="table-wrap">
        <table class="work-table">
            <thead>
                <tr>
                    <th>Tanggal &amp; tahap</th>
                    <th>Hasil aktual</th>
                    <th>Status alokasi</th>
                    <th>Operator &amp; catatan</th>
                </tr>
            </thead>
            <tbody>
            @foreach($dailyLogs as $log)
                @php
                    $allocated = (int) $log->allocations->sum('quantity');
                @endphp
                <tr>
                    <td>
                        {{ $log->work_date->format('d/m/Y') }}
                        <span class="subtext">{{ $log->stage->name }} · {{ $log->started_at->format('H:i') }}–{{ $log->finished_at->format('H:i') }}</span>
                    </td>
                    <td><strong>{{ $log->quantity }} pcs</strong></td>
                    <td>{{ $allocated }} pcs tercatat{{ $log->unsubmitted > 0 ? ' · '.$log->unsubmitted.' belum disetor' : '' }}</td>
                    <td>{{ $log->operator->name }}<span class="subtext">{{ $log->notes }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>
@endif

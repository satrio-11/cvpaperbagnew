@if($dailyLogs->isNotEmpty())
<section class="panel" id="hasil-harian">
    <div class="panel-header">
        <div>
            <h2>Riwayat hasil harian</h2>
        </div>
        <span class="count-pill">{{ $dailyLogs->count() }} catatan</span>
    </div>
    <div class="table-wrap">
        <table class="work-table">
            <thead>
                <tr>
                    <th>Tanggal &amp; tahap</th>
                    <th>Hasil aktual</th>
                    <th>Operator &amp; catatan</th>
                </tr>
            </thead>
            <tbody>
            @foreach($dailyLogs as $log)
                <tr>
                    <td>
                        {{ $log->work_date->format('d/m/Y') }}
                        <span class="subtext">{{ $log->stage->name }} · {{ $log->started_at->format('H:i') }}–{{ $log->finished_at->format('H:i') }}</span>
                    </td>
                    <td><strong>{{ $log->quantity }} pcs</strong>@if($log->unsubmitted > 0)<span class="subtext text-red">{{ $log->unsubmitted }} pcs belum disetor</span>@endif</td>
                    <td>{{ $log->operator->name }}<span class="subtext">{{ $log->notes }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>
@endif

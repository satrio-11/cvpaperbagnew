<section class="panel" id="hasil-harian">
    <div class="panel-header">
        <div>
            <h2>Log kerja harian</h2>
            <p>Setiap log mencatat hasil baru pada rentang jam kerja. Alokasi ke setoran QC mencegah penghitungan ganda (misal 200 + 300 = 500).</p>
        </div>
    </div>
    <div class="table-wrap">
        <table class="work-table">
            <thead>
                <tr>
                    <th>Tanggal &amp; tahap</th>
                    <th>Target</th>
                    <th>Hasil aktual</th>
                    <th>Teralokasi / sisa</th>
                    <th>Operator &amp; kendala</th>
                </tr>
            </thead>
            <tbody>
            @forelse($dailyLogs as $log)
                @php($allocated = (int) $log->allocations->sum('quantity'))
                <tr>
                    <td>
                        {{ $log->work_date->format('d/m/Y') }}
                        <span class="subtext">{{ $log->stage->name }} · {{ $log->started_at->format('H:i') }}–{{ $log->finished_at->format('H:i') }}</span>
                    </td>
                    <td>{{ $log->target }} pcs</td>
                    <td><strong>{{ $log->quantity }} pcs</strong></td>
                    <td>{{ $allocated }} disetor · {{ $log->unsubmitted }} belum disetor</td>
                    <td>{{ $log->operator->name }}<span class="subtext">{{ $log->notes }}</span></td>
                </tr>
            @empty
                <tr><td colspan="5"><x-empty title="Belum ada log harian" description="Operator dapat mencatat hasil harian setelah tahap dimulai; berakhirnya jam kerja tidak otomatis meloloskan QC." icon="clock"/></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @can('production.operate')
        @if($work->operator_id === auth()->id() && $work->status !== 'closed' && ! $work->isHeld())
            <div class="panel-body">
                @foreach($work->stages as $stage)
                    @if($stage->started_at)
                        <details class="accordion">
                            <summary>Catat hasil harian · {{ $stage->name }}</summary>
                            <form class="accordion-content form-grid" method="post" action="{{ route('stages.action', [$stage, 'daily']) }}">
                                <x-token/>
                                <x-field label="Target periode ini (pcs)" name="target" type="number" min="1" :required="true"/>
                                <x-field label="Hasil baru aktual (pcs)" name="quantity" type="number" min="0" :required="true"/>
                                <x-field label="Waktu mulai aktual" name="started_at" type="datetime-local" :min="$stage->started_at->format('Y-m-d\TH:i:s')" step="1" :required="true"/>
                                <x-field label="Waktu selesai aktual" name="finished_at" type="datetime-local" step="1" :max="now()->format('Y-m-d\TH:i:s')" :required="true"/>
                                <x-field label="Kondisi, kendala &amp; tindak lanjut" name="notes" type="textarea" :required="true"/>
                                <div class="full-width"><button class="btn btn-primary">Simpan hasil harian</button></div>
                            </form>
                        </details>
                    @endif
                @endforeach
            </div>
        @endif
    @endcan
</section>

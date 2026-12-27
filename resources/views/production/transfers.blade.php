<section class="panel transfer-panel" id="serah-terima">
    <div class="panel-header"><div>
        <h2>Serah terima fisik</h2>
        <p>Mulai {{ $work->start_date->translatedFormat('d M Y') }} · Bahan siap {{ $work->start_date->copy()->subDays((int) App\Support\Settings::get('material_ready_days', 1))->translatedFormat('d M Y') }}</p>
    </div></div>
    <div class="panel-body transfer-stack">
        @if($work->status !== 'closed' && auth()->user()->can('production.operate'))
            @php($pendingOutput = $work->transfers->where('kind','output')->sum(fn ($transfer) => $transfer->quantity - $transfer->received))
            @if($work->final_passed > $work->received + $pendingOutput)
                <details class="accordion" id="kirim-hasil"><summary>Serahkan hasil lolos QC ke Gudang</summary>
                    <form method="post" action="{{ route('work-transfers.send',$work) }}" class="accordion-content compact-form">
                        <x-token/><input type="hidden" name="kind" value="output">
                        <x-field label="Jumlah hasil keluar (pcs)" name="quantity" type="number" min="1" :max="$work->final_passed-$work->received-$pendingOutput" :required="true"/>
                        <div><button class="btn btn-primary btn-sm">Catat penyerahan hasil</button></div>
                    </form>
                </details>
            @endif
        @endif
        @forelse($work->transfers as $transfer)
            @php($unit = $transfer->material?->item->unit ?? 'pcs')
            <article class="transfer-card" id="serah-terima-{{ $transfer->id }}">
                <div class="work-card-top"><div>
                    <a class="document-link" href="{{ route('work-transfers.document',$transfer) }}">{{ $transfer->number }}</a>
                    <h3>{{ App\Models\WorkTransfer::KINDS[$transfer->kind] }} · {{ $transfer->material?->item->name ?? $work->productionRequest->item->name }}</h3>
                    <p class="subtext">{{ $transfer->operatorIsReceiver() ? 'Gudang ke '.$work->operator->name : $work->operator->name.' ke Gudang' }}</p>
                </div><x-badge :value="$transfer->label"/></div>
                <dl class="transfer-counts">
                    <div><dt>{{ $transfer->sent_at ? 'Keluar' : 'Disiapkan' }}</dt><dd>{{ App\Support\Format::qty($transfer->quantity) }} {{ $unit }}</dd></div>
                    <div><dt>Diterima baik</dt><dd>{{ App\Support\Format::qty($transfer->received) }} {{ $unit }}</dd></div>
                    <div><dt>{{ $transfer->sent_at ? 'Belum diterima' : 'Belum keluar' }}</dt><dd>{{ App\Support\Format::qty($transfer->cancelled_at ? 0 : $transfer->remaining) }} {{ $unit }}</dd></div>
                </dl>
                <div class="heading-actions">
                    <a class="btn btn-outline btn-sm" href="{{ route('work-transfers.document',$transfer) }}">{{ $transfer->sent_at ? 'Lihat bukti' : 'Lihat perintah pengeluaran' }}</a>
                    <a class="btn btn-outline btn-sm" href="{{ route('work-transfers.document',[$transfer,'pdf'=>1]) }}" target="_blank" rel="noopener">Cetak PDF</a>
                </div>
                @if(!$transfer->cancelled_at && !$transfer->sent_at && auth()->user()->can('warehouse.execute') && !$work->isHeld())
                    <form method="post" action="{{ route('work-transfers.update',[$transfer,'keluar']) }}" data-confirm="Konfirmasi barang sudah keluar secara fisik dari Gudang?">
                        <x-token/><button class="btn btn-primary btn-sm">Catat bahan keluar</button>
                    </form>
                    <details class="accordion section-gap"><summary>Batalkan persiapan</summary>
                        <form method="post" action="{{ route('work-transfers.update',[$transfer,'batal']) }}" class="accordion-content compact-form">
                            <x-token/><x-field label="Alasan batal" name="notes" :required="true"/><button class="btn btn-outline btn-sm">Batalkan persiapan</button>
                        </form>
                    </details>
                @endif
                @if($transfer->sent_at && $transfer->remaining > 0)
                    @if($transfer->operatorIsReceiver() ? auth()->user()->can('production.operate') : auth()->user()->can('warehouse.execute'))
                        <details class="accordion section-gap"><summary>Hitung penerimaan fisik</summary>
                            <form method="post" action="{{ route('work-transfers.update',[$transfer,'terima']) }}" class="accordion-content compact-form">
                                <x-token/>
                                <x-field :label="'Jumlah diterima ('.$unit.')'" name="quantity" type="number" min="0" :step="$transfer->kind === 'output' ? '1' : '0.001'" :max="$transfer->remaining" :required="true"/>
                                <x-field label="Catatan jika ada selisih" name="notes"/>
                                <button class="btn btn-primary btn-sm full-width">Simpan hasil hitung</button>
                            </form>
                        </details>
                    @endif
                    @if(auth()->user()->can('warehouse.manage') && $transfer->events->contains('action','received_partial'))
                        <details class="accordion section-gap"><summary>Selesaikan selisih</summary>
                            <form method="post" action="{{ route('work-transfers.update',[$transfer,'selisih']) }}" class="accordion-content compact-form">
                                <x-token/>
                                <x-field :label="'Jumlah selisih ('.$unit.')'" name="quantity" type="number" :step="$transfer->kind === 'output' ? '1' : '0.001'" :min="$transfer->kind === 'output' ? '1' : '0.001'" :max="$transfer->remaining" :required="true"/>
                                <x-field label="Hasil pemeriksaan" name="disposition"><select name="disposition" required>
                                    @if($transfer->operatorIsReceiver())<option value="returned">Ditemukan dan kembali ke stok</option>@endif
                                    <option value="lost">Hilang atau rusak</option>
                                </select></x-field>
                                <x-field label="Alasan penyelesaian" name="notes" :required="true"/>
                                <button class="btn btn-primary btn-sm">Simpan penyelesaian</button>
                            </form>
                        </details>
                    @endif
                @endif
                <details class="accordion section-gap"><summary>Riwayat dan jumlah aktual</summary>
                    <ul class="transfer-events">
                        @foreach($transfer->events as $event)
                            <li><strong>{{ App\Models\WorkTransfer::EVENTS[$event->action] }} · {{ App\Support\Format::qty($event->quantity) }} {{ $unit }}</strong>
                                <span class="subtext">{{ $event->actor->name }} · {{ $event->created_at->format('d/m/Y H:i') }}</span>
                                @if($event->notes)<p>{{ $event->notes }}</p>@endif
                            </li>
                        @endforeach
                    </ul>
                </details>
            </article>
        @empty
            <x-empty title="Belum ada serah terima" description="Gudang menyiapkan bahan dari kebutuhan SPK. Operator mengonfirmasi jumlah yang diterima."/>
        @endforelse
    </div>
</section>

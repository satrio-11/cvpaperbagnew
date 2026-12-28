@php($transfers = $work->materialTransfers->loadMissing('lines.requirement.item', 'lines.receipts', 'creator', 'issuer'))
<section class="panel" id="penerimaan-bahan">
    <div class="panel-header">
        <div>
            <h2>Transfer Bahan Dua Pihak (STB)</h2>
            <p>{{ $work->requires_material_receipt ? 'SPK terkunci sampai seluruh bahan awal dikeluarkan Gudang dan dikonfirmasi diterima secara fisik.' : 'SPK historis memakai pencatatan lama tanpa penerimaan STB dua pihak.' }}</p>
        </div>
        <a class="btn-link" href="{{ route('transfers.index') }}">Semua dokumen STB</a>
    </div>
    <div class="table-wrap">
        <table class="work-table">
            <thead>
                <tr>
                    <th>Dokumen STB</th>
                    <th>Status</th>
                    <th>Rincian keluar &amp; diterima</th>
                    <th class="text-right">Tindakan</th>
                </tr>
            </thead>
            <tbody>
            @forelse($transfers as $transfer)
                @php($pendingLine = $transfer->issued_at ? $transfer->lines->first(fn ($line) => $line->remaining > 0) : null)
                <tr>
                    <td>
                        <a class="document-link" href="{{ route('transfers.show', $transfer) }}">{{ $transfer->number }}</a>
                        <span class="subtext">{{ $transfer->created_at->format('d/m/Y H:i') }} · {{ $transfer->creator->name }}</span>
                    </td>
                    <td>
                        <x-badge :value="$transfer->label" :tone="$transfer->cancelled_at ? 'gray' : ($transfer->issued_at ? ($pendingLine ? 'yellow' : 'green') : 'blue')"/>
                    </td>
                    <td>
                        @foreach($transfer->lines as $line)
                            <div>{{ $line->requirement->item->name }}: keluar {{ App\Support\Format::qty($transfer->issued_at ? $line->quantity : 0) }}, diterima {{ App\Support\Format::qty($line->accepted) }} {{ $line->requirement->item->unit }}
                                @if($transfer->issued_at && $line->remaining > 0)
                                    <span class="text-red">({{ App\Support\Format::qty($line->remaining) }} transit)</span>
                                @endif
                            </div>
                        @endforeach
                    </td>
                    <td class="text-right">
                        <a class="btn btn-outline btn-sm" href="{{ route('transfers.show', $transfer) }}">
                            {{ $pendingLine && auth()->user()->canAny(['production.manage', 'production.operate']) ? 'Terima bahan' : 'Detail STB' }}
                        </a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4"><x-empty title="Belum ada dokumen STB" description="Gudang menyiapkan dan mengeluarkan bahan terlebih dahulu." icon="clipboard"/></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @can('warehouse.execute')
        @if($work->status !== 'closed' && ! $work->isHeld())
            @php($hasInitialPrepare = $work->materials->contains(fn ($m) => $m->initial_remaining > 0))
            @if($hasInitialPrepare)
                <div class="panel-body">
                    @foreach($work->materials as $material)
                        @if($material->initial_remaining > 0)
                            <details class="accordion">
                                <summary>Siapkan STB · {{ $material->item->name }} (sisa {{ App\Support\Format::qty($material->initial_remaining) }} {{ $material->item->unit }})</summary>
                                <form class="accordion-content form-grid" method="post" action="{{ route('transfers.prepare', $material) }}">
                                    <x-token/>
                                    <x-field label="Jumlah ({{ $material->item->unit }})" name="quantity" type="number" step="0.001" min="0.001" :max="$material->initial_remaining" :value="$material->initial_remaining" :required="true"/>
                                    <x-field label="Catatan persiapan / tanggal kebutuhan" name="notes" :required="true"/>
                                    <div class="full-width"><button class="btn btn-outline">Buat dokumen persiapan STB</button></div>
                                </form>
                            </details>
                        @endif
                    @endforeach
                </div>
            @endif
        @endif
    @endcan
</section>

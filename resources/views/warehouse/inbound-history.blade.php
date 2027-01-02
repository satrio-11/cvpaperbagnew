<div class="table-wrap"><table class="wh-compact-table inbound-history-table">
    <thead>
        <tr>
            <th>Dokumen</th>
            <th>Barang</th>
            <th class="text-right">Jumlah</th>
            <th>Diterima oleh</th>
            @if($tab === 'produksi')<th>Langkah berikutnya</th>@endif
            <th class="text-right">Aksi</th>
        </tr>
    </thead>
    <tbody>
        @forelse($inboundHistory as $row)
            <tr>
                <td><strong>{{ $row['number'] }}</strong><span class="subtext">{{ $row['source'] }}</span></td>
                <td>{{ $row['item'] }}</td>
                <td class="text-right tabular-nums"><strong>{{ $row['quantity'] }}</strong>@if($row['remark'])<span class="subtext">{{ $row['remark'] }}</span>@endif</td>
                <td>{{ $row['by'] ?? '—' }}<span class="subtext">{{ $row['at']->translatedFormat('d M Y H:i') }}</span></td>
                @if($tab === 'produksi')<td><x-badge :value="$row['status']" :tone="$row['status_tone']"/>@if($row['status_note'])<span class="subtext">{{ $row['status_note'] }}</span>@endif</td>@endif
                <td class="text-right">
                    <div class="table-actions" style="justify-content:flex-end;flex-wrap:nowrap">
                        @if($row['proof'])<a class="btn btn-outline btn-sm" href="{{ $row['proof'] }}" target="_blank" rel="noopener">Bukti</a>@endif
                        @isset($row['print'])<a class="btn btn-outline btn-sm" href="{{ $row['print'] }}" target="_blank" rel="noopener"><x-icon name="print"/>Cetak</a>@endisset
                        @isset($row['detail'])<a class="btn btn-outline btn-sm" href="{{ $row['detail'] }}">Detail</a>@endisset
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="{{ $tab === 'produksi' ? 6 : 5 }}">@if($tab === 'retur')<x-empty title="Belum ada retur" description="Barang yang dikembalikan pelanggan tampil di sini. Petugas mencatatnya dari Barang keluar › Riwayat › Detail."/>@else<x-empty title="Belum ada riwayat" description="Barang yang sudah dikonfirmasi tampil di sini."/>@endif</td></tr>
        @endforelse
    </tbody>
</table></div>

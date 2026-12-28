@extends('layouts.app')
@section('title','Pengembalian sisa bahan')
@section('content')
<div class="page-heading">
    <div>
        <h1>Pengembalian sisa bahan (SRB)</h1>
        <p>Pengembalian dua pihak: Produksi mengajukan sisa bahan layak, stok Gudang bertambah hanya saat Gudang mengonfirmasi penerimaan fisik.</p>
    </div>
    <a class="btn btn-outline" href="{{ route('transfers.index') }}">Serah terima bahan (STB)</a>
</div>

<section class="panel">
    <x-filter-bar :action="route('returns.index')" :reset="request('status') ? route('returns.index') : null" :count="$returns->total().' dokumen'">
        <select name="status" aria-label="Status penerimaan SRB">
            <option value="">Semua dokumen</option>
            <option value="pending" @selected(request('status') === 'pending')>Menunggu penerimaan Gudang</option>
        </select>
    </x-filter-bar>
    <div class="table-wrap">
        <table class="work-table">
            <thead>
                <tr>
                    <th>Dokumen SRB / SPK</th>
                    <th>Pengaju</th>
                    <th>Status fisik</th>
                    <th>Bahan &amp; jumlah</th>
                    <th class="text-right">Tindakan</th>
                </tr>
            </thead>
            <tbody>
            @forelse($returns as $return)
                <tr>
                    <td>
                        <a class="document-link" href="{{ route('returns.show', $return) }}">{{ $return->number }}</a>
                        <span class="subtext">{{ $return->workOrder->number }} · {{ $return->created_at->format('d/m/Y H:i') }}</span>
                    </td>
                    <td>{{ $return->creator->name }}</td>
                    <td><x-badge :value="$return->label" :tone="$return->cancelled_at ? 'gray' : ($return->remaining <= 0 ? 'green' : 'yellow')"/></td>
                    <td>
                        @foreach($return->lines as $line)
                            <span class="subtext">{{ $line->requirement->item->name }} · diterima {{ App\Support\Format::qty($line->received) }}/{{ App\Support\Format::qty($line->quantity) }} {{ $line->requirement->item->unit }}</span>
                        @endforeach
                    </td>
                    <td class="text-right"><a class="btn btn-outline btn-sm" href="{{ route('returns.show', $return) }}">Periksa</a></td>
                </tr>
            @empty
                <tr><td colspan="5"><x-empty title="Belum ada dokumen pengembalian sisa bahan" description="Operator atau Kepala Produksi dapat mengajukan pengembalian sisa bahan layak dari halaman SPK."/></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
{{ $returns->links() }}
@endsection

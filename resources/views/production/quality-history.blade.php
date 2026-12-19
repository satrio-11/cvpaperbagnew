@extends('layouts.app')
@section('title','Riwayat pemeriksaan')
@section('content')
<div class="page-heading"><div><h1>Riwayat pemeriksaan QC</h1><p>Hasil per pemeriksaan tahap dan perbaikan.</p></div><a class="btn btn-outline" href="{{ route('quality.index') }}">Antrean QC</a></div>
<section class="panel"><div class="table-wrap">
    <table><thead><tr><th>Waktu</th><th>SPK / tahap</th><th>Lolos</th><th>Gagal</th><th>Temuan</th><th>Pemeriksa</th></tr></thead><tbody>
    @forelse($inspections as $inspection)
        @php($stage = $inspection->submission->stage)
        <tr><td>{{ $inspection->created_at->format('d/m/Y H:i') }}</td><td><a class="document-link" href="{{ route('production.show',$stage->workOrder) }}#tahap-{{ $stage->id }}">{{ $stage->workOrder->number }}</a><span class="subtext">{{ $stage->name }}</span></td>
        <td>{{ $inspection->passed }}</td><td>{{ $inspection->failed }}</td><td>{{ $inspection->defect ?? $inspection->notes ?? '—' }}</td><td>{{ $inspection->inspector->name }}</td></tr>
    @empty<tr><td colspan="6"><x-empty title="Belum ada pemeriksaan" description="Riwayat terisi setelah hasil disimpan oleh Staf QC."/></td></tr>
    @endforelse
    </tbody></table>
</div>{{ $inspections->links() }}</section>
@endsection

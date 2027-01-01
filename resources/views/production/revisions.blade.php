
@if($revisions->isNotEmpty())
<section class="panel" style="margin-bottom:23px"><div class="panel-header"><div><h2>Revisi Custom perlu ditinjau</h2><p>Nilai pekerjaan, bahan, dan biaya sebelum melanjutkan versi baru.</p></div><span class="count-pill">{{ $revisions->count() }}</span></div><div class="table-wrap"><table><thead><tr><th>Pesanan</th><th>Perubahan diajukan</th><th>Waktu</th><th></th></tr></thead><tbody>
@foreach($revisions as $revision)
    @php($revNeed = $revision->order?->lines()->with('productionRequest')->first()?->productionRequest)
    @php($revUrl = $revNeed ? route('production.need', $revNeed) : route('orders.show', $revision->order))
    <tr>
        <td><a class="document-link" href="{{ $revUrl }}">{{ $revision->order->number }}</a></td>
        <td>{{ Str::limit($revision->reason, 65) }}</td>
        <td>{{ $revision->created_at->format('d/m/Y H:i') }}</td>
        <td><a class="btn btn-primary btn-sm" href="{{ $revUrl }}">Tinjau dampak &amp; keputusan</a></td>
    </tr>
@endforeach
</tbody></table></div></section>
@endif


@php($designRevisions = $order->revisions->reject(fn ($revision) => ($revision->proposal['jenis'] ?? null) === 'pengiriman'))
@php($needsReview = $designRevisions->contains(fn ($revision) => isset($revision->proposal['quantity'])))
@if($designRevisions->isNotEmpty())
<section class="panel"><div class="panel-header"><h2>{{ $needsReview ? 'Peninjauan perubahan Custom' : 'Riwayat revisi pesanan' }}</h2></div><div class="panel-body">
@foreach($designRevisions as $revision)<div class="inline-note" style="margin-bottom:15px"><strong>Permintaan #{{ $revision->id }} · {{ ['pending'=>'Menunggu penilaian Produksi','accepted'=>'Diterima','rejected'=>'Ditolak'][$revision->status] }}</strong><p>{{ $revision->reason }}</p>
@if(isset($revision->proposal['quantity']))
<p>Usulan: {{ $revision->proposal['quantity'] }} pcs · target {{ $revision->proposal['due_date'] }}.</p>
@can('sales.private')<p>Harga usulan {{ App\Support\Format::money($revision->proposal['unit_price']) }}/pcs.</p>
@endcan
@elseif(isset($revision->proposal['sebelum']['total'], $revision->proposal['sesudah']['total']))
@can('sales.private')<p>Total tagihan {{ App\Support\Format::money($revision->proposal['sebelum']['total']) }} menjadi {{ App\Support\Format::money($revision->proposal['sesudah']['total']) }}.</p>
@endcan
@endif 
@if($revision->decision_reason)<p>Keputusan: {{ $revision->decision_reason }}</p>
@endif
@can('production.manage')
@if($revision->status==='pending')<form method="post" class="section-gap" action="{{ route('revisions.decide',$revision) }}" data-confirm="Simpan keputusan revisi ini? Penerimaan memerlukan semua SPK lama ditutup dan kesepakatan pelanggan versi baru."><x-token/><p class="inline-note">Untuk menerima: tuntaskan QC/bahan dan tutup SPK versi lama. Hasil Custom lama tetap pada item asal dan tidak masuk stok Ready Stock. Jelaskan bahan, pekerjaan, biaya, dan disposisi hasil terdampak.</p><x-field label="Penilaian dampak & alasan keputusan" name="reason" type="textarea" :required="true"/><div class="heading-actions"><button class="btn btn-primary btn-sm" name="decision" value="accept">Terima, minta kesepakatan baru</button><button class="btn btn-outline btn-sm" name="decision" value="reject">Lanjutkan versi lama</button></div></form>
@endif
@endcan</div>
@endforeach
</div></section>
@endif

@php($canIssue = min($quantity, $item->available))
@if($canIssue > 0)
    <form method="post" action="{{ $issueUrl }}" class="heading-actions material-issue" data-confirm="Konfirmasi jumlah bahan fisik yang diserahkan ke produksi?">
        <x-token/>
        <input class="input" type="number" step="0.001" name="quantity" min="0.001" max="{{ $canIssue }}" value="{{ $canIssue }}" aria-label="Jumlah diserahkan ({{ $item->unit }})" required>
        <button class="btn btn-primary btn-sm">Serahkan bahan</button>
    </form>
@else
    <span class="subtext">Menunggu stok layak</span>
@endif

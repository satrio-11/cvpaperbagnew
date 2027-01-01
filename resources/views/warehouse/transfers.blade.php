@extends('layouts.app')
@section('title', auth()->user()->role === 'operator' ? 'Penerimaan bahan' : 'Serah terima bahan')
@section('content')
@php
    $user = auth()->user();
    $isOperator = $user->can('production.operate');
    $activeTab = $transferTab ?? 'pengiriman';
@endphp
<div class="page-heading">
    <div>
        <h1>{{ $isOperator ? 'Penerimaan bahan' : 'Serah terima bahan' }}</h1>
        <p>{{ $isOperator ? 'Konfirmasi penerimaan fisik bahan baku dari Gudang untuk SPK Anda.' : 'Pantau jadwal pengiriman bahan, status penerimaan Operator, surat bahan, dan selisih transit.' }}</p>
    </div>
</div>

<section class="panel section-gap">
    <nav class="tabs" style="margin-bottom:14px" aria-label="Tampilan serah terima bahan">
        <a class="tab {{ $activeTab === 'pengiriman' ? 'active' : '' }}" href="{{ route('transfers.index', ['tab' => 'pengiriman']) }}">Pengiriman dari Gudang <span class="count-pill">{{ $deliveries->count() }}</span></a>
        <a class="tab {{ $activeTab === 'stb' ? 'active' : '' }}" href="{{ route('transfers.index', ['tab' => 'stb']) }}">Surat bahan per SPK <span class="count-pill">{{ $transfers->total() }}</span></a>
    </nav>

    @if($activeTab === 'pengiriman')
        <div class="table-wrap"><table class="wh-compact-table">
            <thead>
                <tr>
                    <th>Nomor &amp; jadwal</th>
                    <th>SPK terkait</th>
                    <th>{{ $isOperator ? 'Petugas Gudang' : 'Pengirim & penerima' }}</th>
                    <th>Status</th>
                    <th class="text-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($deliveries as $delivery)
                    @php
                        $deliveryShowUrl = $user->can('warehouse.view')
                            ? route('warehouse.deliveries.show', $delivery)
                            : route('transfers.delivery', $delivery);
                        $spkList = $delivery->items->map(fn ($i) => $i->workOrder?->number)->filter()->unique()->values();
                        $hasOperatorPending = $isOperator
                            && $delivery->dispatched_at !== null
                            && in_array($delivery->status_code, ['in_delivery', 'partial'], true)
                            && $delivery->transfers->contains(fn ($t) => ! $t->cancelled_at
                                && (int) ($t->workOrder?->operator_id) === (int) $user->id
                                && $t->lines->contains(fn ($l) => $l->remaining > 0));
                    @endphp
                    <tr>
                        <td>
                            <a class="document-link" href="{{ $deliveryShowUrl }}">{{ $delivery->number }}</a>
                            <span class="subtext">{{ $delivery->scheduled_date->translatedFormat('d M Y') }} · {{ $delivery->scheduled_time }} WIB · {{ $delivery->time_remaining_label }}</span>
                        </td>
                        <td>
                            <strong>{{ $delivery->spk_count }} SPK</strong>
                            <span class="subtext">{{ $spkList->implode(', ') }}</span>
                        </td>
                        <td>
                            {{ $delivery->dispatcher?->name ?? $delivery->assignee?->name ?? '—' }}
                            @unless($isOperator)
                                <span class="subtext">Penerima: {{ $delivery->items->map(fn ($i) => $i->workOrder?->operator?->name)->filter()->unique()->join(', ') ?: '—' }}</span>
                            @endunless
                        </td>
                        <td>
                            <x-badge :value="$delivery->label" :tone="$delivery->tone"/>
                            @if($delivery->has_transit_discrepancy)
                                <span class="subtext text-red">Terdapat selisih transit</span>
                            @endif
                        </td>
                        <td class="text-right">
                            @if($hasOperatorPending)
                                <a class="btn btn-primary btn-sm" href="{{ route('transfers.delivery', $delivery) }}#konfirmasi-penerimaan">Terima bahan</a>
                            @else
                                <a class="btn btn-outline btn-sm" href="{{ $deliveryShowUrl }}">Lihat detail</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-empty title="Belum ada pengiriman bahan" description="Jadwal pengiriman kolektif dari Gudang ke Area Produksi tampil di sini."/></td></tr>
                @endforelse
            </tbody>
        </table></div>
    @else
        <x-filter-bar :action="route('transfers.index')" :reset="request('status') ? route('transfers.index', ['tab' => 'stb']) : null" :count="$transfers->total().' dokumen'">
            <input type="hidden" name="tab" value="stb">
            <select name="status" aria-label="Status penerimaan">
                <option value="">Semua dokumen</option>
                <option value="pending" @selected(request('status')==='pending')>Belum diterima lengkap</option>
            </select>
        </x-filter-bar>
        <div class="table-wrap"><table class="wh-compact-table">
            <thead>
                <tr>
                    <th>Dokumen / SPK</th>
                    @unless($isOperator)
                        <th>Operator penerima</th>
                    @endunless
                    <th>Status fisik</th>
                    <th>Bahan</th>
                    <th class="text-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($transfers as $transfer)
                    @php
                        $canOperatorReceiveStb = $isOperator
                            && ! $transfer->cancelled_at
                            && $transfer->issued_at !== null
                            && $transfer->workOrder->status !== 'closed'
                            && (int) $transfer->workOrder->operator_id === (int) $user->id
                            && $transfer->lines->contains(fn ($l) => $l->remaining > 0);
                        $hasTransit = $transfer->lines->contains(fn ($l) => $l->remaining > 0);
                    @endphp
                    <tr>
                        <td>
                            <a class="document-link" href="{{ route('transfers.show', $transfer) }}">{{ $transfer->number }}</a>
                            <span class="subtext">{{ $transfer->workOrder->number }}@if($transfer->material_delivery_id && $transfer->delivery) · <a href="{{ $user->can('warehouse.view') ? route('warehouse.deliveries.show', $transfer->delivery) : route('transfers.delivery', $transfer->delivery) }}">{{ $transfer->delivery->number }}</a>@endif</span>
                        </td>
                        @unless($isOperator)
                            <td>{{ $transfer->workOrder->operator?->name ?? '—' }}</td>
                        @endunless
                        <td><x-badge :value="$transfer->label" :tone="$hasTransit ? 'yellow' : 'green'"/></td>
                        <td>
                            @php
                                $pendingLineCount = $transfer->lines->filter(fn ($l) => $l->remaining > 0)->count();
                            @endphp
                            <strong>{{ $transfer->lines->count() }} jenis bahan</strong>
                            @if($pendingLineCount > 0)
                                <span class="subtext text-red">{{ $pendingLineCount }} jenis belum lengkap</span>
                            @endif
                        </td>
                        <td class="text-right">
                            @if($canOperatorReceiveStb)
                                <a class="btn btn-primary btn-sm" href="{{ route('transfers.show', $transfer) }}">Terima bahan</a>
                            @else
                                <a class="btn btn-outline btn-sm" href="{{ route('transfers.show', $transfer) }}">Lihat detail</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $isOperator ? 4 : 5 }}"><x-empty title="Belum ada surat bahan" description="Surat bahan per SPK terbit otomatis setelah Petugas Gudang mengonfirmasi pengiriman."/></td></tr>
                @endforelse
            </tbody>
        </table></div>
        {{ $transfers->links() }}
    @endif
</section>
@endsection

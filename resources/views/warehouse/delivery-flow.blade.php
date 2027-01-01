<section class="panel section-gap delivery-flow is-{{ $flowViewer['mode'] }}" aria-label="Alur pengiriman bahan">
    <div class="delivery-flow-role">
        <strong>{{ $flowViewer['label'] }}</strong><span>{{ $flowViewer['text'] }}</span>
        @if($isWarehouseContext && $sampleEnabled && ! $delivery->dispatched_at && ! $delivery->cancelled_at && auth()->user()->can('warehouse.manage'))
            <form method="post" action="{{ route('warehouse.deliveries.simulate-dispatch', $delivery) }}"
                data-confirm="Bahan akan tercatat dikirim oleh {{ $delivery->assignee?->name ?? 'Petugas Gudang' }} sesuai rencana, dan stok Gudang berkurang."
                data-confirm-title="Simulasi kirim sekarang?" data-confirm-label="Kirim sekarang">
                <x-token/>
                <button class="btn btn-primary btn-sm" type="submit"><x-icon name="truck"/>Simulasi kirim sekarang</button>
            </form>
        @endif
    </div>
    <ol class="delivery-flow-steps">
        @foreach($flowSteps as $step)
            <li class="delivery-flow-step is-{{ $step['state'] }}" @if($step['state'] === 'active') aria-current="step" @endif>
                <div class="delivery-flow-head">
                    <strong>{{ $step['label'] }}</strong>
                    <x-badge :value="$step['status']" :tone="['done' => 'green', 'active' => 'yellow', 'blocked' => 'red', 'na' => 'gray'][$step['state']]"/>
                </div>
                <span class="delivery-flow-person">{{ $step['person'] }}</span>
                <span class="subtext">{{ $step['role'] ? $step['role'].' · ' : '' }}{{ $step['detail'] }}</span>
            </li>
        @endforeach
    </ol>
</section>

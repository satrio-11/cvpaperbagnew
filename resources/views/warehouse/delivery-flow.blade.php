<section class="panel section-gap delivery-flow is-{{ $flowViewer['mode'] }}" aria-label="Alur pengiriman bahan">
    <p class="delivery-flow-role"><strong>{{ $flowViewer['label'] }}</strong><span>{{ $flowViewer['text'] }}</span></p>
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

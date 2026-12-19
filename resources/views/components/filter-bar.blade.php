@props(['action', 'reset' => null, 'count' => null, 'label' => 'Filter daftar', 'submit' => 'Terapkan'])

<div {{ $attributes->class('toolbar') }}>
    <form class="filters" action="{{ $action }}" method="get" aria-label="{{ $label }}">
        {{ $slot }}
        <div class="filter-actions">
            <button type="submit" class="btn btn-outline">{{ $submit }}</button>
            @if($reset)
                <a class="btn-link" href="{{ $reset }}" aria-label="Reset filter">Reset</a>
            @endif
        </div>
    </form>
    @if($count !== null)
        <span class="filter-count">{{ $count }}</span>
    @endif
</div>

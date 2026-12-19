
@props(['events'])
<div class="timeline">
@forelse($events as $event)
<div class="timeline-item"><span class="timeline-dot"></span><div><strong>{{ $event->action }}</strong><p>{{ $event->user->name }} <span>· {{ $event->created_at->translatedFormat('d M, H:i') }}</span></p>
@if(auth()->user()->can('sales.private') || !in_array($event->subject_type,['order','payment']))
@if(!empty($event->data['reason']))<small>{{ $event->data['reason'] }}</small>
@endif
@endif
</div></div>
@empty<p class="muted">Belum ada aktivitas.</p>
@endforelse
</div>

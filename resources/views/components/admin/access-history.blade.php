@props(['history', 'title'])
<section class="portal-section">
    <header class="portal-section-title"><h2><flux:icon.clock class="size-5"/> {{ $title }}</h2></header>
    @forelse ($history as $event)
        <div class="user-event">
            <div>
                <strong>{{ Str::ucfirst(str_replace('-', ' ', $event->action)) }}</strong>
                <p>{{ $event->actor?->name ?? 'Former administrator' }} · {{ $event->created_at->format('M j, Y · H:i T') }}</p>
                <div class="mt-2 whitespace-pre-wrap">{{ $event->comment }}</div>
            </div>
        </div>
    @empty
        <p class="user-event">No changes recorded yet.</p>
    @endforelse
</section>

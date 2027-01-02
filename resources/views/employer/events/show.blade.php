<x-employer.layout :title="$event->visit_type ? 'Visit details' : 'Hiring event'">
    <a class="em-link" href="{{ route('employer.events.index', ['company' => $event->employer_id, 'tab' => match ($event->status()) {'Draft' => 'drafts', 'Ended', 'Cancelled' => 'history', default => 'upcoming'}]) }}">← Hiring events</a>
    <div class="em-heading">
        <div class="min-w-0">
            <div class="em-kicker">{{ $event->status() }} · {{ $event->company->name }}@if ($event->visit_type) · {{ $event->visitLabel() }}@endif</div>
            <h1>{{ $event->title }}</h1>
            <p>{{ $event->schedule() }}</p>
        </div>
        <div class="em-row">
            @if ($event->published_at && !$event->cancelled_at)
                @can('applications.own.view')
                    <a class="em-btn" href="{{ route('employer.analytics.events',['event'=>$event->id]) }}"><flux:icon.chart-bar class="size-4"/> Event analytics</a>
                @endcan
                <a class="em-btn primary" href="{{ route('employer.events.desk',$event) }}"><flux:icon.clipboard-document-check class="size-4"/> Check-in desk</a>
            @endif
            @if ($event->published_at && !$event->cancelled_at && $event->starts_at->isFuture())
                <a class="em-btn primary" href="{{ route('employer.events.promote',$event) }}"><flux:icon.megaphone class="size-4"/> Promote event</a>
            @endif
            @if ($event->editable())
                <a class="em-btn" href="{{ route('employer.events.edit', $event) }}"><flux:icon.pencil-square class="size-4"/> {{ $event->visit_type ? 'Edit visit' : 'Edit event' }}</a>
            @endif
            @if ($event->published_at && $event->ends_at->isFuture())
                <a class="em-btn primary" href="{{ $event->publicUrl() }}" target="_blank" rel="noopener">View public page <flux:icon.arrow-up-right class="size-4"/></a>
            @else
                <a class="em-btn" href="{{ route('employer.events.preview', $event) }}"><flux:icon.eye class="size-4"/> {{ $event->visit_type ? 'Preview visit' : 'Preview event' }}</a>
            @endif
        </div>
    </div>
    <div class="grid items-start gap-x-5 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
        <div class="min-w-0">
            @if ($event->accept_rsvps)
                @include('employer.events.attendance')
            @endif
            <section class="em-card em-fields">
                <h2>What to expect</h2>
                <p class="whitespace-pre-line">{{ $event->description }}</p>
                @if ($event->visit_type)
                    <h2>Visitor requirements</h2>
                    <p class="whitespace-pre-line">{{ $event->visitor_requirements }}</p>
                @endif
                <h2>How to attend</h2>
                <p class="whitespace-pre-line">{{ $event->instructions }}</p>
            </section>
            <section class="em-card em-fields">
                <h2>Open positions · {{ $jobs->count() }}</h2>
                @forelse ($jobs as $job)
                    <a href="{{ route('employer.listings.show', $job) }}" class="em-row justify-between border-t border-[var(--line)] pt-4">
                        <strong>{{ $job->title }}</strong>
                        <small>{{ $job->city ? $job->city.', '.$job->state_code : 'Remote' }} · #{{ $job->id }} →</small>
                    </a>
                @empty
                    <p>No live public jobs linked to this event.</p>
                @endforelse
            </section>
        </div>
        <aside class="min-w-0">
            <section class="em-card em-fields">
                <h2>Attendance</h2>
                <div><strong>{{ $event->venue ?? 'Virtual event' }}</strong>
                    @if ($event->address)<p>{{ $event->address }}<br>{{ $event->location() }} {{ $event->zip_code }}</p>@endif
                </div>
                <div><strong>Capacity</strong><p>{{ $event->capacity ? number_format($event->capacity).' people' : 'No set limit' }}</p></div>
                <div><strong>Registration closes</strong><p>{{ ($event->registration_closes_at ?? $event->starts_at)->setTimezone($event->timezone)->format('M j, Y · g:i A T') }}</p></div>
                @if ($event->registration_url)<a class="em-link wrap-anywhere" href="{{ $event->registration_url }}" rel="noopener noreferrer" target="_blank">Registration page ↗</a>@endif
            </section>
            <section class="em-card em-fields">
                @if (!$event->published_at)
                    <h2>Private draft</h2>
                    <p>Preview the details and check the time zone before publishing. Only active, public jobs appear on the event page.</p>
                    @if (\App\Models\PlatformSetting::option('posting'))
                        <form method="post" action="{{ route('employer.events.change', $event) }}" data-confirm="Publish {{ $event->title }} and make the venue and attendance details public?">
                            @csrf @method('PATCH')
                            <input type="hidden" name="revision" value="{{ $event->revision }}">
                            <input type="hidden" name="action" value="publish">
                            <button class="em-btn primary"><flux:icon.globe-alt class="size-4"/> {{ $event->visit_type ? 'Publish visit' : 'Publish event' }}</button>
                        </form>
                    @else
                        <p>Publishing is temporarily paused.</p>
                    @endif
                @elseif ($event->cancelled_at)
                    <h2>Event cancelled</h2>
                    <p>Shared links show a cancellation notice until the scheduled end time.</p>
                @elseif ($event->ends_at->isFuture())
                    <h2>Public event page</h2>
                    <a class="em-btn" href="{{ route('events.calendar',[$event,'event']) }}"><flux:icon.calendar-days class="size-4"/> Add event to calendar</a>
                    <input readonly aria-label="Public event link" value="{{ $event->publicUrl() }}" x-data @click="$el.select()">
                    <p>The link stays the same when you edit this event.</p>
                @else
                    <h2>Event ended</h2>
                    <p>This event is no longer public.</p>
                @endif
                @if (!$event->published_at || (!$event->cancelled_at && $event->ends_at->isFuture()))
                    <form method="post" action="{{ route('employer.events.change', $event) }}" data-confirm="{{ $event->published_at ? 'Cancel this event permanently? Shared links will show a cancellation notice. Notify anyone registered outside Car Business Jobs.' : 'Permanently remove this unpublished draft?' }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="revision" value="{{ $event->revision }}">
                        <input type="hidden" name="action" value="{{ $event->published_at ? 'cancel' : 'discard' }}">
                        <button class="em-btn danger"><flux:icon.x-circle class="size-4"/> {{ $event->published_at ? ($event->visit_type ? 'Cancel visit' : 'Cancel event') : 'Discard draft' }}</button>
                    </form>
                @endif
            </section>
        </aside>
    </div>
</x-employer.layout>

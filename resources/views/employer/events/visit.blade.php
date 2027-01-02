<x-employer.layout title="Event attendee">
    @php($entry = $guest->registration)
    @php($zone = $event->timezone)
    @php($today = now(\App\Models\PipelineEntry::TIMEZONE)->toDateString())
    @php($url = route('employer.events.visit.update',[$event,$guest]))
    <a class="em-link" href="{{ route('employer.events.desk',[$event,'tab'=>$guest->checked_in_at ? 'here' : 'absent']) }}">← Check-in desk</a>
    <div class="em-heading">
        <div class="min-w-0 wrap-anywhere">
            <div class="em-kicker">{{ $event->title }} · {{ $entry ? 'RSVP #'.$entry->id : 'Walk-in' }}</div>
            <h1>{{ $guest->name() }}</h1>
            <p>{{ $event->company->name }} · {{ $event->schedule() }}</p>
        </div>
        <span class="em-badge {{ $guest->checked_in_at ? 'active' : 'pending' }}">{{ $guest->checked_in_at ? 'Checked in · '.$guest->checked_in_at->setTimezone($zone)->format('M j, g:i A T') : 'No-show' }}</span>
    </div>
    @if ($guest->checked_in_at && !$event->visit_type)
        <div class="grid items-start gap-x-5 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
            <div class="min-w-0">
                <form method="post" action="{{ $url }}" class="em-card em-fields">
                    @include('employer.events.visit-fields',['action'=>'interview'])
                    <div>
                        <h2 class="em-row"><flux:icon.chat-bubble-left-right class="size-5"/> Event interview</h2>
                        <p>{{ $entry?->slot ? 'Booked · '.$entry->slot->label($zone) : 'Record an on-the-spot interview without booking a slot.' }}</p>
                    </div>
                    <label>Interview status
                        <select name="interview">
                            <option value="">Not recorded</option>
                            @if ($event->ends_at->isFuture() || in_array($guest->interview,['queued','interviewing']))
                                <option value="queued" @selected($guest->interview==='queued')>Waiting for interview</option>
                                <option value="interviewing" @selected($guest->interview==='interviewing')>In progress</option>
                            @endif
                            <option value="completed" @selected($guest->interview==='completed')>Completed</option>
                            <option value="declined" @selected($guest->interview==='declined')>Declined</option>
                            @if ($entry?->slot && !$entry->slot->starts_at->isFuture())
                                <option value="missed" @selected($guest->interview==='missed')>Missed interview</option>
                            @endif
                        </select>
                    </label>
                    <label>Private notes
                        <textarea rows="5" name="notes" maxlength="2000" placeholder="Job-related observations and next steps">{{ old('notes',$guest->notes) }}</textarea>
                        <small>Only you can see these notes. They stay separate from the recruiting pipeline.</small>
                    </label>
                    <div><button class="em-btn primary"><flux:icon.check class="size-4"/> Save interview</button></div>
                </form>
                <section class="em-card em-fields">
                    <h2 class="em-row"><flux:icon.view-columns class="size-5"/> Recruiting pipeline</h2>
                    @if ($card)
                        <div><strong>{{ $card->listing->title }}</strong><p>{{ $card->stage->label() }}</p></div>
                        <div><a class="em-btn primary" href="{{ route('employer.pipeline.show',$card) }}">Open pipeline card <flux:icon.arrow-right class="size-4"/></a></div>
                    @elseif (!$entry)
                        <p>A walk-in has no linked candidate account. Share the public opening so they can apply directly.</p>
                    @elseif ($canRecruit && $jobs->isNotEmpty())
                        <form method="post" class="em-fields !p-0" action="{{ route('employer.events.visit.pipeline',[$event,$guest]) }}" data-confirm="Link this attendee to the selected job? A new profile card can be visible to the hiring team. Existing stages and assignments will stay unchanged.">
                            @csrf
                            <input type="hidden" name="revision" value="{{ $event->revision }}">
                            <input type="hidden" name="version" value="{{ $guest->revision }}">
                            <label>Event opening
                                <select name="job" required>
                                    @foreach ($jobs as $job)<option value="{{ $job->id }}">{{ $job->title }} · #{{ $job->id }}</option>@endforeach
                                </select>
                            </label>
                            <label>Starting stage for new cards
                                <select name="stage">
                                    <option value="shortlisted">Shortlisted</option>
                                    <option value="interested">Interested</option>
                                    <option value="interviewing" @selected($guest->interview==='completed')>Interviewing</option>
                                </select>
                            </label>
                            <small>Existing cards keep their stage, assignments and history.</small>
                            <div><button class="em-btn primary"><flux:icon.user-plus class="size-4"/> Link to pipeline</button></div>
                        </form>
                    @else
                        <p>No eligible opening or accessible card. Linking requires a live event job and a saved or contacted profile, an active application, or an existing card for that job.</p>
                    @endif
                </section>
            </div>
            <section class="em-card em-fields">
                <h2 class="em-row"><flux:icon.calendar-days class="size-5"/> Follow-up</h2>
                @if ($conversation)
                    <div><a class="em-btn primary" href="{{ route('messages.show',$conversation) }}"><flux:icon.chat-bubble-left-right class="size-4"/> Message candidate</a></div>
                @elseif ($guest->guest_email)
                    <div class="wrap-anywhere"><p>Guest approved email follow-up</p>
                        <a class="em-btn mt-2" href="mailto:{{ str_replace('%40','@',rawurlencode($guest->guest_email)) }}"><flux:icon.envelope class="size-4"/> Email guest</a>
                    </div>
                @else
                    <p>Attendance does not grant permission to contact this guest.</p>
                @endif
                @if ($guest->completed_at)
                    <p>Completed {{ $guest->completed_at->setTimezone($zone)->format('M j, Y') }}</p>
                @elseif ($guest->follow_up_on)
                    <div><span class="em-badge pending">{{ $guest->follow_up_on->toDateString() < $today ? 'Overdue' : 'Due' }} · {{ $guest->follow_up_on->format('M j, Y') }}</span></div>
                    <div class="em-row">
                        @foreach (['complete'=>'Mark complete','clear'=>'Clear'] as $action=>$label)
                            <form method="post" action="{{ $url }}" data-confirm="{{ $label }} this follow-up?">
                                @include('employer.events.visit-fields')
                                <button class="em-btn {{ $action==='complete' ? 'primary' : '' }}">{{ $label }}</button>
                            </form>
                        @endforeach
                    </div>
                @endif
                <form method="post" class="em-fields !p-0" action="{{ $url }}">
                    @include('employer.events.visit-fields',['action'=>'schedule'])
                    <label>Follow-up date (Eastern time)
                        <input name="date" type="date" required min="{{ $today }}" value="{{ old('date', !$guest->completed_at ? $guest->follow_up_on?->toDateString() : '') }}">
                    </label>
                    <small>Private reminders start at 9 AM Eastern on the due date. Scheduling does not message the attendee.</small>
                    <div><button class="em-btn primary">{{ $guest->follow_up_on && !$guest->completed_at ? 'Reschedule' : 'Schedule follow-up' }}</button></div>
                </form>
            </section>
        </div>
    @endif
    @if ($guest->canUndo())
        <form class="em-footer justify-end" method="post" action="{{ $url }}" data-confirm="{{ $entry ? 'Undo attendance and restore the previous RSVP status?' : 'Remove this walk-in and their contact details?' }}">
            @include('employer.events.visit-fields',['action'=>'undo'])
            <button class="em-btn danger">{{ $entry ? 'Undo attendance' : 'Remove walk-in' }}</button>
        </form>
    @endif
</x-employer.layout>

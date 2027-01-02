@php
    $contact = $meeting->contact;
    $active = $meeting->active_until->isFuture();
    $zone = \App\Services\InterviewTimes::zones()[$meeting->timezone];
@endphp
<x-employer.layout title="Interview details">
    <a class="em-link" href="{{ route('interviews.index', $active ? [] : ['view'=>'past']) }}">← Interviews</a>
    <div class="em-heading">
        <div>
            <p class="iv-round">{{ $meeting->roundLabel() }}</p>
            <h1>{{ $meeting->position() }}</h1>
            <p>{{ $employer ? $meeting->candidateName().' · ' : '' }}{{ $meeting->companyName() }}</p>
        </div>
        <div class="em-row">
            <span class="em-badge {{ $active ? ($meeting->label() === 'Confirmed' ? 'active' : 'pending') : 'draft' }}">{{ $employer ? $meeting->outcome() : $meeting->label() }}</span>
            @if (!$employer && $meeting->isScheduled())
                @include('interviews.prepare-link')
            @elseif (!$employer && $meeting->canRecord())
                @include('interviews.follow-up-link')
            @endif
        </div>
    </div>
    @include('candidate.hiring-feedback.prompt')
    @include('messages.pause', ['until'=>$paused])
    @if ($rounds->count() > 1)
        <nav class="em-row iv-rounds" aria-label="Interview rounds">
            @foreach ($rounds as $round)
                <a href="{{ route('interviews.show', $round) }}" @class(['em-btn compact', 'primary' => $meeting->is($round)]) @if ($meeting->is($round)) aria-current="page" @endif>
                    {{ $round->roundLabel() }} · {{ $employer ? $round->outcome() : $round->label() }}
                </a>
            @endforeach
        </nav>
    @endif
    @if ($business && $active)
        <x-recruiting-identity :company="$business" :sender="$meeting->ownerId()" :recruiter="$interviewerProfile" context="interview"/>
    @endif
    @if (! $employer && $active && $meeting->interviewer)
        <section class="em-card em-fields iv-consent">
            <div>
                <h2>Additional interviewer · {{ $meeting->interviewer->user->name }}</h2>
                @if ($meeting->interviewer_approved_at)
                    <p>You approved this interviewer for this round. They can access the confirmed time and meeting instructions until the interview ends. They can then submit feedback to the listing owner.</p>
                @else
                    <p>Allow this interviewer to see the job title, confirmed time and meeting instructions for this round? After the interview, they can submit feedback to the listing owner. This permission gives them no access to your application or messages. Declining this person keeps your interview with the employer.</p>
                @endif
            </div>
            @if ($editable)
                <div class="em-row">
                    @foreach (($meeting->interviewer_approved_at ? ['decline' => 'Withdraw approval'] : ['approve' => 'Approve interviewer', 'decline' => 'Decline interviewer']) as $action => $label)
                        <form method="post" action="{{ route('interviews.manage', $meeting) }}" data-confirm="{{ $label }} · {{ $meeting->interviewer->user->name }}? Your choice applies to this round only.">
                            @include('interviews.version', ['operation' => $action])
                            <button @class(['em-btn', 'primary' => $action === 'approve'])><flux:icon :icon="$action === 'approve' ? 'check' : 'x-mark'" class="size-4"/> {{ $label }}</button>
                        </form>
                    @endforeach
                </div>
            @endif
        </section>
    @endif
    <div class="iv-grid">
        <section class="em-card em-fields">
            @if ($meeting->starts_at)
                <h2>{{ $active ? 'Confirmed appointment' : 'Interview time' }}</h2>
                <div class="iv-time">
                    <flux:icon.calendar-days class="size-5"/>
                    @include('interviews.time',['time'=>$meeting->starts_at])
                    @if ($active)
                        <a class="em-btn" href="{{ route('interviews.calendar',$meeting) }}" download><flux:icon.arrow-down-tray class="size-4"/> Calendar (.ics)</a>
                    @endif
                </div>
                @if ($active)
                    <p>Calendar downloads are snapshots. Update your calendar after a change or cancellation.</p>
                @endif
            @endif
            @if ($calendarError)
                <p class="iv-callout" role="status">{{ $calendarError }}
                    @can('applications.own.update')
                        <a class="em-link" href="{{ route('interviews.availability') }}">Review availability →</a>
                    @endcan
                </p>
            @elseif ($meeting->openForBooking())
                @include('interviews.openings')
            @elseif ($slots)
                <h2>{{ $meeting->starts_at ? 'Replacement times' : 'Proposed times' }}</h2>
                <p>{{ $employer ? 'Waiting for the candidate to choose a time.' : 'Choose the time that works best for you.' }}
                    @if ($meeting->starts_at) The confirmed appointment stays in place until a replacement is accepted. @endif
                </p>
                @foreach ($slots as $index=>$time)
                    <div class="iv-time">
                        <flux:icon.clock class="size-5"/>
                        @include('interviews.time')
                        @if (!$employer && $editable && !$paused)
                            <form method="post" action="{{ route('interviews.update',$meeting) }}"
                                data-confirm="Confirm {{ $time->setTimezone($meeting->timezone)->format('D, M j, Y · g:i A T') }} with {{ $meeting->companyName() }}? {{ $meeting->starts_at ? 'This replaces your current appointment.' : '' }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="revision" value="{{ $meeting->revision }}">
                                <input type="hidden" name="action" value="confirm">
                                <input type="hidden" name="slot" value="{{ $index }}">
                                <button class="em-btn primary"><flux:icon.check class="size-4"/> Confirm time</button>
                            </form>
                        @endif
                    </div>
                @endforeach
            @elseif ($active && $meeting->status === 'requested' && $meeting->canChange())
                <p class="iv-callout">{{ $employer ? 'The candidate asked for different times. Send new options below.' : 'You requested different times. The employer can now offer new options.' }}
                    @if ($meeting->starts_at) Your current appointment remains confirmed. @endif
                </p>
            @elseif ($reschedule)
                <div class="iv-callout">
                    @if ($meeting->reschedule_requested_at)
                        <p>{{ $employer ? 'The candidate asked to reschedule. Send new times for them to choose from.' : 'You asked to reschedule. We’ll notify you when the employer sends new times.' }}</p>
                    @else
                        <p>This appointment was cancelled. A new time will only be booked after the candidate confirms it.</p>
                    @endif
                </div>
                @if ($employer && !$paused)
                    <a class="em-btn primary" href="{{ $meeting->application_submission_id ? route('interviews.application.create', $meeting->application_submission_id) : route('interviews.create', $meeting->pipeline_entry_id) }}">
                        <flux:icon.calendar-days class="size-4"/> Reschedule interview
                    </a>
                @elseif (!$employer && !$paused && !$meeting->reschedule_requested_at)
                    <form method="post" action="{{ route('interviews.update', $meeting) }}" data-confirm="Ask the employer to send new times? The cancelled appointment will stay off your calendar.">
                        @csrf @method('PATCH')
                        <input type="hidden" name="action" value="request">
                        <input type="hidden" name="revision" value="{{ $meeting->revision }}">
                        <button class="em-btn primary"><flux:icon.arrow-path class="size-4"/> Request reschedule</button>
                    </form>
                @endif
            @elseif (!$active)
                <p class="iv-callout">{{ $employer && $meeting->canRecord() && ! $meeting->attendance ? 'This interview has ended. Record attendance below.' : 'This interview is closed.' }}</p>
            @endif
            @if ($editable)
                @if ($employer && !$paused)
                    <details class="iv-change" @if ($errors->any() || $meeting->status === 'requested') open @endif>
                        <summary class="em-btn primary cursor-pointer"><flux:icon.calendar-days class="size-4"/> {{ $meeting->starts_at ? 'Reschedule interview' : 'Offer new times' }}</summary>
                        <form method="post" action="{{ route('interviews.update',$meeting) }}" data-confirm="Replace the proposed times? Any confirmed appointment stays in place until the candidate accepts a new time.">
                            @csrf @method('PATCH')
                            <input type="hidden" name="action" value="offer">
                            <input type="hidden" name="revision" value="{{ $meeting->revision }}">
                            @include('interviews.scheduling')
                            <button class="em-btn primary mt-4"><flux:icon.paper-airplane class="size-4"/> Send new times</button>
                        </form>
                    </details>
                @endif
                <div class="em-row">
                    @if (!$employer && !$paused && $meeting->status !== 'requested')
                        <form method="post" action="{{ route('interviews.update',$meeting) }}" data-confirm="Ask the employer for different times? Any confirmed appointment stays in place until a replacement is accepted.">
                            @csrf @method('PATCH')
                            <input type="hidden" name="action" value="request">
                            <input type="hidden" name="revision" value="{{ $meeting->revision }}">
                            <button class="em-btn primary"><flux:icon.arrow-path class="size-4"/> {{ $meeting->starts_at ? 'Request reschedule' : 'Request new times' }}</button>
                        </form>
                    @endif
                    @php($decline = !$employer && !$meeting->starts_at)
                    <form method="post" action="{{ route('interviews.update',$meeting) }}" data-confirm="{{ $decline ? 'Decline this invitation? This closes the invitation.' : 'Cancel this appointment and notify the other participant? If you only need a different time, use the reschedule option instead.' }} Remove any downloaded event from your calendar.">
                        @csrf @method('PATCH')
                        <input type="hidden" name="action" value="{{ $decline ? 'decline' : 'cancel' }}">
                        <input type="hidden" name="revision" value="{{ $meeting->revision }}">
                        <button class="em-btn danger"><flux:icon.x-circle class="size-4"/> {{ $decline ? 'Decline invitation' : 'Cancel interview' }}</button>
                    </form>
                </div>
            @endif
        </section>
        <aside class="em-card em-fields">
            <h2>Meeting details</h2>
            <div class="iv-info">
                <flux:icon :icon="['video'=>'video-camera','phone'=>'phone','onsite'=>'map-pin'][$meeting->format]" class="size-5"/>
                <strong>{{ \App\Models\Interview::FORMATS[$meeting->format] }} · {{ $meeting->duration }} min</strong>
            </div>
            <p>{{ $zone }}</p>
            @if ($active)
                @if ($meeting->format === 'video')
                    @if ($meeting->starts_at || $employer)
                        <a class="em-btn" target="_blank" rel="noopener noreferrer" href="{{ $meeting->location }}"><flux:icon.video-camera class="size-4"/> {{ $meeting->starts_at ? 'Join video call' : 'Check meeting link' }} ↗</a>
                    @else
                        <p>The video link will be available once you confirm a time.</p>
                    @endif
                    @if ($contact || $meeting->starts_at || $employer)
                        <p>{{ parse_url($meeting->location, PHP_URL_HOST) }}</p>
                    @endif
                @else
                    <p>{{ $meeting->location }}</p>
                @endif
            @endif
            @if ($contact)
                <a class="em-btn" href="{{ route('messages.show',$contact) }}"><flux:icon.chat-bubble-left-right class="size-4"/> Messages</a>
            @else
                <a class="em-btn" href="{{ $employer
                    ? route('employer.applicants.index', ['application' => $meeting->application_submission_id])
                    : route('candidate.submissions.show', $meeting->application_submission_id) }}">
                    <flux:icon.inbox class="size-4"/> View application
                </a>
            @endif
            @if ($employer && $contact)
                @if ($meeting->pipeline_entry_id && auth()->user()->can('applications.own.update'))
                    <a class="em-btn" href="{{ route('employer.pipeline.index', ['entry'=>$meeting->pipeline_entry_id]) }}"><flux:icon.calendar-days class="size-4"/> Pipeline activity & follow-ups</a>
                @endif
                <a class="em-link" href="{{ route('employer.pipeline.index',['listing'=>$meeting->job_listing_id]) }}">View recruiting pipeline →</a>
            @endif
        </aside>
    </div>
    @if ($employer)
        @include('interviews.management')
    @endif
</x-employer.layout>

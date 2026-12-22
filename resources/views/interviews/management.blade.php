@php
    $latest = $meeting->is($rounds->last());
    $mayManage = auth()->user()->can('applications.own.update');
@endphp
<div class="iv-grid iv-management">
    <section class="em-card em-fields">
        <h2><flux:icon.clipboard-document-list class="size-5"/> Interview preparation</h2>
        <p>These notes are private to you. They stay out of invitations, calendar files and team views.</p>
        @if ($mayManage)
            <form class="iv-stack" method="post" action="{{ route('interviews.manage', $meeting) }}"
                  data-confirm="Save your private preparation notes for round {{ $meeting->round_number }}?">
                @include('interviews.version', ['operation' => 'notes'])
                <label>Private notes
                    <textarea name="preparation" maxlength="4000" rows="5" placeholder="Questions to ask, experience to discuss or skills to verify">{{ old('action') === 'notes' && is_string(old('preparation')) ? old('preparation') : $meeting->preparation }}</textarea>
                </label>
                <button class="em-btn primary"><flux:icon.check class="size-4"/> Save notes</button>
            </form>
        @else
            <p class="whitespace-pre-wrap">{{ $meeting->preparation ?: 'No notes yet.' }}</p>
        @endif
    </section>
    <section class="em-card em-fields">
        @if ($active)
            <h2><flux:icon.user-group class="size-5"/> Interviewer</h2>
            @if ($meeting->interviewer)
                <p><strong>{{ $meeting->interviewer->user->name }}</strong> · {{ $meeting->interviewer_approved_at ? 'Approved' : 'Awaiting candidate approval' }}</p>
            @else
                <p>You’re leading this interview.</p>
            @endif
            @if ($editable && ($seats->isNotEmpty() || $meeting->interviewer_id))
                <form class="iv-stack" method="post" action="{{ route('interviews.manage', $meeting) }}"
                      data-confirm="Changing the interviewer ends any previous access. A new interviewer requires candidate approval.">
                    @include('interviews.version', ['operation' => 'assign'])
                    @include('interviews.seats')
                    <button class="em-btn primary"><flux:icon.user-plus class="size-4"/> Update interviewer</button>
                </form>
                <p>Once approved, they can view the confirmed time and meeting instructions for this round.</p>
            @elseif ($editable && auth()->user()->can('company.own.update'))
                <a class="em-link" href="{{ route('employer.teams.index', ['company' => $meeting->listing->employer_id]) }}">Manage hiring team →</a>
            @endif
        @else
            <h2><flux:icon.calendar-days class="size-5"/> Attendance</h2>
            <p>{{ $meeting->outcome() }} @if ($meeting->recorded_at) · {{ $meeting->recorded_at->setTimezone($meeting->timezone)->format('M j, g:i A T') }} @endif</p>
            @if ($meeting->attendance === 'completed')
                <a class="em-btn primary" href="{{ route('interviews.scorecards.show', $meeting) }}">
                    <flux:icon.clipboard-document-check class="size-4"/> {{ $scored ? 'Review scorecards' : 'Open scorecard' }}
                </a>
                @if ($scored)
                    <p>Attendance is locked because feedback was submitted.</p>
                @endif
            @endif
            @if (! $scored && $mayManage && ($latest || ! $meeting->attendance) && $meeting->canRecord())
                <form class="iv-stack" method="post" action="{{ route('interviews.manage', $meeting) }}" data-confirm="Record this round’s attendance? Marking it completed opens scorecards and alerts any approved interviewer. The candidate won’t be notified.">
                    @include('interviews.version', ['operation' => 'attendance'])
                    <label>Outcome
                        <select name="attendance" required>
                            <option value="">Choose an outcome</option>
                            @foreach (\App\Models\Interview::OUTCOMES as $value => $label)
                                <option value="{{ $value }}" @selected($value === $meeting->attendance)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="em-btn primary"><flux:icon.check class="size-4"/> Record attendance</button>
                </form>
            @endif
            @if ($mayManage && $canContinue)
                <a class="em-btn" href="{{ $meeting->application_submission_id ? route('interviews.application.create', $meeting->application_submission_id) : route('interviews.create', $meeting->pipeline_entry_id) }}">
                    <flux:icon.calendar-days class="size-4"/> Schedule round {{ $meeting->round_number + 1 }}
                </a>
            @endif
        @endif
    </section>
</div>

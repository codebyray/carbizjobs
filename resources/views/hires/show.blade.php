@php
    $terms = $hire->offer->terms;
    $details = $hire->startDetails();
    $planSteps = $hire->planProgress();
    $steps = $hire->progress();
    $total = $hire->stepCount();
    $zone = $terms['fields']['zone'];
    $shared = $hire->stage !== 'setup';
@endphp
<x-employer.layout title="New hire workspace">
    <div class="em-heading">
        <a class="em-link" href="{{ route('hires.index') }}">← New hire workspace</a>
        <a class="em-btn compact" href="{{ route('offers.show', $hire) }}"><flux:icon.document-text class="size-4"/> View accepted offer</a>
    </div>
    <nav class="em-row mb-5 text-sm" aria-label="Onboarding sections">
        @if ($hire->checkInOpen())
            <a class="em-link" href="#check-in">First-day confirmation</a>
        @endif
        @if ($hire->started() && $hire->checkInOpen())
            <a class="em-link" href="#follow-ups">Follow-ups</a>
        @endif
        <a class="em-link" href="#first-day">First-day plan</a>
        <a class="em-link" href="#questions">Questions{{ $hire->open_questions ? ' ('.$hire->open_questions.' open)' : '' }}</a>
        @if ($hire->tasks->isNotEmpty() || ($owner && $viewer->can('applications.own.update')))
            <a class="em-link" href="#checklist">Checklist</a>
        @endif
        @if ($owner && $viewer->can('applications.own.update'))
            <a class="em-link" href="#start-details">{{ $shared ? 'Edit start details' : 'Prepare start details' }}</a>
        @endif
    </nav>
    <div class="offer-grid">
        <div>
            <article class="em-card offer-letter">
                <header>
                    <div class="em-kicker">{{ $owner ? 'New hire' : 'Your new position' }}</div>
                    <h1>{{ $owner ? $terms['candidate'] : $terms['title'] }}</h1>
                    <div>{{ $owner ? $terms['title'].' · ' : '' }}{{ $terms['company'] }}</div>
                </header>
                <div class="offer-body">
                    <div>
                        <h2>{{ $shared ? 'Start details' : 'From the accepted offer' }}</h2>
                        @if (!$shared)
                            <p>{{ $owner ? 'Check the date and location below, then add a work contact to share the plan.' : 'Your employer still needs to confirm where to report and who to contact.' }}</p>
                        @else
                            <p>{{ $hire->planStep($viewer) }} · {{ $hire->updated_at->timezone($zone)->format('M j, Y · g:i A T') }}</p>
                        @endif
                    </div>
                    <dl>
                        <div><dt>Start date</dt><dd>{{ \Carbon\CarbonImmutable::parse($details['start'])->format('D, M j, Y') }}</dd></div>
                        <div><dt>{{ $shared ? 'Reporting location' : 'Offer location' }}</dt><dd>{{ $details['location'] }}</dd></div>
                        @if ($shared)
                            <div><dt>Hiring contact</dt><dd>{{ $details['contact'] }}</dd></div>
                            <div>
                                <dt>Get in touch</dt>
                                @if ($details['email'])<dd><a class="em-link" href="mailto:{{ $details['email'] }}">{{ $details['email'] }}</a></dd>@endif
                                @if ($details['phone'])<dd><a class="em-link" href="tel:{{ $details['phone'] }}">{{ $details['phone'] }}</a></dd>@endif
                            </div>
                        @endif
                    </dl>
                    @if ($hire->correction)
                        <div class="rounded-xl bg-[var(--soft)] p-4">
                            <h2>{{ \App\Models\NewHire::CORRECTIONS[$hire->correction] }} needs review</h2>
                            <p>{{ $owner ? 'The candidate flagged this item. Check with them and share the corrected plan below.' : 'Your employer has been asked to review this item. You can review the plan again after they update it.' }}</p>
                        </div>
                    @endif
                    @if (!$owner && $shared && !$hire->correction)
                        @can('applications.own.update')
                            @include('hires.review')
                        @endcan
                    @endif
                </div>
            </article>
            @if ($hire->checkInOpen())
                @include('hires.check-in')
                @if ($hire->started())
                    @include('hires.follow-ups')
                @endif
            @endif
            @include('hires.first-day')
            @include('hires.questions')
            @include('hires.checklist')
            @if ($owner)
                @can('applications.own.update')
                    @include('hires.share')
                @endcan
            @endif
        </div>
        <aside>
            <section class="em-card em-fields">
                <h2><flux:icon.clipboard-document-check class="size-5"/> Onboarding progress</h2>
                <div>
                    <div class="mb-2 flex justify-between gap-2">
                        <strong>{{ $steps }} of {{ $total }} steps complete</strong>
                        <strong>{{ round($steps / $total * 100) }}%</strong>
                    </div>
                    <progress aria-label="Onboarding progress" class="w-full" value="{{ $steps }}" max="{{ $total }}"></progress>
                </div>
                <ol class="grid gap-5">
                    @foreach (['Hire confirmed', 'Employer shares start details', 'Candidate confirms details'] as $step)
                        <li class="flex items-start gap-3">
                            <flux:icon :icon="$loop->iteration <= $planSteps ? 'check-circle' : 'clock'" @class(['size-5 shrink-0', $loop->iteration <= $planSteps ? 'text-[var(--blue)]' : 'text-[var(--muted)]'])/>
                            <div>
                                <strong>{{ $step }}</strong>
                                <p>{{ $loop->first ? $hire->offer->hired_at->timezone($zone)->format('M j, Y') : ($loop->iteration <= $planSteps ? 'Complete' : ($loop->iteration === $planSteps + 1 ? $hire->planStep($viewer) : 'Up next')) }}</p>
                            </div>
                        </li>
                    @endforeach
                    @if ($hire->first_day_revision)
                        <li class="flex items-start gap-3">
                            <flux:icon :icon="$hire->first_day_acknowledged_at ? 'check-circle' : 'clock'" class="size-5 shrink-0 text-[var(--blue)]"/>
                            <div>
                                <a class="em-link" href="#first-day">First-day plan</a>
                                <p>{{ $hire->first_day_acknowledged_at ? 'Acknowledged' : ($hire->first_day_shared_at ? 'Awaiting candidate acknowledgment' : 'Awaiting employer update') }}</p>
                            </div>
                        </li>
                    @endif
                    @if ($hire->questions_count)
                        <li class="flex items-start gap-3">
                            <flux:icon.chat-bubble-left-right class="size-5 shrink-0 text-[var(--blue)]"/>
                            <div>
                                <a class="em-link" href="#questions">First-day questions</a>
                                <p>{{ $hire->questions_count - $hire->open_questions }} of {{ $hire->questions_count }} answered</p>
                            </div>
                        </li>
                    @endif
                    @if ($hire->checkInOpen())
                        @foreach (['candidate_confirmed_at' => 'Candidate', 'employer_confirmed_at' => 'Employer'] as $field => $role)
                            <li class="flex items-start gap-3">
                                <flux:icon :icon="$hire->$field ? 'check-circle' : 'clock'" class="size-5 shrink-0 text-[var(--blue)]"/>
                                <a class="em-link" href="#check-in">{{ $role }} check-in · {{ $hire->$field ? 'Confirmed' : 'Pending' }}</a>
                            </li>
                        @endforeach
                    @endif
                </ol>
                @if ($hire->stage === 'ready' && !$hire->checkInOpen())
                    <p>First-day confirmation opens on {{ $hire->startDay()->format('M j, Y') }} in the job’s time zone.</p>
                @endif
                <a class="em-link" href="{{ route('notifications.preferences') }}"><flux:icon.bell class="size-4"/> Reminder preferences</a>
                @if ($hire->tasks->isNotEmpty() || ($owner && $viewer->can('applications.own.update')))
                    <a class="em-btn" href="#checklist"><flux:icon.clipboard-document-list class="size-4"/> {{ $hire->tasks->isEmpty() ? 'Set up checklist' : 'Checklist · '.$hire->tasks->whereNotNull('completed_at')->count().' of '.$hire->tasks->count() }}</a>
                @endif
                <p class="border-t border-[var(--line)] pt-4">Only the listing owner and candidate can see this plan. Confirming details leaves the accepted offer unchanged and does not record attendance.</p>
            </section>
            @if (!$owner && $hire->canWithdraw() && $viewer->can('applications.own.update'))
                <section class="em-card em-fields">
                    <h2><flux:icon.user-minus class="size-5"/> Unable to start?</h2>
                    <p>Use this only if you won’t be joining {{ $terms['company'] }}. For a date change, contact your employer instead.</p>
                    <form method="post" action="{{ route('hires.outcome', $hire) }}"
                          data-confirm="Withdraw from {{ $terms['title'] }} at {{ $terms['company'] }}? This closes onboarding for both of you, stops reminders and shares your decision with the employer. You cannot undo it.">
                        @csrf @method('PATCH')
                        <input type="hidden" name="version" value="{{ $hire->version }}">
                        <input type="hidden" name="action" value="withdraw">
                        <button class="em-btn danger"><flux:icon.user-minus class="size-4"/> Withdraw before starting</button>
                    </form>
                </section>
            @endif
        </aside>
    </div>
</x-employer.layout>

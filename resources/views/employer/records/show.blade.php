@php
    [$backRoute, $backLabel] = match (request()->route()->getName()) {
        'employer.applicants.record' => ['employer.applicants.index', 'Applicants'],
        'employer.pipeline.record' => ['employer.pipeline.index', 'Recruiting pipeline'],
        default => ['employer.shortlists.index', 'Candidate shortlists'],
    };
@endphp
<x-employer.layout title="Candidate record">
    <div class="candidate-record">
        <a class="em-link" href="{{ route($backRoute) }}">← {{ $backLabel }}</a>
        <header class="em-heading">
            <div class="flex min-w-0 items-center gap-4">
                @if ($profile?->photo)
                    <img class="size-14 rounded-full object-cover" src="{{ route('candidates.photo', $profile->handle) }}" alt="">
                @else
                    <span class="shortlist-initials shrink-0">{{ $profile?->initials() ?? Str::upper(Str::substr($name, 0, 1)) }}</span>
                @endif
                <div class="min-w-0">
                    <h1>{{ $name }}</h1>
                    @if ($listing)
                        <p>{{ $listing->title }} · {{ $company->name }} · Job #{{ $listing->id }}</p>
                    @else
                        <p>{{ $profile->headline }} @if ($profile->location()) · {{ $profile->location() }} @endif</p>
                    @endif
                </div>
            </div>
            @if ($profile)
                <div class="em-row">
                    <a class="em-btn compact" href="{{ $profile->url() }}"><flux:icon.user class="size-4"/> View profile</a>
                    <x-profile-report-button :profile="$profile"/>
                </div>
            @endif
        </header>

        <nav class="em-tabs" aria-label="Candidate record">
            <a href="{{ request()->url() }}" @unless(isset($timeline) || isset($team)) aria-current="page" @endunless>Overview</a>
            <a href="{{ request()->url() }}?tab=activity" @isset($timeline) aria-current="page" @endisset>Activity timeline</a>
            @if ($card)
                <a href="{{ route('employer.pipeline.record', ['id' => $card->id, 'tab' => 'team']) }}" @isset($team) aria-current="page" @endisset>Team</a>
            @endif
        </nav>

        @if (isset($team))
            @include('employer.records.team', $team)
        @elseif (isset($timeline))
            @include('employer.records.timeline', $timeline)
        @else
            <section class="em-card record-actions" aria-label="Recruiting actions">
                <div class="em-row">
                    @if ($entry)<span class="em-badge draft">Quick Apply · {{ $entry->status() }}</span>@endif
                    @if ($contact)
                        <span class="em-badge {{ $contact->status === 'accepted' ? 'active' : 'pending' }}">Contact {{ $contact->status }}</span>
                    @endif
                    @if ($card)
                        <span class="em-badge draft">{{ $card->stage->label() }}</span>
                        <small>{{ $card->assignee ? 'Assigned to '.$card->assignee->name : 'Unassigned' }}</small>
                        @if ($card->follow_up_on)<strong>{{ $card->followUpLabel() }}</strong>@endif
                    @elseif ($entry)
                        <small>Not in pipeline</small>
                    @else
                        <small>Saved {{ $saved->created_at->format('M j, Y') }}</small>
                    @endif
                </div>
                @include('employer.records.progress')
                <div class="record-next" aria-labelledby="record-next-title">
                    <div>
                        <span class="em-kicker">Recommended next step</span>
                        <h2 id="record-next-title">{{ $guide->title }}</h2>
                        <p>{{ $guide->reason }}</p>
                    </div>
                </div>
                <div class="em-row record-buttons">
                    @if ($projects->isNotEmpty())
                        <a class="em-btn compact" href="#portfolio"><flux:icon.photo class="size-4"/> Portfolio ({{ $projects->count() }})</a>
                    @endif
                    @include('employer.records.actions')
                    @if ($entry)
                        <x-employer.pool-button :submission="$entry" :company-id="$company->id"/>
                    @elseif ($profile?->discoverable && \App\Models\PlatformSetting::option('candidate_directory'))
                        <x-employer.pool-button :profile="$profile" :company-id="$company?->id"/>
                        @if ($invitation)
                            <a class="em-btn primary" href="{{ route('employer.invitations.index', ['invitation' => $invitation->id]) }}"><flux:icon.envelope class="size-4"/> View invitation</a>
                        @elseif ($owner && $canEdit && (!$card || !in_array($card->stage, \App\Models\PipelineEntry::CLOSED, true)))
                            <x-employer.invite-button :profile="$profile" :targets="\App\Models\JobInvitation::targets(auth()->user(), [$profile->id], $listing)" :company-id="$company?->id" :job-id="$listing?->id ?? null"/>
                        @endif
                    @endif
                </div>
            </section>

            <div @class(['record-columns', 'record-contact-first' => $card && !$entry && $owner])>
                <div>
                    @if ($projects->isNotEmpty())
                        <section id="portfolio" class="em-card scroll-mt-28">
                            <h2><flux:icon.photo/> Project portfolio</h2>
                            <div class="record-content">
                                @foreach ($projects as $project)
                                    @php($selectedProject = $picked->contains('id', $project->id))
                                    <details @if ($loop->first && $projects->count() === 1) open @endif>
                                        <summary class="cursor-pointer py-2 font-bold wrap-anywhere">
                                            {{ $project->title }}
                                            <span class="em-badge draft">{{ $selectedProject ? 'Selected for this job' : 'Shared profile' }}</span>
                                        </summary>
                                        @include('candidate.portfolio.project', ['owner' => false, 'inRecord' => true, 'applicationPortfolio' => $selectedProject ? $entry : null])
                                    </details>
                                @endforeach
                            </div>
                        </section>
                    @endif
                    @if ($entry)
                        @php($applicant = $entry->applicant)
                        <section class="em-card" id="submitted-application">
                            <h2><flux:icon.inbox/> Application #{{ $entry->id }}</h2>
                            <div class="record-content">
                                <p>Submitted {{ $entry->created_at->format('M j, Y') }} · <a class="em-link" href="mailto:{{ $applicant['email'] }}">{{ $applicant['email'] }}</a></p>
                                @include('candidate.application-content', ['fileRoute' => 'employer.applicants.resume',
                                    'qualificationJob' => $listing, 'reviewed' => $badges->get($entry->user_id)?->pluck('shared_label')])
                                @if (!isset($applicant['resume']))<p>No resume attached.</p>@endif
                                @if ($entry->reviewed_at)
                                    <small>Reviewed {{ $entry->reviewed_at->format('M j, Y') }}</small>
                                @elseif ($canEdit)
                                    <form method="POST" action="{{ route('employer.applicants.review', $entry) }}"
                                        data-confirm="{{ $name }} will see that you reviewed this application.">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="inbox" value="1">
                                        <button class="em-btn compact"><flux:icon.check class="size-4"/> Mark reviewed</button>
                                    </form>
                                @endif
                            </div>
                        </section>
                        @if ($owner && $entry->latestCommunication)
                            <section class="em-card" id="latest-update">
                                <h2><flux:icon.envelope/> Latest application update</h2>
                                @include('employer.communications.history', ['history' => [$entry->latestCommunication]])
                            </section>
                        @endif
                        @include('support.preview', ['previewId' => 'application-preview', 'previewTitle' => 'Submitted resume'])
                    @elseif ($card?->application_submission_id)
                        <section class="em-card">
                            <h2><flux:icon.lock-closed/> Private application</h2>
                            <p class="record-content">Your pipeline access does not include this application or its resume.</p>
                        </section>
                    @endif
                    @if ($profile)
                        <section class="em-card">
                            <h2><flux:icon.identification/> Professional profile</h2>
                            <div class="record-content">
                                @if ($listing)<strong>{{ implode(' · ', array_filter([$profile->headline, $profile->location()])) }}</strong>@endif
                                @if ($profile->intro)<p class="whitespace-pre-line">{{ $profile->intro }}</p>@endif
                                @if ($profile->skills)<p><strong>Skills</strong> · {{ $profile->skills }}</p>@endif
                            </div>
                        </section>
                    @endif
                    @if ($owner && $listing)
                        @include('employer.records.history')
                    @elseif ($saved)
                        @include('employer.records.positions')
                    @endif
                </div>
                <aside>
                    @include('employer.records.contact')
                    @if ($owner && $canEdit && $card && !$card->confirmed_hire_exists)
                        @include('employer.records.advancement')
                    @endif
                    @if (!$saved && $positions->isNotEmpty())
                        @include('employer.records.positions')
                    @endif
                    @if ($saved)
                        <section class="em-card">
                            <h2><flux:icon.lock-closed/> Your shortlist</h2>
                            <div class="record-content">
                                <strong>{{ $saved->shortlists->pluck('name')->join(', ') ?: 'Unfiled' }}</strong>
                                <p class="whitespace-pre-line">{{ $saved->note ?: 'No private note.' }}</p>
                            </div>
                        </section>
                    @endif
                </aside>
            </div>
        @endif
    </div>
    @if ($profile || (isset($projects) && $projects->isNotEmpty()))
        <x-profile-report-dialog/>
        @if (isset($timeline) || isset($team) || empty($contactOptions))
            <x-board.toasts templates-only/>
        @endif
    @endif
    @unless(isset($timeline) || isset($team))
        @include('contacts.composer')
    @endunless
</x-employer.layout>

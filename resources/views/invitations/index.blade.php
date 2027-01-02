@php
    $route = $incoming ? 'candidate.invitations.index' : 'employer.invitations.index';
@endphp
<x-employer.layout title="Job invitations">
    <div class="em-heading">
        <div>
            <h1>Job invitations</h1>
            <p>{{ $incoming ? 'Accept to share your interest. Applying and connecting for private messages are separate steps.' : 'Track interest and Quick Apply submissions. External applications are not tracked.' }}</p>
        </div>
        @if ($incoming)
            <a class="em-btn" href="{{ route('candidate.profile.edit') }}"><flux:icon.adjustments-horizontal class="size-4"/> Contact preferences</a>
        @else
            <div class="em-row">
                <a class="em-btn" href="{{ route('employer.analytics.sourcing') }}"><flux:icon.chart-bar class="size-4"/> Sourcing analytics</a>
                <a class="em-btn" href="{{ route('employer.invitations.templates') }}"><flux:icon.document-duplicate class="size-4"/> Invitation templates</a>
                @if (\App\Models\PlatformSetting::option('candidate_directory'))
                    <a class="em-btn primary" href="{{ route('candidates.index') }}"><flux:icon.magnifying-glass class="size-4"/> Find candidates</a>
                @endif
            </div>
        @endif
    </div>
    @can('applications.own.view')
        <a class="em-link mb-4 inline-block" href="{{ route($incoming ? 'candidate.interests.index' : 'employer.interests.index') }}">
            Invitations from introductions · {{ $incoming ? 'My interests' : 'Candidate interest' }} →
        </a>
    @endcan
    @if (isset($filters['invitation']))
        <a class="em-link mb-4 inline-block" href="{{ route($route) }}">← All invitations</a>
    @else
        <nav class="em-tabs" aria-label="Filter invitations">
            @foreach (['' => 'All', 'pending' => 'Pending', 'accepted' => 'Accepted', 'declined' => 'Declined', 'applied' => 'Applied', 'closed' => 'Closed'] as $key => $label)
                <a href="{{ route($route, array_filter(['status' => $key])) }}" @if (($filters['status'] ?? '') === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    @endif
    <div class="grid">
        @forelse ($invitations as $invite)
            @php
                $active = $open->contains($invite->id);
                $applied = $invite->application_submission_id;
                $status = $applied ? 'Applied' : ($active || $invite->status === 'declined' ? ucfirst($invite->status) : 'Closed');
                $job = $invite->job?->employer_id === $invite->employer_id ? $invite->job : null;
            @endphp
            <article class="em-card em-preview min-w-0 wrap-anywhere">
                <div class="em-row justify-between">
                    <div class="min-w-0">
                        <h2>
                            @unless ($incoming)<a class="em-link" href="{{ $invite->profile->url() }}">{{ $invite->profile->display_name }}</a> · @endunless
                            {{ $job?->title ?? 'Closed listing #'.$invite->job_listing_id }}
                        </h2>
                        <p>{{ $invite->company->name }} · Sent {{ $invite->created_at->format('M j, Y') }}
                            @if ($invite->responded_at && $invite->status !== 'closed')
                                · {{ ucfirst($invite->status) }} {{ $invite->responded_at->format('M j, Y') }}
                            @elseif ($active)
                                · Respond by {{ $invite->valid_until->format('M j, Y') }}
                            @endif
                        </p>
                    </div>
                    <span class="em-badge {{ $active && !$invite->responded_at ? 'pending' : ($applied || $status === 'Accepted' ? 'active' : '') }}">{{ $status }}</span>
                </div>
                @if ($incoming && $active)
                    <x-recruiting-identity :company="$invite->company" :sender="$invite->sender_id" :recruiter="$invite->recruiter" context="invitation"/>
                @endif
                <p class="whitespace-pre-line rounded-xl bg-[var(--subtle)] p-4">{{ $invite->message }}</p>
                @if ($incoming)<x-recruitment-safety :text="$invite->message"/>@endif
                <div class="em-row">
                    @if ($incoming && $active && $invite->status === 'pending' && auth()->user()->can('profile.own.update'))
                        @foreach (['accept' => 'Accept invitation', 'decline' => 'Decline'] as $action => $label)
                            <form method="post" action="{{ route('candidate.invitations.respond', $invite) }}"
                                data-confirm="{{ $action === 'accept' ? 'Tell the employer you’re interested? You’ll still choose whether to submit an application.' : 'Tell the employer you’re declining this invitation?' }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="action" value="{{ $action }}">
                                <button class="em-btn {{ $action === 'accept' ? 'primary' : '' }}"><flux:icon :icon="$action === 'accept' ? 'check' : 'x-mark'" class="size-4"/> {{ $label }}</button>
                            </form>
                        @endforeach
                    @endif
                    @if ($incoming && $active && $invite->status === 'accepted' && $job?->acceptsOnSite() && auth()->user()->can(['applications.own.view', 'applications.own.create']))
                        <a class="em-btn primary" href="{{ route('candidate.submissions.create', $job) }}"><flux:icon.paper-airplane class="size-4"/> Quick Apply</a>
                    @endif
                    @if ($applied && ($incoming || $invite->readable_application) && auth()->user()->can('applications.own.view'))
                        <a class="em-btn primary" href="{{ route($incoming ? 'candidate.submissions.show' : 'employer.applicants.record', $applied) }}"><flux:icon.document-text class="size-4"/> View application</a>
                    @endif
                    @if (!$incoming && $invite->card_id)
                        <a class="em-btn" href="{{ route('employer.pipeline.record', $invite->card_id) }}"><flux:icon.view-columns class="size-4"/> Pipeline record</a>
                    @endif
                    @if ($job)
                        <a class="em-btn" href="{{ $job->publicUrl() }}"><flux:icon.briefcase class="size-4"/> {{ $incoming && $active && $invite->status === 'accepted' && !$job->acceptsOnSite() ? 'View job and apply' : 'View job' }}</a>
                    @endif
                </div>
            </article>
        @empty
            <section class="em-card em-empty">
                <flux:icon.envelope class="size-7"/>
                <h2>No invitations to show</h2>
                <p>{{ $incoming ? 'Job invitations from approved employers appear here.' : 'Select Invite to apply on an eligible candidate’s profile to send a job invitation.' }}</p>
            </section>
        @endforelse
    </div>
    {{ $invitations->links() }}
</x-employer.layout>

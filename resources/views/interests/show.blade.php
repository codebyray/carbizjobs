<x-employer.layout title="Introduction">
    <div class="em-editor">
        <a class="em-link" href="{{ route($inbox ? 'employer.interests.index' : 'candidate.interests.index') }}">← {{ $inbox ? 'Candidate interest' : 'My interests' }}</a>
        <div class="em-heading">
            <div class="min-w-0 wrap-anywhere">
                <h1>{{ $inbox ? $entry->introduction['name'] : $entry->company_name }}</h1>
                <p>@if ($inbox){{ $entry->company_name }} · @endif{{ $entry->job_title ?? 'Future opportunities' }} · {{ $entry->created_at->format('M j, Y') }}</p>
            </div>
            <span class="em-badge">{{ $entry->label() }}</span>
        </div>
        @if (!$entry->introduction)
            <section class="em-card em-fields"><p>This introduction is no longer shared.</p></section>
        @else
            @if (!$inbox && $invitation)
                <section class="em-card em-fields wrap-anywhere">
                    <h2>You’re invited to apply</h2>
                    <p>{{ $invitation->title }} · {{ $entry->company_name }}</p>
                    <p>You decide whether to apply. The invitation expires after {{ App\Models\JobInvitation::VALID_DAYS }} days or when the role closes.</p>
                    <div class="em-row"><a class="em-btn primary" href="{{ $invitation->publicUrl() }}">View job and apply <flux:icon.arrow-right class="size-4"/></a></div>
                </section>
            @elseif (!$inbox && (!$active || $entry->invited_at))
                <p>{{ !$active ? 'This introduction is currently unavailable to the employer.' : 'This invitation is no longer active.' }}</p>
            @endif
            <section class="em-card em-fields wrap-anywhere">
                <div class="em-row">
                    <h2>{{ $inbox ? 'Introduction' : 'Your introduction' }}</h2>
                    @if ($entry->community_at)<span class="em-badge active">Talent community</span>@endif
                </div>
                <p class="whitespace-pre-line">{{ $entry->introduction['body'] }}</p>
                @if ($inbox && $profile)
                    <div class="em-row">
                        <a class="em-link" href="{{ $profile->url() }}">View professional profile</a>
                        <x-employer.portfolio-link :count="$projects" :url="$profile->url()"/>
                    </div>
                @elseif (!$inbox)
                    <p class="text-sm">Sent as {{ $entry->introduction['name'] }} · {{ !$entry->candidate_profile_id ? 'Introduction only' : ($entry->highlight_portfolio ? 'Profile and portfolio links' : 'Profile link') }}</p>
                @endif
                @if ($inbox && !$entry->reviewed_at)
                    @can('applications.own.update')
                        <form method="post" action="{{ route('employer.interests.review', $entry) }}">
                            @csrf @method('PATCH')
                            <button class="em-btn compact" name="action" value="review">Mark reviewed</button>
                        </form>
                    @endcan
                @endif
            </section>
            @if ($inbox)
                @can('applications.own.update')
                    @if ($entry->invited_at)
                        <p>Invitation sent {{ $entry->invited_at->format('M j, Y') }}.</p>
                    @elseif ($openings->isEmpty())
                        <p>No eligible openings for an invitation right now.</p>
                    @endif
                    @foreach (['invite' => $openings, 'pipeline' => $positions] as $action => $jobs)
                        @continue($jobs->isEmpty())
                        @php($invite = $action === 'invite')
                        <form class="em-card em-fields" method="post" action="{{ $invite ? route('employer.interests.review', $entry) : route('employer.pipeline.store') }}"
                              data-confirm="{{ $invite ? 'Send this candidate an invitation to apply? This counts toward your company contact limit.' : 'Add this shared profile to the hiring team’s pipeline at the Interested stage?' }}">
                            @csrf
                            @if ($invite)
                                @method('PATCH')
                                <input type="hidden" name="action" value="invite">
                                <h2>Invite to apply</h2>
                                <p>You can send one invitation for this introduction. It counts toward your company contact limit.</p>
                            @else
                                <input type="hidden" name="interest" value="{{ $entry->id }}">
                                <input type="hidden" name="candidate_profile_id" value="{{ $profile->id }}">
                                <input type="hidden" name="stage" value="interested">
                                <h2>Recruiting pipeline</h2>
                                <p>Only the profile goes on the card. The introduction stays private.</p>
                            @endif
                            <label>Opening
                                <select name="job_listing_id" required>
                                    @if ($jobs->count() > 1)<option value="">Choose a position</option>@endif
                                    @foreach ($jobs as $job)
                                        <option value="{{ $job->id }}">{{ $job->title }} · #{{ $job->id }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <div class="em-row"><button class="em-btn {{ $invite ? 'primary' : '' }}">{{ $invite ? 'Send invitation' : 'Add to pipeline' }}</button></div>
                        </form>
                    @endforeach
                @endcan
            @endif
            @can($inbox ? 'applications.own.update' : 'applications.own.withdraw')
                <section class="em-card em-fields">
                    <h2>Manage introduction</h2>
                    <p>Ending this introduction removes the shared details, any pending invitation and this community signup. Separate applications and existing pipeline cards are unaffected.</p>
                    <div class="em-row">
                        @if (!$inbox)
                            @foreach (['unshare' => 'Remove profile link', 'leave' => 'Leave community'] as $action => $label)
                                @continue($action === 'unshare' ? !$entry->candidate_profile_id : !$entry->community_at)
                                <form method="post" action="{{ route('candidate.interests.withdraw', $entry) }}" data-confirm="{{ $label }} and keep the introduction open?">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="action" value="{{ $action }}">
                                    <button class="em-btn">{{ $label }}</button>
                                </form>
                            @endforeach
                        @endif
                        <form method="post" action="{{ route($inbox ? 'employer.interests.review' : 'candidate.interests.withdraw', $entry) }}" data-confirm="Permanently remove this introduction and its linked permissions?">
                            @csrf @method('PATCH')
                            <input type="hidden" name="action" value="{{ $inbox ? 'close' : 'withdraw' }}">
                            <button class="em-btn danger">{{ $inbox ? 'Close introduction' : 'Withdraw interest' }}</button>
                        </form>
                    </div>
                </section>
            @endcan
        @endif
    </div>
</x-employer.layout>

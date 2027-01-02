@php
    $inviteTargets = $incoming ? [] : \App\Models\JobInvitation::targets(auth()->user(), $requests->where('status', 'accepted')->pluck('candidate_profile_id')->all());
    $title = $incoming ? 'Contact requests' : 'Sent requests';
    $route = $incoming ? 'candidate.contacts.index' : 'employer.contacts.index';
    $tabs = ['' => 'All', 'pending' => 'Pending', 'accepted' => 'Accepted', 'closed' => 'Closed'];
    if ($incoming) $tabs['blocked'] = 'Blocked';
@endphp
<x-employer.layout :title="$title">
    <div class="em-heading">
        <div>
            <h1>{{ $title }}</h1>
            <p>{{ $incoming ? 'Review introductions from approved employers. Your account email stays private.' : 'Track candidate responses and follow up on your introductions.' }}</p>
        </div>
        @if ($incoming)
            <a class="em-btn" href="{{ route('candidate.profile.edit') }}"><flux:icon.adjustments-horizontal class="size-4"/> Contact preferences</a>
        @else
            <div class="em-row">
                <a class="em-btn" href="{{ route('employer.endorsements.index') }}"><flux:icon.hand-thumb-up class="size-4"/> Endorsement requests</a>
                <a class="em-btn primary" href="{{ route('employer.shortlists.index') }}"><flux:icon.bookmark class="size-4"/> Candidate shortlists</a>
            </div>
        @endif
    </div>
    @unless ($incoming)
        @include('messages.pause', ['until' => auth()->user()->messagingPauseUntil()])
    @endunless
    @if ($incoming && !$profile?->accepts_contact)
        <section class="em-card em-fields">
            <h2>New requests are off</h2>
            <p>Choose Public or Employers only in your <a class="em-link" href="{{ route('candidate.profile.edit') }}">professional profile</a>, then allow contact requests. Directory listing is optional.</p>
        </section>
    @elseif (!$incoming && ! \App\Models\CandidateProfile::approvedEmployer(auth()->user()))
        <section class="em-card em-fields">
            <h2>Company approval required</h2>
            <p>Only approved companies can send contact requests. Check your company status before contacting a candidate.</p>
        </section>
    @endif
    <nav class="em-tabs" aria-label="Filter requests">
        @foreach ($tabs as $key=>$label)
            <a href="{{ route($route, $key ? ['status'=>$key] : []) }}" @if (($status ?? '') === $key && !request('request')) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @forelse ($requests as $contact)
        @php
            $company = $contact->company;
            $subtitle = $incoming ? implode(', ', array_filter([$company?->city, $company?->state_code])) : 'From '.$company->name;
            $latest = $incoming && ($latestIds->contains($contact->id) || $contact->status === 'accepted');
            $pending = $contact->status === 'pending';
            $active = !$incoming || $contact->senderEligible();
            $job = $contact->job?->employer_id === $company?->id && $active ? $contact->job : null;
        @endphp
        <article @class(['em-card contact-card', 'sent-request' => !$incoming])>
            <header class="contact-row">
                @if ($incoming && $company)
                    <x-employer.logo :company="$company"/>
                @elseif (!$incoming)
                    <span class="shortlist-initials">{{ $contact->profile->initials() }}</span>
                @endif
                <div class="min-w-0 flex-1">
                    <h2>
                        @if (!$incoming)
                            <a class="em-link" href="{{ $contact->profile->url() }}">{{ $contact->profile->display_name }}</a>
                        @elseif ($active && $company->showsCareerLink())
                            <a class="em-link" href="{{ $company->publicUrl() }}">{{ $company->name }}</a>
                        @else
                            {{ $company?->name ?? 'Former employer' }}
                        @endif
                    </h2>
                    <p class="text-sm">{{ $subtitle ? $subtitle.' · ' : '' }}
                        <time datetime="{{ $contact->created_at->toAtomString() }}">{{ $contact->created_at->format('M j, Y') }}</time>
                    </p>
                </div>
                <span @class(['em-badge', 'active'=>$contact->status==='accepted','pending'=>$pending,'draft'=>!$pending && $contact->status!=='accepted'])>{{ $contact->label($incoming) }}</span>
            </header>
            <div class="contact-body">
                @if ($incoming && $active && ($pending || $contact->status === 'accepted'))
                    <x-recruiting-identity :company="$company" :sender="$contact->sender_id" :recruiter="$contact->recruiter"/>
                @endif
                <div class="contact-intro whitespace-pre-line">{{ $contact->introduction }}</div>
                @if ($incoming)<x-recruitment-safety :text="$contact->introduction"/>@endif
                @if ($incoming && $active && $pending && $company)
                    <p class="text-sm">Accepting lets this employer contact you about other jobs at {{ $company->name }} and invite you to its hiring events. It does not give other companies permission to message you.</p>
                @endif
                @if ($job)
                    <a class="contact-job em-link inline-flex items-center gap-2" href="{{ $job->publicUrl() }}"><flux:icon.briefcase class="size-4"/> {{ $job->title }} <flux:icon.arrow-up-right class="size-4"/></a>
                @elseif ($contact->job_listing_id)
                    <p class="text-sm">The attached job is no longer available.</p>
                @endif
                <div class="contact-actions">
                    @if (!$incoming && in_array($contact->status, ['pending', 'accepted'], true) && auth()->user()->can(['jobs.own.view', 'applications.own.view', 'applications.own.update']))
                        <a class="em-btn compact" href="{{ route('employer.pipeline.index', ['candidate' => $contact->candidate_profile_id, 'listing' => $job?->id]) }}"><flux:icon.view-columns class="size-4"/> Add to pipeline</a>
                    @endif
                    @if (!$incoming && $contact->status === 'accepted')
                        <x-employer.invite-button :profile="$contact->profile" :targets="$inviteTargets" :company-id="$company->id" secondary/>
                    @endif
                    @if ($incoming && $pending && !$active)
                        <p class="text-sm">This employer can no longer receive an acceptance.</p>
                    @elseif ($contact->status === 'accepted')
                        @if ($active && (!$incoming || $profile?->visibility !== 'private'))
                            <a class="em-btn primary compact" href="{{ route('messages.show', $contact->id) }}"><flux:icon.chat-bubble-left-right class="size-4"/> Open conversation</a>
                            @if ($incoming && auth()->user()->can('profile.own.update'))
                                <a class="em-btn" href="{{ route('candidate.endorsements.index', ['contact' => $contact->id]) }}"><flux:icon.hand-thumb-up class="size-4"/> Request endorsement</a>
                            @endif
                        @else
                            <p class="text-sm">Messaging is paused while this connection is unavailable.</p>
                        @endif
                    @endif
                </div>
            </div>
            @if ($latest)
                @can('profile.own.update')
                    <footer class="contact-row">
                        @foreach ([
                            ['accept','Accept','check','Open a private conversation with this employer? Your account email stays private.', $pending && $active && $profile?->accepts_contact],
                            ['decline','Decline','x-mark','Let the employer know you declined? They cannot send another request for '.config('recruiting.cooldown_days').' days.', $pending],
                            ['block','Block employer','no-symbol','End conversations, remove endorsements and shared references and stop requests from this account across all its companies? We won’t notify the employer. This does not hide a public profile.', $contact->status !== 'blocked'],
                            ['unblock','Unblock employer','shield-check','Allow future requests after the cooldown? Previous requests stay closed.', $contact->status === 'blocked'],
                        ] as [$action,$label,$icon,$confirm,$show])
                            @continue(!$show)
                            <form method="POST" action="{{ route('candidate.contacts.respond',$contact->id) }}" data-confirm="{{ $confirm }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="action" value="{{ $action }}">
                                <button @class(['em-btn','primary'=>$action==='accept','danger'=>$action==='block'])><flux:icon :icon="$icon" class="size-4"/>{{ $label }}</button>
                            </form>
                        @endforeach
                    </footer>
                @endcan
            @endif
        </article>
    @empty
        <div class="em-card em-empty">
            <flux:icon.inbox class="size-7"/>
            <h2>{{ request('request') ? 'Request unavailable' : 'No requests here yet' }}</h2>
            @if (request('request') || $status)
                <a class="em-link" href="{{ route($route) }}">View all requests →</a>
            @elseif (!$incoming)
                <p>Choose Contact on an eligible profile or saved candidate to send an introduction.</p>
            @elseif ($profile?->accepts_contact)
                <p>When an employer reaches out, you can accept, decline or block the request here.</p>
            @endif
        </div>
    @endforelse
    {{ $requests->links() }}
</x-employer.layout>

<div class="basis-full min-w-0 rounded-xl bg-[var(--subtle)] p-4 text-sm wrap-anywhere">
    @if ($identity)
        <div class="em-row justify-between">
            <strong>{{ $identity->name }} · {{ $identity->title }}</strong>
            <span class="em-badge {{ $identity->approved_at ? 'active' : 'pending' }}">{{ $identity->approved_at ? 'Authorized' : 'Awaiting owner approval' }}</span>
        </div>
        @if ($identity->intro)<p class="mt-2">{{ $identity->intro }}</p>@endif
        @if ($identity->approved_at)
            <p class="mt-2">Authorized {{ $identity->approved_at->format('M j, Y') }} · {{ $business->currentVerification ? 'Verified affiliation' : 'Business verification inactive' }}</p>
        @else
            <p class="mt-2">Candidates cannot see this profile until the owner approves it.</p>
        @endif
        <div class="em-row mt-3">
            @if ($mode === 'review' && !$identity->approved_at)
                <form method="post" action="{{ route('employer.teams.profiles.approve', $identity) }}"
                      data-confirm="Authorize {{ $identity->name }} to represent {{ $business->name }} with this profile? This grants no additional access to candidate information.">
                    @csrf @method('PATCH')
                    <button class="em-btn primary compact"><flux:icon.check class="size-4"/> Approve profile</button>
                </form>
            @endif
            <form method="post" action="{{ route('employer.teams.profiles.remove', $identity) }}"
                  data-confirm="Remove this profile from {{ $business->name }} and all linked outreach? Team access stays the same. A replacement requires fresh authorization.">
                @csrf @method('DELETE')
                <button class="em-btn compact {{ $mode === 'review' ? 'danger' : '' }}">
                    {{ $mode === 'review' ? ($identity->approved_at ? 'Revoke authorization' : 'Decline profile') : ($identity->approved_at ? 'Remove profile' : 'Withdraw profile') }}
                </button>
            </form>
        </div>
    @else
        <details @if ((int) old('profile_company') === $business->id) open @endif>
            <summary class="em-link cursor-pointer">{{ $mode === 'owner' ? 'Add my sender profile' : 'Create recruiter profile' }}</summary>
            <form class="em-fields mt-4" method="post" action="{{ route('employer.teams.profiles.store', $business) }}"
                  data-confirm="{{ $mode === 'owner' ? 'Show your profile on current and future outreach for' : 'Send this profile for owner approval at' }} {{ $business->name }}?">
                @csrf
                <input type="hidden" name="profile_company" value="{{ $business->id }}">
                <p><strong>{{ auth()->user()->name }}</strong> · {{ $business->name }}</p>
                <p>{{ $mode === 'owner' ? 'Candidates will see your name and profile as the sender on existing and new messages and invitations.' : 'Once approved, you can be listed as a recruiting contact and identified as an interviewer. Private messages stay with the owner.' }}</p>
                <label>Job title
                    <input name="title" required maxlength="80" placeholder="Service department manager" value="{{ (int) old('profile_company') === $business->id ? old('title') : '' }}">
                </label>
                <label>Introduction (optional)
                    <textarea name="intro" rows="3" maxlength="300" placeholder="Tell candidates about your role and the positions you recruit for.">{{ (int) old('profile_company') === $business->id ? old('intro') : '' }}</textarea>
                </label>
                <small>Leave out links and personal contact details. To make changes later, remove the profile and submit a new one.</small>
                <label class="em-check"><input type="checkbox" name="consent" value="1" required> I agree to share this profile with candidates for {{ $business->name }}.</label>
                <div><button class="em-btn primary compact">{{ $mode === 'owner' ? 'Publish sender profile' : 'Submit for approval' }}</button></div>
            </form>
        </details>
    @endif
</div>

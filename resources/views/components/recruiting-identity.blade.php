@props(['company', 'sender', 'recruiter' => null, 'context' => 'outreach'])
@php
    $owner = $company?->ownerIdentity;
    $contact = $recruiter?->employer_id === $company?->id && $recruiter?->hiring_member_id ? $recruiter : null;
    $verified = ($owner || $contact) && $company?->currentVerification;
@endphp
@if ($company && $company->user_id === $sender && $company->status === \App\Enums\EmployerStatus::Active && ($owner || $contact))
    <details class="my-2 min-w-0 text-sm wrap-anywhere">
        <summary class="cursor-pointer font-semibold">
            <span class="em-link">{{ $owner ? $owner->name.' · Company owner' : 'Company owner' }}</span>
            @if ($contact)
                <span class="block">{{ $context === 'interview' ? 'Interviewer' : 'Recruiting contact' }} · {{ $contact->name }}</span>
            @endif
            <span class="em-badge {{ $verified ? 'active' : 'draft' }}">{{ $verified ? 'Verified affiliation' : 'Company authorized' }}</span>
        </summary>
        <div class="mt-2 grid gap-2 rounded-xl bg-[var(--subtle)] p-3">
            @foreach (array_filter([$owner, $contact]) as $identity)
                <div>
                    <strong>{{ $identity->name }} · {{ $identity->title }}</strong>
                    @if ($identity->intro)<p>{{ $identity->intro }}</p>@endif
                </div>
            @endforeach
            @if ($verified)
                <p>{{ $company->name }} authorized this profile and has current business verification. This does not verify personal credentials.</p>
            @else
                <p>{{ $company->name }} authorized this profile. Business verification is not current.</p>
            @endif
            @if ($contact && $context !== 'interview')
                <p>The owner sent this {{ $context === 'invitation' ? 'invitation' : 'introduction' }}. The recruiting contact cannot read your private messages.</p>
            @endif
        </div>
    </details>
@endif

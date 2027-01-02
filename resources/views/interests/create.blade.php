<x-employer.layout title="Express interest">
    <div class="em-editor">
        <a class="em-link" href="{{ $job?->publicUrl() ?? $company->publicUrl() }}">← Back to {{ $job ? 'listing' : 'career page' }}</a>
        <div class="em-heading">
            <div class="em-row">
                <x-employer.logo :company="$company"/>
                <div class="min-w-0 wrap-anywhere">
                    <h1>Express interest</h1>
                    <p>{{ $company->name }} · {{ $job?->title ?? 'Future opportunities' }}</p>
                </div>
            </div>
        </div>
        <form class="em-card em-fields" method="post" action="{{ route('candidate.interests.store', ['slug' => $company->profile_slug, 'listing' => $job?->id]) }}">
            @csrf
            <input type="hidden" name="recipient" value="{{ $recipient }}">
            <div>
                <h2>Introduce yourself</h2>
                <p>This sends a private introduction. It won’t submit an application or attach your résumé. If you later use Quick Apply for this opening or an invitation, your application may count in the company’s engagement totals.</p>
            </div>
            <label>What interests you about {{ $job ? 'this role' : 'this company' }}?
                <textarea name="interest_body" rows="4" required maxlength="700" placeholder="Mention your experience and what you’d like to do next."></textarea>
            </label>
            <p class="text-sm">Up to 700 characters. Leave out contact information, links and sensitive details.</p>
            @if ($profile)
                <fieldset class="grid gap-3">
                    <legend class="mb-3 font-bold">What would you like to share?</legend>
                    <label class="em-check"><input type="radio" name="sharing" value="intro" checked> Name and introduction only</label>
                    <label class="em-check"><input type="radio" name="sharing" value="profile"> Include a link to my professional profile</label>
                    @if ($portfolio)
                        <label class="em-check"><input type="radio" name="sharing" value="portfolio"> Include my profile and highlight my portfolio</label>
                    @endif
                    <p class="text-sm">Your profile includes projects visible to approved employers. Your privacy settings stay the same. @if ($profile->discoverable)Sharing your searchable profile lets the employer add it to their hiring pipeline.@endif</p>
                </fieldset>
            @else
                <input type="hidden" name="sharing" value="intro">
            @endif
            @if ($community)
                <label class="em-check"><input type="checkbox" name="community" value="1"> Join {{ $company->name }}’s talent community for hiring event invitations (optional)</label>
            @endif
            <label class="em-check"><input type="checkbox" name="consent" value="1" required>
                Send my name ({{ auth()->user()->name }}) and introduction to the owner of {{ $company->name }}. They may invite me to apply for {{ $job ? 'this opening' : 'one of their openings' }}.
            </label>
            <div class="em-row">
                <button class="em-btn primary"><flux:icon.paper-airplane class="size-4"/> Send introduction</button>
                <a class="em-link" href="{{ route('candidate.interests.index') }}">My interests</a>
            </div>
        </form>
    </div>
</x-employer.layout>

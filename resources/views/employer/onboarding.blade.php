@php
    $company = $setup->company;
    $job = $setup->job;
    $suspended = $company?->status === \App\Enums\EmployerStatus::Suspended;
    $review = $setup->step === 4 || $suspended || $company?->status === \App\Enums\EmployerStatus::Rejected || $job?->status === \App\Enums\ListingStatus::Rejected;
@endphp
<section class="em-card setup-card" aria-labelledby="setup-title">
    <div class="setup-top">
        <span class="em-kicker">First listing · Step {{ $setup->step }} of 4</span>
        <div class="em-row">
            <x-employer.setup-help :review="$review"/>
            <x-portal.welcome-tour employer/>
        </div>
    </div>
    <x-employer.setup-progress :step="$setup->step"/>
    <div class="setup-next">
        <span class="quality-ring" style="--completion: {{ ($setup->step - 1) * 25 }}%">
            <strong>{{ ($setup->step - 1) * 25 }}%</strong>
        </span>
        <div>
            @if (! $company)
                <h2 id="setup-title">Post your first job</h2>
                <p>Start with your dealership or shop name. You can draft a job while we review your company.</p>
            @elseif ($suspended)
                <h2 id="setup-title">Company suspended</h2>
                <p>Review the decision for {{ $company->name }} before posting. You can dispute it from Companies.</p>
            @elseif ($setup->step === 1)
                <h2 id="setup-title">Update {{ $company->name }}</h2>
                <p>Check the reviewer’s feedback and resubmit your company for approval.</p>
            @elseif (! $job)
                <h2 id="setup-title">Create a job for {{ $company->name }}</h2>
                <p>Choose a role, location and application method. Your draft stays private.</p>
            @elseif ($setup->step === 2)
                <h2 id="setup-title">Revise {{ $job->title }}</h2>
                <p>Read the reviewer’s feedback, edit your draft and resubmit it for review.</p>
            @elseif ($setup->step === 3)
                <h2 id="setup-title">Review {{ $job->title }}</h2>
                <p>Your draft is private. Check the preview and how candidates will apply before submitting.</p>
            @else
                <h2 id="setup-title">{{ $job->title }} is in review</h2>
                <p>We’ll let you know when the job is approved or needs changes. No further action is needed right now.</p>
            @endif
            @if ($company?->status === \App\Enums\EmployerStatus::Pending)
                <p>{{ $setup->step === 4 ? 'Your company also needs approval before this job can go live.' : 'You can submit your job while we review your company.' }}</p>
            @endif
        </div>
        @if (! $company)
            <a class="em-btn primary" href="{{ route('employer.companies.create', ['posting' => 1]) }}">Set up company <flux:icon.arrow-right class="size-4"/></a>
        @elseif ($suspended)
            <a class="em-btn primary" href="{{ route('employer.companies.index') }}">Check company status</a>
        @elseif ($setup->step === 1)
            <a class="em-btn primary" href="{{ route('employer.companies.edit', $company) }}">Revise company</a>
        @elseif (! $job)
            <a class="em-btn primary" href="{{ route('employer.listings.create', ['company' => $company]) }}">Create free listing <flux:icon.arrow-right class="size-4"/></a>
        @else
            <a class="em-btn primary" href="{{ route('employer.listings.show', $job) }}">{{ match ($setup->step) { 2 => 'Review feedback', 3 => 'Preview draft', default => 'View submission' } }} <flux:icon.arrow-right class="size-4"/></a>
        @endif
    </div>
    <div class="setup-foot">
        <flux:icon.check-circle class="size-5"/> Free for {{ \App\Models\JobListing::termDays() }} days from publication. No payment required.
    </div>
</section>
@if ($job && auth()->user()->can('update', $job))
    <x-employer.quality id="listing-checklist" :quality="\App\Support\EmployerQuality::listing($job)" :title="$job->title.' · Listing checklist'"
        :edit="route('employer.listings.edit', $job)"/>
@endif
@if ($company?->acceptsListings())
    <x-employer.quality :quality="\App\Support\EmployerQuality::company($company)" :title="$company->name.' · Profile checklist'"
        :edit="route('employer.companies.edit', $company)"/>
@endif

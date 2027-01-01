@php($inviteTargets = \App\Models\JobInvitation::targets(auth()->user(), $profiles->modelKeys(), $job))
@php($company = $tools->company)
<x-employer.layout title="Suggested candidates">
    <div class="em-heading">
        <div>
            <h1>Suggested candidates</h1>
            <p>Discover people open to contact who share relevant experience, interests or credentials.</p>
        </div>
        <a class="em-btn" href="{{ route('employer.search.index', ['company' => $company->id]) }}"><flux:icon.magnifying-glass class="size-4"/> Candidate search</a>
    </div>
    <div class="mb-5">
        @include('employer.search.company', ['action' => route('employer.search.recommendations'), 'keep' => []])
    </div>
    @if ($job)
        <form class="em-card em-fields mb-5" method="get">
            <input type="hidden" name="company" value="{{ $company->id }}">
            <label class="min-w-0 flex-1">Active job listing
                <select name="job" class="mt-2 w-full">
                    @foreach ($jobs as $option)
                        <option value="{{ $option->id }}" @selected($option->is($job))>{{ $option->title }} · {{ $option->city ? $option->city.', '.$option->state_code : 'Remote' }} · #{{ $option->id }}</option>
                    @endforeach
                </select>
            </label>
            @include('employer.search.early', ['wide' => true])
            <div class="em-row">
                <button class="em-btn primary">Show suggestions</button>
                @if ($filters)
                    <a class="em-link" href="{{ route('employer.search.recommendations', ['company' => $company->id, 'job' => $job->id]) }}">Clear filters</a>
                @endif
            </div>
        </form>
        <section class="portal-section">
            <header class="portal-section-title"><h2>{{ $job->title }} <span class="shortlist-count">{{ $profiles->count() }}</span></h2></header>
            <p class="px-5 py-4 text-sm">Up to {{ \App\Services\CandidateRecommendations::LIMIT }} suggestions, strongest matches first. Check requirements with each candidate. A match can be based on self-reported details.</p>
            @forelse ($profiles as $profile)
                @include('employer.search.profile', ['bulk' => false, 'suggestedJob' => $job])
            @empty
                <div class="em-empty">
                    <h2>No suggestions yet</h2>
                    <p>Check back as more candidates join. Adding specialties and certifications to your listing can help.</p>
                </div>
            @endforelse
        </section>
        <template id="board-toast"><x-portal-toast><span data-toast-text></span></x-portal-toast></template>
        <template id="board-error-toast"><x-portal-toast error><span data-toast-text></span></x-portal-toast></template>
        @include('contacts.composer')
    @else
        <section class="em-card em-empty"><h2>No active listings</h2><p>Suggestions appear when a job goes live for {{ $company->name }}.</p></section>
    @endif
</x-employer.layout>

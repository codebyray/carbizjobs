<x-employer.layout title="Plan and usage">
    <div class="em-heading">
        <div>
            <h1>Plan and usage</h1>
            <p>Review your company’s recruiting activity and compare plans.</p>
        </div>
        @if ($companies->count() > 1)
            <form method="get" action="{{ route('employer.plan') }}" class="em-row">
                <select name="company" aria-label="Company">
                    @foreach ($companies as $option)
                        <option value="{{ $option->id }}" @selected($option->is($company))>{{ $option->name }}</option>
                    @endforeach
                </select>
                <button class="em-btn primary">View usage</button>
            </form>
        @endif
    </div>
    @if ($company)
        @if ($quote)
            @include('employer.change-review')
        @endif
        @include('plans.usage')
        @if ($company->status === \App\Enums\EmployerStatus::Active)
            <nav class="em-row mb-5" aria-label="Recruiting tools">
                @if ($access->allows('advanced_search') && \App\Models\PlatformSetting::option('candidate_directory'))
                    <a class="em-btn compact" href="{{ route('employer.search.index', ['company' => $company->id]) }}"><flux:icon.magnifying-glass class="size-4"/> Candidate search</a>
                @endif
                @if ($access->allows('career_media') && auth()->user()->can('company.own.update'))
                    <a class="em-btn compact" href="{{ route('employer.companies.careers', $company) }}"><flux:icon.photo class="size-4"/> Career page</a>
                @endif
                @if ($access->allows('bulk_actions'))
                    <a class="em-btn compact" href="{{ route('employer.shortlists.index', ['company' => $company->id]) }}"><flux:icon.bookmark-square class="size-4"/> Manage shortlists</a>
                @endif
                @if ($access->allows('advanced_analytics') && auth()->user()->can(['jobs.own.view','applications.own.view']))
                    <a class="em-btn compact" href="{{ route('employer.analytics.recruiting', ['company' => $company->id]) }}"><flux:icon.chart-bar class="size-4"/> Recruiting analytics</a>
                @endif
            </nav>
        @endif
        @include('employer.billing')
    @else
        <div class="em-card plan-row">
            <p class="grow">You’ll see your usage here once you own a company.</p>
            <a class="em-btn primary" href="{{ route('employer.companies.index') }}">Manage companies</a>
        </div>
    @endif
    @include('plans.catalog', ['admin' => false])
</x-employer.layout>

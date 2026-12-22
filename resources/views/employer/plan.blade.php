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
        @include('plans.usage')
        @include('employer.billing')
    @else
        <div class="em-card plan-row">
            <p class="grow">You’ll see your usage here once you own a company.</p>
            <a class="em-btn primary" href="{{ route('employer.companies.index') }}">Manage companies</a>
        </div>
    @endif
    @include('plans.catalog', ['admin' => false])
</x-employer.layout>

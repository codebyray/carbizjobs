<x-employer.layout title="Admin dashboard">
    <div class="em-heading">
        <div>
            <div class="em-kicker">Admin dashboard</div>
            <h1>Review queue</h1>
            <p>Review the company first, then publish each job individually.</p>
        </div>
        @isset($jobs)
            <a class="em-btn primary" href="{{ route('admin.listings.index') }}">All jobs <flux:icon.arrow-right class="size-4"/></a>
        @endisset
    </div>
    @if ($reportCount ?? 0)
        <div class="message">
            <a class="em-link" href="{{ route('admin.reports.index') }}">Review {{ $reportCount }} {{ Str::plural('job report',$reportCount) }} →</a>
        </div>
    @endif
    @if ($paymentsToReview ?? 0)
        <div class="message">
            <a class="em-link" href="{{ route('admin.orders.index', ['review' => 1]) }}">
                Review {{ $paymentsToReview }} {{ Str::plural('payment', $paymentsToReview) }} without placement →
            </a>
        </div>
    @endif
    @isset($companies)
        <div class="em-stats">
            <div><span>Companies to review</span><strong>{{ $companyCount }}</strong></div>
            @isset($jobs)
                <div><span>Jobs to review</span><strong>{{ $jobCount }}</strong></div>
                <div><span>Live jobs</span><strong>{{ $liveCount }}</strong></div>
            @endisset
            <div><span>Active companies</span><strong>{{ $activeCount }}</strong></div>
        </div>
        <div class="em-heading">
            <h2>Company approvals</h2>
            <a class="em-link" href="{{ route('admin.companies.index') }}">All companies →</a>
        </div>
        <x-admin.companies :companies="$companies" empty="No companies awaiting review."/>
        @if ($companyCount > $companies->count())
            <a class="em-link" href="{{ route('admin.companies.index', ['status' => 'pending']) }}">View all {{ $companyCount }} pending companies</a>
        @endif
    @else
        <p>Your account doesn’t have company review access.</p>
    @endisset
    @isset($jobs)
        <div class="em-heading">
            <h2>Job submissions</h2>
            <a class="em-link" href="{{ route('admin.listings.index', ['status' => 'pending']) }}">All pending jobs →</a>
        </div>
        <x-admin.listings :jobs="$jobs" empty="No jobs awaiting review."/>
    @endisset
</x-employer.layout>

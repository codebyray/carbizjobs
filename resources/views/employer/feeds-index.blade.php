@php
    $title = $admin ? 'Employer feeds' : 'Job feeds';
    $example = ['id' => 'service-12', 'title' => 'Service Advisor', 'industry' => 'automotive', 'country' => 'US', 'category' => 'service-advisor',
        'employment_type' => 'full-time', 'workplace' => 'onsite', 'city' => 'Denver', 'state' => 'CO', 'zip' => '80202',
        'experience_years' => 2, 'vehicle_brands' => 'Ford|Lincoln', 'work_schedule' => 'day', 'paid_training' => 'yes',
        'url' => 'https://careers.example.com/jobs/12', 'published_at' => now()->subDay()->toIso8601String(), 'expires_at' => now()->addWeeks(3)->toIso8601String()];
    $xml = collect($example)->map(fn ($value, $key) => "    <$key>$value</$key>")->implode("\n");
@endphp
<x-employer.layout :title="$title">
    <div class="em-heading">
        <div>
            <h1>{{ $title }}</h1>
            <p>{{ $admin ? 'Review company sources and monitor imports. Pending requests appear first.' : 'Keep your openings in sync with your careers site or applicant tracking system.' }}</p>
        </div>
        @if ($admin)
            <a href="{{ route('admin.feeds.index') }}" class="em-btn">Partner feeds <flux:icon.arrow-right class="size-4"/></a>
        @else
            <a href="{{ route('employer.imports.index') }}" class="em-btn"><flux:icon.arrow-up-tray class="size-4"/> Import CSV instead</a>
        @endif
    </div>
    <div class="portal-columns">
        <div class="min-w-0">
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.rss class="size-5"/> Company feeds</h2>
                    <span class="em-badge draft">{{ $feeds->total() }}</span>
                </header>
                @forelse ($feeds as $entry)
                    <a href="{{ route($admin ? 'admin.employer-feeds.show' : 'employer.feeds.show', $entry) }}" class="listing-line flex-wrap">
                        <div class="em-main wrap-anywhere">
                            <strong>{{ $entry->employer->name }}</strong>
                            <p>{{ strtoupper($entry->format) }} · {{ parse_url($entry->url, PHP_URL_HOST) }}</p>
                            <small>{{ $entry->last_success_at ? 'Last synced '.$entry->last_success_at->diffForHumans() : 'No successful imports yet' }}</small>
                        </div>
                        <div class="grid justify-items-end gap-1">
                            <span class="em-badge {{ $entry->status }}">{{ ucfirst($entry->status) }}</span>
                            @if ($entry->failing_since)<span class="em-badge rejected">Sync failed</span>@endif
                        </div>
                        <flux:icon.chevron-right class="size-4"/>
                    </a>
                @empty
                    <div class="em-empty">
                        <flux:icon.rss class="size-8"/>
                        <h2>No feeds yet</h2>
                        <p>{{ $admin ? 'New employer requests will appear here.' : 'Connect one XML or JSON feed per approved company.' }}</p>
                    </div>
                @endforelse
                @if ($feeds->hasPages())<div class="p-5">{{ $feeds->links() }}</div>@endif
            </section>
            @unless ($admin)
                <section class="portal-section">
                    <header class="portal-section-title"><h2><flux:icon.document-text class="size-5"/> Feed requirements</h2></header>
                    <div class="grid min-w-0 gap-3 p-5 text-sm">
                        <p>Send a complete file of up to {{ \App\Services\Feeds\EmployerSnapshot::LIMIT }} US automotive jobs every six hours. Keep each job ID stable and unique, including separate locations.</p>
                        <p>New and changed jobs follow the usual review rules. Omitting a job or marking it closed removes it from the board. An empty complete file closes all jobs from that feed.</p>
                        @include('employer.listings.automotive-guide')
                        @foreach (['json', 'xml'] as $format)
                            <details class="min-w-0">
                                <summary class="em-link cursor-pointer">{{ strtoupper($format) }} example</summary>
                                <pre class="mt-3 overflow-auto rounded-lg bg-[var(--subtle)] p-4 text-xs">{{ $format === 'json' ? json_encode(['complete' => true, 'count' => 1, 'jobs' => [$example]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : "<jobs complete=\"true\" count=\"1\">\n  <job>\n$xml\n  </job>\n</jobs>" }}</pre>
                            </details>
                        @endforeach
                    </div>
                </section>
            @endunless
        </div>
        @unless ($admin)
            <section class="portal-section min-w-0">
                <header class="portal-section-title"><h2><flux:icon.plus class="size-5"/> Connect a feed</h2></header>
                @if ($companies->isNotEmpty())
                    <x-employer.feed-form :companies="$companies"/>
                @else
                    <div class="grid gap-3 p-5">
                        <p>Choose an existing feed to update its settings, or add another company and wait for approval.</p>
                        @can('company.own.view')<a class="em-btn" href="{{ route('employer.companies.index') }}">View companies</a>@endcan
                    </div>
                @endif
            </section>
        @endunless
    </div>
</x-employer.layout>

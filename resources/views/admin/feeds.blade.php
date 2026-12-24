<x-employer.layout title="Partner feeds">
    <div class="em-heading">
        <div>
            <h1>Partner feeds</h1>
            <p>Manage US automotive providers. Direct listings always take priority.</p>
        </div>
        <a class="em-btn" href="{{ route('jobs.index') }}#partner">View job board <flux:icon.arrow-up-right class="size-4"/></a>
    </div>
    <section class="em-stats" aria-label="Provider totals">
        <div>Enabled<strong>{{ $sources->where('is_enabled',true)->count() }} / {{ $names->count() }}</strong></div>
        <div>Visible jobs<strong>{{ number_format($sources->sum('visible_count')) }}</strong></div>
        <div>Clicks this month<strong>{{ number_format($usage->sum('clicks')) }}</strong></div>
        <div>Reported this month<strong>{{ $usage->whereNotNull('revenue_cents')->count() ? '$'.number_format($usage->sum('revenue_cents')/100,2) : '—' }}</strong></div>
    </section>
    @if (session('sample'))
        <section class="em-card em-fields">
            <h2>Preview matches</h2>
            @foreach (session('sample') as $row)
                <div><strong>{{ $row['title'] }}</strong><p>{{ $row['company_name'] }} · {{ $row['city'] ? $row['city'].', '.$row['state_code'] : 'Remote' }}</p></div>
            @endforeach
        </section>
    @endif
    <div class="portal-providers">
        @foreach ($names as $slug => $name)
            @php
                $source = $sources->get($slug);
                $enabled = $source->is_enabled;
                $live = $source->driver() === 'live';
                $api = $source->driver() === 'thejobsapi';
                $stats = $usage->get($slug);
                $limits = $source->policy()->values;
                $stale = $enabled && $source->last_synced_at?->lte(now()->subHours(\App\Models\JobSource::MAX_AGE_HOURS));
            @endphp
            <section class="em-card em-fields">
                <div class="em-row">
                    <div class="em-main">
                        <div class="em-kicker">{{ $live ? 'Live search' : ($api ? 'Incremental import' : 'Full snapshot') }} · Priority {{ $source->priority }}{{ $source->isAffiliate() ? " · Affiliate" : "" }}</div>
                        <h2>{{ $name }}</h2>
                    </div>
                    <span class="em-badge {{ !$source->ready() ? 'pending' : ($stale ? 'rejected' : ($enabled ? 'active' : 'archived')) }}">
                        {{ !$source->ready() ? 'API key needed' : ($stale ? 'Stale · hidden' : ($enabled ? 'Enabled' : 'Paused')) }}
                    </span>
                </div>
                @if (!$source->ready())
                    <p>Set <code>THEJOBSAPI_KEY</code> in the server environment to preview and enable this feed.</p>
                @elseif ($live)
                    <p>Search on request. No partner listings are stored.</p>
                @else
                    <div>
                        <strong>{{ $source->visible_count ?? 0 }} visible on the board</strong>
                        <p>Last successful sync · {{ $source->last_synced_at?->format('M j, Y · g:i A T') ?? 'Never' }}</p>
                    </div>
                @endif
                @if (!config("job-feeds.$slug.scheduled", true))
                    <p>Manual sync only. Automatic imports are off in this environment.</p>
                @endif
                @if ($api)
                    <div>
                        <div class="em-row justify-between">
                            <strong>Monthly record usage</strong>
                            <span>{{ number_format($stats?->records ?? 0) }} / {{ number_format($limits['monthly_records']) }}</span>
                        </div>
                        <progress aria-label="Local monthly record usage" class="mt-2 h-2 w-full accent-blue-600" value="{{ $stats?->records ?? 0 }}" max="{{ $limits['monthly_records'] }}"></progress>
                        <p>{{ number_format($stats?->requests ?? 0) }} / {{ number_format($limits['monthly_requests']) }} requests · Up to {{ $limits['batch_limit'] }} records per sync. Previews use up to 10 records.</p>
                        @if (isset($source->sync_state['to']))<p>More records are waiting. The next sync will resume this batch.</p>@endif
                    </div>
                @elseif ($slug === 'usajobs')
                    <p>Federal automotive mechanic openings open to the public in the 50 states and DC.</p>
                @else
                    <p>Enable only after the publisher approves your use of its jobs.</p>
                @endif
                <form data-confirm="{{ $name }}" class="em-row" method="POST" action="{{ route('admin.feeds.update', $slug) }}"
                    x-data="{ busy: false }" @submit="busy = true" :aria-busy="busy">
                    @csrf
                    @if ($source->ready() && !($enabled && $live))
                        <button class="em-btn primary" name="action" value="{{ $enabled ? 'sync' : 'enable' }}">{{ $live ? 'Enable search' : ($enabled ? 'Sync now' : 'Enable and sync') }}</button>
                        @unless ($live)<button class="em-btn" name="action" value="preview">Preview jobs</button>@endunless
                    @endif
                    <a class="em-btn" href="{{ route('admin.feeds.show',$slug) }}">Manage provider <flux:icon.arrow-right class="size-4"/></a>
                    @if ($enabled)<button class="em-btn danger" name="action" value="pause">Pause feed</button>@endif
                    <span x-cloak x-show="busy" role="status">Updating…</span>
                </form>
            </section>
        @endforeach
    </div>
    <div class="message">Add approved JSON, XML or live feeds in the server configuration. Credentials stay on the server.</div>
    <div class="em-heading">
        <div>
            <h2>Import history</h2>
            <p>Eligible counts include refreshed jobs and duplicates. Only one copy is shown on the board.</p>
        </div>
    </div>
    <div class="em-card em-list">
        @forelse ($runs as $run)
            <div class="listing-line">
                <div class="em-main">
                    <strong>{{ $run->source->name }}</strong>
                    <p>{{ $run->started_at->format('M j, Y · g:i A T') }}</p>
                    @if ($run->error)
                        <p class="mt-2">{{ $run->error }}</p>
                    @elseif ($run->finished_at)
                        <p>{{ $run->imported }} eligible · {{ $run->skipped }} skipped · {{ $run->removed }} withdrawn</p>
                    @endif
                </div>
                <span class="em-badge {{ match ($run->status) { 'completed' => 'active', 'failed' => 'rejected', default => 'pending' } }}">{{ ucfirst($run->status) }}</span>
            </div>
        @empty
            <p class="p-6">No imports have run yet.</p>
        @endforelse
    </div>
    {{ $runs->links() }}
    <p>Enabled automatic imports refresh every six hours when the Laravel scheduler is running. Listings are hidden after 36 hours without a successful sync.</p>
</x-employer.layout>

<x-employer.layout :title="$source->name">
    @php
        $slug = $source->slug;
        $api = $source->driver() === 'thejobsapi';
        $live = $source->driver() === 'live';
    @endphp
    <a class="em-link" href="{{ route('admin.feeds.index') }}">← Partner feeds</a>
    <div class="em-heading">
        <div><h1>{{ $source->name }}</h1>
            <p>{{ $live ? 'On-demand results with no job storage' : 'Import rules, reporting and listing controls' }}</p>
        </div>
        <span class="em-badge {{ $source->is_enabled ? 'active' : '' }}">{{ $source->is_enabled ? 'Enabled' : 'Paused' }}</span>
    </div>
    <x-portal.section-tabs aria-label="Provider settings">
        <a href="#settings">Settings</a><a href="#performance">Clicks &amp; revenue</a>
        @unless ($live)<a href="#inventory">Listings</a>@endunless
    </x-portal.section-tabs>
    <form data-confirm="{{ $source->name }}" class="em-card em-fields" action="{{ route('admin.feeds.settings',$slug) }}" method="POST" id="settings">
        @csrf @method('PUT')
        <h2>{{ $live ? 'Live search' : 'Import settings' }}</h2>
        <div class="em-pair">
            <label>Provider priority
                <input required type="number" name="priority" min="0" max="100" value="{{ old('priority',$source->priority) }}">
                <small>Higher values win when providers list the same job. Direct listings win every time.</small>
            </label>
            <label>{{ $live ? 'Results per search' : 'Record limit per sync' }}
                <input required type="number" name="batch_limit" min="1" max="{{ $live ? 25 : ($api ? 500 : 2500) }}" value="{{ old('batch_limit',$settings['batch_limit']) }}">
                <small>{{ $api ? 'New and modified records share this limit. Unfinished batches resume automatically.' : ($live ? 'Up to 25 per candidate request.' : 'A larger snapshot stops the import to protect existing jobs.') }}</small>
            </label>
        </div>
        @if ($api)
            <h2>API allowance</h2>
            <p>Local limits reset on the first of each month in UTC. Include previews when planning usage.</p>
            <div class="em-pair">
                @foreach (['monthly_records'=>'Monthly records','monthly_requests'=>'Monthly requests'] as $key=>$label)
                    <label>{{ $label }}<input type="number" required min="1" name="{{ $key }}" value="{{ old($key,$settings[$key]) }}">
                    <small>{{ number_format($key === 'monthly_records' ? ($usage?->records ?? 0) : ($usage?->requests ?? 0)) }} used locally</small></label>
                @endforeach
            </div>
            @if ($usage?->jobs_remaining !== null)
                <div class="message">Last API response · {{ number_format($usage->jobs_remaining) }} records and {{ number_format($usage->requests_remaining) }} requests remaining. {{ $usage->period_end ? 'Provider resets '.$usage->period_end->format('M j, Y H:i T') : '' }}</div>
            @endif
        @endif
        @unless ($live)
            <h2>Listing lifetime</h2>
            <div class="em-pair">
                <label>Maximum days from posting
                    <input type="number" min="1" max="{{ $api ? 30 : 365 }}" name="lifetime_days" @required($api) placeholder="Use publisher deadline" value="{{ old('lifetime_days',$settings['lifetime_days']) }}">
                    <small>An earlier publisher deadline always applies.</small>
                </label>
                <label>Delete inactive listings after (days)
                    <input type="number" min="1" max="365" name="retention_days" placeholder="Keep history" value="{{ old('retention_days',$settings['retention_days']) }}">
                    <small>Optional. Daily cleanup permanently deletes expired or withdrawn jobs and related saves and click detail. Monthly totals remain.</small>
                </label>
            </div>
        @endunless
        <div>
            <h2>Automotive filters</h2>
            <p>Enter one phrase per line. Exclusions take priority. Tightening filters withdraws existing matches immediately.</p>
        </div>
        <div class="em-pair">
            <label>Include any title phrase
                <textarea rows="6" name="include" @required($api) placeholder="All eligible titles">{{ old('include',$settings['include']) }}</textarea>
                @if ($api)<small>Required. Narrow phrases conserve credits. Changing these restarts the last 24 hours on the next import.</small>@endif
            </label>
            <label>Exclude these title phrases
                <textarea rows="6" name="exclude" placeholder="Aircraft mechanic">{{ old('exclude',$settings['exclude']) }}</textarea>
            </label>
        </div>
        <div class="em-pair">
            <label>Exclude employers
                <textarea rows="4" name="employers" placeholder="Example Motors">{{ old('employers',$settings['employers']) }}</textarea>
            </label>
            <label>Category overrides
                <textarea rows="4" name="mapping" placeholder="Service writer = service-advisor">{{ old('mapping',$settings['mapping']) }}</textarea>
                <small>First matching title phrase wins on import. Use phrase = category slug.</small>
            </label>
        </div>
        <details>
            <summary class="cursor-pointer font-semibold">Available category slugs</summary>
            <div class="em-pair mt-3">@foreach ($categories as $key=>$label)<small>{{ $label }} · <code>{{ $key }}</code></small>@endforeach</div>
        </details>
        <button class="em-btn primary">Save settings</button>
    </form>
    <section id="performance" class="em-card em-fields">
        <h2>Clicks &amp; revenue</h2>
        <p>Monthly outbound clicks can include repeat visits. Record actual US dollar earnings from partner statements separately.</p>
        @forelse ($months as $month)
            <div class="em-row"><strong class="em-main">{{ substr($month->month,0,7) }}</strong><span>{{ number_format($month->clicks) }} clicks</span>
                <strong>{{ $month->revenue_cents !== null ? '$'.number_format($month->revenue_cents/100,2) : 'Unreported' }}</strong>
            </div>
        @empty
            <p>No provider activity yet.</p>
        @endforelse
        @can('subscriptions.manage')
            <form data-confirm="{{ $source->name }}" method="POST" action="{{ route('admin.feeds.revenue',$slug) }}" class="em-row">
                @csrf @method('PUT')
                <label>Statement month<input required type="month" name="month" value="{{ now('UTC')->format('Y-m') }}" max="{{ now('UTC')->format('Y-m') }}"></label>
                <label>Monthly total (USD)<input required type="number" min="0" step="0.01" name="revenue" placeholder="0.00"></label>
                <button class="em-btn">Set monthly total</button>
            </form>
        @endcan
    </section>
    @unless ($live)
        <section id="inventory">
            <div class="em-heading"><h2>Imported listings ({{ number_format($jobs->total()) }})</h2></div>
            <form class="em-fields em-card" method="GET" action="{{ route('admin.feeds.show',$slug) }}#inventory">
                <div class="em-row">
                    <label class="em-main">Title or employer<input name="search" type="search" value="{{ $query }}" maxlength="100"></label>
                    <label class="em-check"><input type="checkbox" name="hidden" value="1" @checked(request()->boolean('hidden'))> Hidden only</label>
                    <button class="em-btn">Filter</button>
                </div>
            </form>
            <div class="em-card em-list">
                @forelse ($jobs as $job)
                    <div class="listing-line">
                        <div class="em-main">
                            <strong>{{ $job->title }}</strong><p>{{ $job->company_name }} · {{ $job->city ? $job->city.', '.$job->state_code : 'Remote' }}</p>
                            <small>{{ $job->category->name }} · {{ $job->clicks_count }} clicks · <a class="em-link" href="{{ $job->source_url }}" target="_blank" rel="noopener noreferrer">Original posting ↗</a></small>
                        </div>
                        <span class="em-badge">{{ $job->hidden_at ? 'Hidden' : ($job->withdrawn_at ? 'Withdrawn' : ($job->expires_at->isPast() ? 'Expired' : 'Imported')) }}</span>
                        <form data-confirm="{{ $job->title }} · {{ $job->company_name }}" method="POST" action="{{ route('admin.feeds.visibility',[$slug,$job->id]) }}">
                            @csrf @method('PUT')
                            <button class="em-btn" name="hidden" value="{{ $job->hidden_at ? 0 : 1 }}">{{ $job->hidden_at ? 'Restore' : 'Hide' }}</button>
                        </form>
                    </div>
                @empty
                    <div class="em-empty"><p>No imported listings match.</p></div>
                @endforelse
            </div>
            {{ $jobs->fragment('inventory')->links() }}
        </section>
    @endunless
</x-employer.layout>

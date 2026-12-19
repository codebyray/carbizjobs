<x-employer.layout title="Partner feeds">
    <div class="em-heading">
        <div>
            <div class="em-kicker">Admin dashboard</div>
            <h1>Partner feeds</h1>
            <p>Only US automotive openings appear below direct listings. A matching direct job takes priority.</p>
        </div>
        <a class="em-btn" href="{{ route('jobs.index') }}#partner">View job board <flux:icon.arrow-up-right class="size-4"/></a>
    </div>

    @foreach ($names as $slug => $name)
        @php
            $source = $sources->get($slug);
            $enabled = $source?->is_enabled;
            $stale = $enabled && $source->last_synced_at?->lte(now()->subHours(\App\Models\JobSource::MAX_AGE_HOURS));
        @endphp
        <section class="em-card em-fields">
            <div class="em-row">
                <h2>{{ $name }}</h2>
                <span class="em-badge {{ $stale ? 'rejected' : ($enabled ? 'active' : 'archived') }}">
                    {{ $stale ? 'Stale · hidden' : ($enabled ? 'Enabled' : 'Paused') }}
                </span>
            </div>
            <div>
                <strong>{{ $source?->visible_count ?? 0 }} visible on the board</strong>
                <p>Last successful sync · {{ $source?->last_synced_at?->format('M j, Y · g:i A T') ?? 'Never' }}</p>
            </div>
            @if ($slug === 'usajobs')
                <p>Federal automotive mechanic openings in the 50 states and DC. Only announcements open to the public are included.</p>
            @else
                <p>Enable only if this partner has approved your use of its job listings.</p>
            @endif
            <form class="em-row" method="POST" action="{{ route('admin.feeds.update', $slug) }}"
                x-data="{ busy: false }" @submit="busy = true" :aria-busy="busy">
                @csrf
                <button class="em-btn primary" name="action" value="{{ $enabled ? 'sync' : 'enable' }}">{{ $enabled ? 'Sync now' : 'Enable and sync' }}</button>
                <button class="em-btn" name="action" value="preview">Preview counts</button>
                @if ($enabled)
                    <button class="em-btn danger" name="action" value="pause">Pause feed</button>
                @endif
                <span x-cloak x-show="busy" role="status">Updating…</span>
            </form>
        </section>
    @endforeach
    @if ($names->count() === 1 && $names->has('usajobs'))
        <div class="message">To add an approved dealership, configure its HTTPS feed and allowed job links in the server settings.</div>
    @endif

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
    <p>Enabled feeds refresh every six hours when the Laravel scheduler is running. Listings are hidden after 36 hours without a successful sync.</p>
</x-employer.layout>

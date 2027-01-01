@php($inviteTargets = \App\Models\JobInvitation::targets(auth()->user(), isset($entries) && $company->user_id === auth()->id() ? $entries->pluck('candidate_profile_id')->filter()->all() : []))
<x-employer.layout title="Talent pools">
    <div class="em-heading">
        <div>
            <h1>Talent pools</h1>
            <p>Organize prospects and previous applicants for future openings at your company.</p>
        </div>
        <div class="em-row">
            <a class="em-btn" href="{{ route('employer.teams.index') }}"><flux:icon.user-group class="size-4"/> Hiring teams</a>
            @if ($company && $edit)
                @include('employer.pools.name', ['current' => null])
            @endif
        </div>
    </div>
    @if (!$company)
        <section class="em-card em-empty">
            <flux:icon.building-office class="size-7"/>
            <h2>No active hiring teams</h2>
            <p>Talent pools are available when you own an approved company or accept a hiring team invitation.</p>
        </section>
    @else
        <div class="em-row mb-5 justify-between">
            <form class="em-row" method="get">
                @if ($companies->count() > 1)
                    <label for="pool-company">Company</label>
                    <select id="pool-company" name="company" onchange="this.form.requestSubmit()">
                        @foreach ($companies as $option)
                            <option value="{{ $option->id }}" @selected($option->is($company))>{{ $option->name }}</option>
                        @endforeach
                    </select>
                    <noscript><button class="em-btn">Switch</button></noscript>
                @else
                    <strong>{{ $company->name }}</strong>
                @endif
                <span class="plan-pill">{{ !$edit ? 'View only' : ($company->user_id === auth()->id() ? 'Owner' : 'Recruiter') }}</span>
            </form>
            @if ($edit)
                <div class="em-row">
                    <a class="em-btn compact" href="{{ route('employer.shortlists.index') }}"><flux:icon.bookmark class="size-4"/> My shortlists</a>
                    <a class="em-btn compact" href="{{ route('employer.applicants.index') }}"><flux:icon.inbox class="size-4"/> Applicants</a>
                    @if ($company->user_id === auth()->id() && \App\Models\PlatformSetting::option('candidate_directory'))
                        <a class="em-btn compact primary" href="{{ route('employer.search.index', ['company' => $company->id]) }}"><flux:icon.magnifying-glass class="size-4"/> Candidate search</a>
                    @endif
                </div>
            @endif
        </div>
        @if (!$pool)
            <section class="em-card em-empty">
                <flux:icon.folder-open class="size-7"/>
                <h2>No talent pools yet</h2>
                <p>{{ $edit ? 'Create a pool for a role or location, then choose Add to pool on a candidate or application.' : 'Your team’s pools will appear here.' }}</p>
            </section>
        @else
            @php($selection = ['company' => $company->id, 'pool' => $pool->id])
            <div class="shortlist-layout">
                <aside class="portal-section">
                    <header class="portal-section-title"><h2><flux:icon.folder-open class="size-5"/> Company pools</h2></header>
                    <nav class="shortlist-nav" aria-label="Company talent pools">
                        <select aria-label="Choose a talent pool" @change="window.location.assign($el.value)" x-data>
                            @foreach ($pools as $option)
                                <option value="{{ route('employer.pools.index', ['company' => $company->id, 'pool' => $option->id]) }}" @selected($option->is($pool))>{{ $option->name }} ({{ $counts[$option->id] ?? 0 }})</option>
                            @endforeach
                        </select>
                        @foreach ($pools as $option)
                            <a href="{{ route('employer.pools.index', ['company' => $company->id, 'pool' => $option->id]) }}" @if ($option->is($pool)) aria-current="page" @endif>
                                <flux:icon.folder class="size-4 shrink-0"/>{{ $option->name }}<span>{{ $counts[$option->id] ?? 0 }}</span>
                            </a>
                        @endforeach
                    </nav>
                </aside>
                <div class="min-w-0">
                    <section class="portal-section">
                        <header class="portal-section-title flex-wrap">
                            <h2 class="wrap-anywhere">{{ $pool->name }} <span class="shortlist-count">{{ $entries->total() }}</span></h2>
                            @if ($edit && $company->user_id === auth()->id())
                                <div class="em-row">
                                    @include('employer.pools.name', ['current' => $pool])
                                    <form method="post" action="{{ route('employer.pools.destroy', [$company, $pool]) }}"
                                          data-confirm="Delete {{ $pool->name }} for the entire team, including all its tags and notes? Applications and private shortlists will stay intact.">
                                        @csrf @method('DELETE')
                                        <input type="hidden" name="revision" value="{{ $pool->revision }}">
                                        <button class="em-btn compact danger"><flux:icon.trash class="size-4"/> Delete pool</button>
                                    </form>
                                </div>
                            @endif
                        </header>
                        <form class="shortlist-search" action="{{ route('employer.pools.index') }}" method="get">
                            @foreach ($selection as $key => $value)
                                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                            @endforeach
                            <label>
                                <flux:icon.magnifying-glass class="size-4"/>
                                <input name="q" type="search" placeholder="Name or role" aria-label="Name or role" value="{{ $filters['q'] ?? '' }}" maxlength="100">
                            </label>
                            <select name="source" aria-label="Candidate source">
                                <option value="">All sources</option>
                                <option value="profile" @selected(($filters['source'] ?? '') === 'profile')>Prospects</option>
                                <option value="general" @selected(($filters['source'] ?? '') === 'general')>Talent community</option>
                                <option value="application" @selected(($filters['source'] ?? '') === 'application')>Applicants</option>
                            </select>
                            <input name="tag" type="search" placeholder="Tag" aria-label="Filter by tag" value="{{ $filters['tag'] ?? '' }}" maxlength="32">
                            <button class="em-btn primary">Filter</button>
                            <a class="em-link" href="{{ route('employer.pools.index', $selection) }}">Reset</a>
                        </form>
                        @forelse ($entries as $item)
                            @include('employer.pools.entry')
                        @empty
                            <div class="em-empty">
                                @if ($entries->total() || ($counts[$pool->id] ?? 0))
                                    <h2>No candidates on this page</h2>
                                    <a class="em-link" href="{{ route('employer.pools.index', $selection) }}">View all candidates →</a>
                                @else
                                    <h2>No candidates to show</h2>
                                    <p>{{ $edit ? 'Choose Add to pool from your shortlists, search results or applicants to start collecting candidates.' : 'Candidates you can access will appear here.' }}</p>
                                @endif
                            </div>
                        @endforelse
                    </section>
                    {{ $entries->links() }}
                    <p class="mt-4 text-sm">Prospects are shared with the hiring team. Quick Apply entries are visible only to members who can read the original application. Talent community entries are private to the owner.</p>
                </div>
            </div>
        @endif
    @endif
</x-employer.layout>

<x-employer.layout title="Campaigns">
    @php
        $periodFilters = $campaign ? ['campaign' => $campaign->id] : [];
        $destinations = \App\Models\CampaignLink::destinations();
        $display = fn ($value, $key) => $value === null ? '—' : ($key === 'rate' ? number_format($value, 1).'%' : number_format($value));
        $metrics = ['visits' => 'Visits', 'signups' => 'Signups', 'posts' => 'First posts', 'applications' => 'Quick Apply'];
        $manage = auth()->user()->can('settings.manage');
        $index = route('admin.analytics.campaigns', ['days' => $days]);
    @endphp
    <div class="analytics platform-analytics revenue subscription-report">
        @include('admin.analytics-header', ['heading' => 'Campaigns'])
        @if ($campaign)
            <div class="em-heading">
                <div class="min-w-0 [overflow-wrap:anywhere]">
                    <a class="em-link" href="{{ $index }}">← All campaigns</a>
                    <h2 class="mt-2 text-xl font-bold">{{ $campaign->name }}</h2>
                    <p>{{ $campaign->active ? 'Active' : 'Paused' }} · utm_campaign={{ $campaign->slug }}</p>
                </div>
                @if ($manage)
                    <form method="post" action="{{ route('admin.analytics.campaigns.update', $campaign) }}"
                        data-confirm="{{ $campaign->active ? 'Existing links will still open, but new visits will no longer count toward this campaign.' : 'New visits from these links will count toward this campaign again.' }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="days" value="{{ $days }}">
                        <input type="hidden" name="active" value="{{ (int) ! $campaign->active }}">
                        <button class="em-btn"><flux:icon :icon="$campaign->active ? 'pause' : 'play'" class="size-4" /> {{ $campaign->active ? 'Pause campaign' : 'Resume campaign' }}</button>
                    </form>
                @endif
            </div>
        @endif
        <dl class="analytics-metrics">
            @foreach (['visits' => $campaign ? 'Link visits' : 'All visits', 'signups' => 'Signups', 'rate' => 'Signup rate', 'conversions' => 'First actions'] as $key => $label)
                <div class="revenue-total {{ $key === 'conversions' ? 'revenue-net' : '' }}">
                    <dt><flux:icon :icon="['visits' => 'cursor-arrow-rays', 'signups' => 'users', 'rate' => 'chart-bar', 'conversions' => 'check-circle'][$key]" class="size-5"/> {{ $label }}</dt>
                    @foreach ([$totals, $previous] as $values)
                        @php($value = $display($key === 'conversions' ? $values['posts'] + $values['applications'] : $values[$key], $key))
                        <dd>@if ($loop->first)<strong>{{ $value }}</strong>@else<small>Prior {{ $value }}</small>@endif</dd>
                    @endforeach
                </div>
            @endforeach
        </dl>

        <div class="{{ $manage ? 'analytics-panels' : 'mb-5' }}">
            <section class="portal-section min-w-0">
                <header class="portal-section-title">
                    <h2><flux:icon.chart-bar class="size-5"/> {{ $campaign ? 'Campaign links' : 'Compare campaigns' }}</h2>
                </header>
                @if ($comparisons->isEmpty())
                    <p class="subscription-note">{{ $campaign ? 'No links yet. Give each channel or ad its own link.' : 'No campaigns yet. Create a campaign to start comparing traffic and signups.' }}</p>
                @else
                    @include('admin.campaign-table', ['rows' => $comparisons, 'column' => $campaign ? 'Link' : 'Campaign'])
                @endif
                <p class="subscription-note">
                    {{ $campaign ? 'This campaign' : 'All sources, including untagged traffic' }} · {{ number_format($totals['employers']) }} employer signups and {{ number_format($totals['candidates']) }} candidate signups.
                </p>
            </section>

            @if ($manage)
                <div class="grid min-w-0 gap-5">
                    @if ($campaign?->active)
                        <section class="portal-section">
                            <header class="portal-section-title"><h2><flux:icon.link class="size-5"/> Generate a UTM link</h2></header>
                            <form action="{{ route('admin.analytics.campaigns.link', $campaign) }}" method="post" class="em-fields">
                                @csrf
                                <input type="hidden" name="days" value="{{ $days }}">
                                <label>Landing page
                                    <select name="destination" required>
                                        @foreach ($destinations as $route => $label)
                                            <option value="{{ $route }}" @selected(old('destination') === $route)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <div class="em-pair">
                                    <label>Source<input name="source" required maxlength="50" placeholder="linkedin" value="{{ old('source') }}"></label>
                                    <label>Medium<input name="medium" required maxlength="50" placeholder="social" value="{{ old('medium') }}"></label>
                                </div>
                                <div class="em-pair">
                                    <label>Content (optional)<input name="content" maxlength="80" placeholder="video-a" value="{{ old('content') }}"></label>
                                    <label>Term (optional)<input name="term" maxlength="80" placeholder="technician" value="{{ old('term') }}"></label>
                                </div>
                                <small>Use lowercase letters, numbers, hyphens or underscores. Tags are public. Leave out personal details.</small>
                                <button class="em-btn primary">Generate link</button>
                            </form>
                        </section>
                    @endif
                    <section class="portal-section">
                        <header class="portal-section-title"><h2><flux:icon.megaphone class="size-5"/> {{ $campaign ? 'Rename campaign' : 'New campaign' }}</h2></header>
                        <form method="post" action="{{ $campaign ? route('admin.analytics.campaigns.update', $campaign) : route('admin.analytics.campaigns.store') }}" class="em-fields">
                            @csrf
                            <input type="hidden" name="days" value="{{ $days }}">
                            <label>Campaign name<input name="name" required maxlength="100" placeholder="Spring hiring" value="{{ old('name', $campaign?->name) }}"></label>
                            @if ($campaign)
                                @method('PATCH')
                                <small>Renaming keeps existing links and their tags intact.</small>
                            @else
                                <label>Campaign tag<input name="slug" required maxlength="80" placeholder="spring-hiring" value="{{ old('slug') }}">
                                    <small>Permanent public UTM tag. Use lowercase letters, numbers, hyphens or underscores.</small>
                                </label>
                            @endif
                            <button class="em-btn primary">{{ $campaign ? 'Save name' : 'Create campaign' }}</button>
                        </form>
                    </section>
                </div>
            @endif
        </div>
        @isset($spend)
            @include('admin.campaign-spend')
        @endisset
        <section class="portal-section">
            <header class="portal-section-title"><h2><flux:icon.globe-alt class="size-5"/> Traffic sources</h2>
                <a href="{{ route('admin.referrals.index') }}">Member referrals <flux:icon.arrow-right class="size-4"/></a>
            </header>
            @if ($sources->isEmpty())
                <p class="subscription-note">No visits recorded for this period.</p>
            @else
                @include('admin.campaign-table', ['rows' => $sources, 'column' => 'Source / medium'])
            @endif
            <p class="subscription-note">Visits count once per session, link or source and UTC day. Signups count toward the latest non-direct visit in the session for up to 30 days. Email invitations keep the original waitlist source within that window. Results follow the visit date.</p>
            <p class="subscription-note">First actions count each employer’s first published job and each candidate’s first Quick Apply submission through today. Recent visits have had less time to convert.</p>
        </section>
    </div>
</x-employer.layout>

@php
    use App\Services\RecruitingAnalytics as Analytics;
    $filters = ['company' => $company?->id, 'listing' => $listing?->id];
    $suggestions = route('employer.search.recommendations', ['company' => $company?->id, 'job' => $listing?->id]);
    $canSuggest = \App\Models\PlatformSetting::option('candidate_directory') && (!$listing || $listing->effectiveStatus() === \App\Enums\ListingStatus::Published);
@endphp
<x-employer.layout title="Sourcing analytics">
    <div class="analytics recruiting-report">
        <div class="em-heading">
            <div>
                <h1>Sourcing analytics</h1>
                @if ($company)
                    <p>{{ $company->name }} · {{ $start->format($start->year === $end->year ? 'M j' : 'M j, Y') }} – {{ $end->format('M j, Y') }} UTC</p>
                @endif
            </div>
            <nav class="analytics-period" aria-label="Reporting period">
                @foreach ([7,30,90,365] as $length)
                    <a href="{{ route('employer.analytics.sourcing', ['days' => $length] + $filters) }}" @if ($days === $length) aria-current="page" @endif>{{ $length === 365 ? '1 year' : $length.' days' }}</a>
                @endforeach
            </nav>
        </div>
        @include('employer.analytics-tabs')
        @if ($company)
            @include('employer.recruiting-filters', ['reportRoute' => 'employer.analytics.sourcing', 'singleCompany' => true])
        @endif
        @if (!$company)
            <section class="em-card em-empty">
                <flux:icon.building-office class="size-7"/>
                <h2>Company approval required</h2>
                <p>Only owners of approved companies can review private sourcing results.</p>
            </section>
        @elseif (!$report)
            <section class="em-card em-empty">
                <flux:icon.chart-bar class="size-7"/>
                <h2>Advanced analytics</h2>
                <p>Choose a company with advanced analytics to see which sources lead to applications and hires.</p>
                @if (auth()->user()->can(['subscription.own.view', 'company.own.view']))
                    <a class="em-btn primary" href="{{ route('employer.plan', ['company' => $company->id]) }}">Compare plans <flux:icon.arrow-right class="size-4"/></a>
                @endif
            </section>
        @elseif (!$report['engagement']['shown'] && !$report['channels'])
            <section class="em-card em-empty">
                <flux:icon.chart-bar class="size-7"/>
                <h2>No sourcing activity in this view</h2>
                <p>Try a longer period or a different job. Open suggested candidates for an active position to start tracking engagement.</p>
                @if ($canSuggest)
                    <a class="em-btn primary" href="{{ $suggestions }}"><flux:icon.sparkles class="size-4"/> Suggested candidates</a>
                @endif
            </section>
        @else
            @php
                $totals = $report['totals'];
                $activity = $report['engagement'];
                $sent = $totals['sent'];
            @endphp
            <div class="analytics-metrics recruiting-summary">
                @foreach ([
                    ['sparkles', 'blue', 'Suggestion engagement', Analytics::rate($activity['engaged'], $activity['shown']), $activity['engaged'].' of '.$activity['shown'].' suggestions'],
                    ['envelope', 'purple', 'Invitation acceptance', Analytics::rate($totals['accepted'], $sent), $totals['accepted'].' accepted of '.$sent.' sent'],
                    ['document-text', 'amber', 'Invited applicants', $totals['converted'], $sent ? Analytics::rate($totals['converted'], $sent).' of invitations led to Quick Apply' : 'No invitations sent'],
                    ['check-circle', 'green', 'Confirmed hires', $totals['hires'], 'All channels in this period'],
                ] as [$icon, $tone, $label, $number, $detail])
                    <div class="portal-metric">
                        <span class="metric-symbol {{ $tone }}"><flux:icon :icon="$icon" class="size-5"/></span>
                        <span>{{ $label }}<strong>{{ $number }}</strong><small>{{ $detail }}</small></span>
                    </div>
                @endforeach
            </div>
            <div class="analytics-panels">
                <section class="portal-section">
                    <header class="portal-section-title">
                        <h2><flux:icon.sparkles class="size-5"/> Suggested candidates</h2>
                        @if ($canSuggest)<a href="{{ $suggestions }}" class="em-link">View suggestions →</a>@endif
                    </header>
                    <div class="grid gap-3 px-5 pt-5 text-sm">
                        @foreach (['viewed'=>'Profile opened', 'saved'=>'Shortlisted', 'pooled'=>'Added to pool', 'contacted'=>'Contact requested', 'invited'=>'Invited to apply'] as $key => $label)
                            <div class="grid grid-cols-[minmax(7rem,1fr)_minmax(0,2fr)_auto] items-center gap-3">
                                <span>{{ $label }}</span>
                                <div class="h-2 overflow-hidden rounded-full bg-[var(--subtle)]" aria-hidden="true">
                                    <div class="h-full rounded-full bg-[var(--action)]" style="width: {{ 100 * $activity[$key] / max(1, $activity['shown']) }}%"></div>
                                </div>
                                <strong>{{ number_format($activity[$key]) }}</strong>
                            </div>
                        @endforeach
                    </div>
                    <p class="recruiting-caption">Each candidate counts once per position. Any of these actions counts as engagement. One suggestion can have several actions.</p>
                </section>
                <section class="portal-section">
                    <header class="portal-section-title">
                        <h2><flux:icon.envelope class="size-5"/> Invitations sent</h2>
                        @can('applications.own.update')<a class="em-link" href="{{ route('employer.invitations.index') }}">View all →</a>@endcan
                    </header>
                    <div class="recruiting-outcomes">
                        @foreach (['accepted' => 'Accepted', 'declined' => 'Declined', 'expired' => 'No explicit reply'] as $key => $label)
                            <div class="recruiting-outcome">
                                <i class="{{ $key }}" aria-hidden="true"></i>
                                <span>{{ $label }}</span>
                                <strong>{{ $totals[$key] ?? ($sent - $totals['accepted'] - $totals['declined']) }}</strong>
                            </div>
                        @endforeach
                    </div>
                    <p class="recruiting-caption">Replies and applications follow invitations sent during this period. Candidates can apply without accepting first.</p>
                </section>
            </div>
            @include('employer.sourcing-table', ['rows' => $report['channels'], 'pool' => false])
            @include('employer.sourcing-table', ['rows' => $report['pools'], 'pool' => true])
        @endif
    </div>
</x-employer.layout>

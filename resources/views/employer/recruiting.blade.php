@php
    use App\Services\RecruitingAnalytics as Analytics;
    $pipeline = route('employer.pipeline.index', Arr::only($filters,['company','listing']));
    $hasHiring = $hiring['starts'] || $hiring['withdrawals'] || $hiring['hires'] || $hiring['sent'] || $hiring['interviewed'];
    $active = $totals['entries'] - $totals['hired'] - $totals['rejected'];
    $outcomes = ['accepted'=>'Accepted', 'pending'=>'Awaiting a time', 'declined'=>'Declined', 'expired'=>'Expired', 'withdrawn'=>'Withdrawn'];
@endphp
<x-employer.layout title="Recruiting analytics">
    <div class="analytics recruiting-report">
        <div class="em-heading">
            <div>
                <h1>Recruiting analytics</h1>
                <p>{{ $company?->name ?? 'All companies' }} · {{ $start->format($start->year === $end->year ? 'M j' : 'M j, Y') }} – {{ $end->format('M j, Y') }} UTC</p>
            </div>
            <nav class="analytics-period" aria-label="Reporting period">
                @foreach ([7,30,90,365] as $length)
                    <a href="{{ route('employer.analytics.recruiting', ['days'=>$length]+$filters) }}" @if ($length === $days) aria-current="page" @endif>{{ $length === 365 ? '1 year' : $length.' days' }}</a>
                @endforeach
            </nav>
        </div>
        @include('employer.analytics-tabs')
        @include('employer.recruiting-filters', ['reportRoute' => 'employer.analytics.recruiting'])
        @include('employer.recruiting-insights')
        @if (!$totals['entries'] && !$totals['invited'] && !$hasHiring)
            <section class="em-card em-empty">
                <flux:icon.chart-bar class="size-8"/>
                <h2>No recruiting activity in this view</h2>
                <p>Try a longer period or another position. This report uses pipeline entries added and interview invitations sent during the selected dates.</p>
                <a class="em-btn primary" href="{{ $pipeline }}"><flux:icon.view-columns class="size-4"/> Open recruiting pipeline</a>
            </section>
        @else
            <div class="analytics-metrics recruiting-summary">
                @foreach ([
                    ['user-group','blue','Pipeline entries',number_format($totals['entries']),"$active active · ".$totals['rejected'].' rejected'],
                    ['check-circle','green','Hire rate',Analytics::rate($totals['hired'],$totals['entries']),$totals['hired'].' hired of '.$totals['entries'].' '.Str::plural('entry', $totals['entries'])],
                    ['clock','amber','Avg. pipeline time',Analytics::average($totals['hiringSeconds'],$totals['timedHires']),$totals['timedHires'].' measured '.Str::plural('hire',$totals['timedHires'])],
                    ['calendar-days','purple','Interview acceptance',Analytics::rate($totals['accepted'],$totals['invited']),$totals['accepted'].' accepted of '.$totals['invited'].' sent'],
                ] as [$icon,$tone,$label,$value,$detail])
                    <div class="portal-metric">
                        <span class="metric-symbol {{ $tone }}"><flux:icon :icon="$icon" class="size-5"/></span>
                        <span>{{ $label }}<strong>{{ $value }}</strong><small>{{ $detail }}</small></span>
                    </div>
                @endforeach
            </div>
            @if ($hasHiring)
                <div id="outcomes" class="em-heading scroll-mt-28">
                    <div>
                        <h2>Hiring outcomes</h2>
                        <p>Only positions you own. Each candidate counts once per position.</p>
                    </div>
                    <a href="{{ route('offers.index') }}" class="em-link">Job offers →</a>
                </div>
                <div class="analytics-metrics recruiting-summary">
                    @foreach ([
                        ['user-plus','green','Confirmed hires',$hiring['hires'],'Confirmed in this period'],
                        ['clock','amber','Avg. time to hire',Analytics::average($hiring['seconds'], $hiring['hires']),'Application or sourcing to hire'],
                        ['document-text','blue','Interview to offer',Analytics::rate($hiring['offered'], $hiring['interviewed']),$hiring['offered'].' of '.$hiring['interviewed'].' interviewed'],
                        ['document-check','purple','Offer acceptance',Analytics::rate($hiring['accepted'], $hiring['sent']),$hiring['accepted'].' accepted of '.$hiring['sent'].' sent'],
                    ] as [$icon,$tone,$label,$value,$detail])
                        <div class="portal-metric">
                            <span class="metric-symbol {{ $tone }}"><flux:icon :icon="$icon" class="size-5"/></span>
                            <span>{{ $label }}<strong>{{ $value }}</strong><small>{{ $detail }}</small></span>
                        </div>
                    @endforeach
                </div>
                <div class="em-heading">
                    <div>
                        <h2>From offer to start</h2>
                        <p>Starts require confirmation from both people. A late check-in still counts on the agreed start date.</p>
                    </div>
                    @can('use-offers')
                        <a href="{{ route('hires.index') }}" class="em-btn compact"><flux:icon.clipboard-document-check class="size-4"/> New hire workspace</a>
                    @endcan
                </div>
                <div class="analytics-metrics recruiting-summary">
                    @foreach ([
                        ['check-circle','green','Confirmed starts',$hiring['starts'],'Start date in this period'],
                        ['user-minus','amber','Candidate withdrawals',$hiring['withdrawals'],'Withdrew in this period'],
                        ['clock','blue','Avg. acceptance to start',$hiring['averageStartDays'] === null ? '—' : $hiring['averageStartDays'].($hiring['averageStartDays'] == 1 ? ' day' : ' days'),$hiring['measuredStarts'].' measured '.Str::plural('start', $hiring['measuredStarts'])],
                        ['chart-bar','purple','Offer to start',Analytics::rate($hiring['offerStarts'], $hiring['sent']),$hiring['offerStarts'].' '.Str::plural('start', $hiring['offerStarts']).' from '.$hiring['sent'].' '.Str::plural('offer', $hiring['sent']).' sent'],
                    ] as [$icon,$tone,$label,$value,$detail])
                        <div class="portal-metric">
                            <span class="metric-symbol {{ $tone }}"><flux:icon :icon="$icon" class="size-5"/></span>
                            <span>{{ $label }}<strong>{{ $value }}</strong><small>{{ $detail }}</small></span>
                        </div>
                    @endforeach
                </div>
                @if ($hiring['sent'])
                    <section class="em-card em-fields">
                        <h2>Offers first sent in this period</h2>
                        <p>{{ $hiring['accepted'] }} accepted · {{ $hiring['offerStarts'] }} started · {{ $hiring['offerWithdrawals'] }} withdrew before starting · {{ $hiring['pendingStarts'] }} awaiting a confirmed start</p>
                        <progress class="w-full" aria-label="Offers converted to confirmed starts" value="{{ $hiring['offerStarts'] }}" max="{{ $hiring['sent'] }}"></progress>
                        <p>Offer to start includes all offers first sent in this period, even when a start is still ahead. Revised offers count once.</p>
                    </section>
                @endif
            @endif
            <div class="analytics-panels">
                <section class="portal-section" x-data="{ current: false }">
                    <header class="portal-section-title">
                        <h2><flux:icon.arrow-trending-up class="size-5"/> Hiring stages</h2>
                        @if ($totals['entries'])
                            <div class="recruiting-switch" role="group" aria-label="Stage metrics">
                                <button type="button" :aria-pressed="!current" @click="current = false">Progression</button>
                                <button type="button" :aria-pressed="current" @click="current = true">Current</button>
                            </div>
                        @endif
                    </header>
                    @if ($totals['entries'])
                        <table class="recruiting-stages">
                            <caption class="sr-only">Stage visits for pipeline entries added during the reporting period</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Stage</th>
                                    <th scope="col" x-text="current ? 'Now' : 'Reached'">Reached</th>
                                    <th scope="col" x-text="current ? 'Share' : 'Advanced'">Advanced</th>
                                    <th scope="col" x-text="current ? 'Avg. age' : 'Avg. stay'">Avg. stay</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($stages as $key=>$stage)
                                    @php
                                        $closed = in_array($key,['hired','rejected'],true);
                                        $rate = $closed ? '—' : Analytics::rate($stage['advanced'],$stage['reached']);
                                        $share = Analytics::rate($stage['current'],$totals['entries']);
                                    @endphp
                                    <tr>
                                        <th scope="row">{{ $stage['label'] }}</th>
                                        <td x-text="current ? '{{ $stage['current'] }}' : '{{ $stage['reached'] }}'">{{ $stage['reached'] }}</td>
                                        <td>
                                            <div class="recruiting-bar">
                                                <span aria-hidden="true"><i style="width: {{ $closed || !$stage['reached'] ? 0 : $rate }}" :style="{ width: current ? '{{ $share }}' : '{{ $closed || !$stage['reached'] ? '0%' : $rate }}' }"></i></span>
                                                <span x-text="current ? '{{ $share }}' : '{{ $rate }}'">{{ $rate }}</span>
                                            </div>
                                        </td>
                                        <td>
                                            @unless ($closed)
                                                <span x-show="!current">{{ Analytics::average($stage['seconds'],$stage['visits']) }}</span>
                                                <span x-cloak x-show="current">{{ Analytics::average($stage['waitingSeconds'],$stage['current']) }}</span>
                                            @else
                                                —
                                            @endunless
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <p class="recruiting-caption" x-show="!current">Advanced shows the share that moved forward from each stage. Average stay includes completed visits.</p>
                        <p class="recruiting-caption" x-cloak x-show="current">Current counts include entries added in this period. Average age measures time since entering the current stage.</p>
                    @else
                        <p class="recruiting-caption">No pipeline entries were added in this period.</p>
                    @endif
                </section>
                <section class="portal-section">
                    <header class="portal-section-title">
                        <h2><flux:icon.calendar-days class="size-5"/> Interview invitations</h2>
                        <a href="{{ route('interviews.index') }}" class="em-link">View all →</a>
                    </header>
                    @if ($totals['invited'])
                        <div class="recruiting-outcomes">
                            <div class="recruiting-stack" aria-hidden="true">
                                @foreach ($outcomes as $key=>$label)
                                    <span class="{{ $key }}" style="width: {{ 100*$totals[$key]/$totals['invited'] }}%"></span>
                                @endforeach
                            </div>
                            @foreach ($outcomes as $key=>$label)
                                <div class="recruiting-outcome">
                                    <i class="{{ $key }}" aria-hidden="true"></i>
                                    <span>{{ $label }}</span><strong>{{ $totals[$key] }}</strong>
                                </div>
                            @endforeach
                        </div>
                        <p class="recruiting-caption">Each invitation counts once, even if the meeting was rescheduled. Acceptance records a confirmed time, regardless of attendance.</p>
                    @else
                        <div class="em-empty">
                            <flux:icon.calendar-days class="size-7"/>
                            <p>No invitations sent in this period.</p>
                        </div>
                    @endif
                </section>
            </div>
            @unless ($listing)
                <section class="portal-section">
                    <header class="portal-section-title">
                        <h2><flux:icon.chart-bar class="size-5"/> {{ $by === 'company' ? 'Company' : 'Position' }} performance</h2>
                        @unless ($company)
                            <nav class="recruiting-switch" aria-label="Compare recruiting performance">
                                @foreach (['company'=>'Companies','listing'=>'Positions'] as $mode=>$label)
                                    <a href="{{ route('employer.analytics.recruiting',['by'=>$mode]+$filters) }}" @if ($by === $mode) aria-current="page" @endif>{{ $label }}</a>
                                @endforeach
                            </nav>
                        @endunless
                    </header>
                    <div class="analytics-row analytics-labels">
                        <span>{{ $by === 'company' ? 'Company' : 'Position' }}</span>
                        <span>Entries</span><span>Hires</span><span>Hire rate</span><span>Pipeline time</span><span>Acceptance</span>
                    </div>
                    @foreach ($comparison as $id=>$row)
                        @php($name = $by === 'company' ? $companies[$id]->name : $jobs[$id]->title)
                        <a class="analytics-row" href="{{ route('employer.analytics.recruiting',[$by=>$id,'days'=>$days]) }}">
                            <div class="em-main">
                                <strong>{{ $name }}</strong>
                                @if ($by === 'listing')<p>{{ $companies[$row['company']]->name }} · #{{ $id }}</p>@endif
                            </div>
                            <span><small>Entries</small>{{ $row['entries'] }}</span>
                            <span><small>Hires</small>{{ $row['hired'] }}</span>
                            <span><small>Hire rate</small>{{ Analytics::rate($row['hired'],$row['entries']) }}</span>
                            <span><small>Pipeline time</small>{{ Analytics::average($row['hiringSeconds'],$row['timedHires']) }}</span>
                            <span>
                                <small>Acceptance</small>{{ Analytics::rate($row['accepted'],$row['invited']) }}
                                @if ($row['invited'])
                                    <span class="recruiting-count">{{ $row['accepted'] }} of {{ $row['invited'] }} sent</span>
                                @endif
                            </span>
                        </a>
                    @endforeach
                </section>
                @if ($comparison->hasPages())<div class="mt-4">{{ $comparison->links() }}</div>@endif
            @endunless
            <div class="em-row mt-5 justify-between">
                <a class="em-link" href="{{ $pipeline }}">Open recruiting pipeline →</a>
                @if ($company)
                    <a class="em-link" href="{{ route('employer.analytics.recruiting', ['days'=>$days] + ($listing ? ['company'=>$company->id] : [])) }}">← {{ $listing ? 'Compare positions' : 'Compare companies' }}</a>
                @endif
            </div>
            <details class="analytics-notes">
                <summary>How these numbers are calculated</summary>
                <p>Each candidate counts once per position added to the pipeline during the selected dates. Hire rate is the share currently marked Hired. Average pipeline time runs from entry to the most recent move into Hired. Entries created as Hired without a later transition have no measured interval.</p>
                <p>Confirmed hires use the date the owner confirmed an accepted offer. Time to hire starts at application, or at pipeline entry for a sourced candidate. If the original card was removed, it starts at the contact request.</p>
                <p>Interview to offer counts candidates who completed an interview in the period and then received their first offer for that position. Offer acceptance divides accepted offers, including confirmed hires, by all first offers sent in the period. Revisions and extra rounds do not add candidates.</p>
                <p>Reached counts distinct entries per stage. Advanced counts entries that moved directly from that stage to any later hiring stage, excluding rejection. Skipped stages stay empty. Each completed visit contributes to the average stay, including repeat visits.</p>
                <p>Interview acceptance uses all invitations sent in the period, including those for earlier entries. A later cancellation preserves an acceptance. Withdrawn means cancelled before confirmation. Only records you can still access contribute. A dash means there is no applicable measurement.</p>
            </details>
        @endif
    </div>
</x-employer.layout>

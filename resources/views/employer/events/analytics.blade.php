@php
    use App\Models\HiringEvent;
    use App\Services\RecruitingAnalytics as Metrics;
    $overview = ['company'=>$company?->id,'days'=>$days];
@endphp
<x-employer.layout title="Hiring event analytics">
    <div class="analytics recruiting-report">
        <div class="em-heading">
            <div class="min-w-0 wrap-anywhere">
                <h1>Hiring event analytics</h1>
                @if ($company)
                    <p>{{ $company->name }} · {{ $event ? $event->title : 'Events starting '.$start->format('M j, Y').' – '.$end->format('M j, Y').' UTC' }}</p>
                @endif
            </div>
            @if ($event)
                <div class="em-row">
                    <a class="em-btn" href="{{ route('employer.analytics.events',$overview) }}">All events</a>
                    <a class="em-btn primary" href="{{ route('employer.events.desk',$event) }}"><flux:icon.clipboard-document-check class="size-4"/> Check-in desk</a>
                </div>
            @else
                <nav class="analytics-period" aria-label="Reporting period">
                    @foreach ([7,30,90,365] as $length)
                        <a href="{{ route('employer.analytics.events',['days'=>$length]+$overview) }}" @if ($days===$length) aria-current="page" @endif>{{ $length===365 ? '1 year' : $length.' days' }}</a>
                    @endforeach
                </nav>
            @endif
        </div>
        @include('employer.analytics-tabs')
        @if ($company)
            <form method="get" class="em-card recruiting-filters" x-data>
                <input type="hidden" name="days" value="{{ $days }}">
                <label>Company
                    <select name="company" @change="$refs.event.value = ''; $el.form.requestSubmit()">
                        @foreach ($companies as $option)
                            <option value="{{ $option->id }}" @selected($company->is($option))>{{ $option->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Event
                    <select name="event" x-ref="event">
                        <option value="">All events in period</option>
                        @foreach ($events as $option)
                            <option value="{{ $option->id }}" @selected($event?->is($option))>{{ $option->title }} · {{ $option->starts_at->setTimezone($option->timezone)->format('M j, Y') }} · #{{ $option->id }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="em-btn primary"><flux:icon.funnel class="size-4"/> Filter</button>
                <a class="em-link" href="{{ route('employer.analytics.events',['company'=>$company->id]) }}">Reset</a>
            </form>
        @endif
        @if (!$company)
            <section class="em-card em-empty"><h2>Company approval required</h2><p>Only owners of approved companies can review hiring event results.</p></section>
        @elseif (!$report)
            <section class="em-card em-empty">
                <h2>Advanced analytics</h2><p>Choose a company with advanced analytics to compare attendance and hiring results.</p>
                @can('subscription.own.view')
                    <a class="em-btn primary" href="{{ route('employer.plan',['company'=>$company->id]) }}">Compare plans</a>
                @endcan
            </section>
        @elseif (!$report['rows'])
            <section class="em-card em-empty">
                <flux:icon.calendar-days class="size-7"/><h2>No events started in this period</h2>
                <p>Try a longer period or choose a published event above to see its full results, including upcoming registrations.</p>
                <a class="em-btn primary" href="{{ route('employer.events.index',['company'=>$company->id]) }}">Manage hiring events</a>
            </section>
        @else
            @php
                $t = $report['totals'];
                $due = $t['pending'] + $t['followed'];
                $rsvpRate = $event && !$event->deskOpen() ? 'Pending' : Metrics::rate($t['registeredHere'],$t['confirmed']);
            @endphp
            <div class="em-row mb-4 justify-between">
                @if ($event)
                    <p>{{ $event->schedule() }} · Full event history</p>
                    <a class="em-link" href="{{ route('employer.events.show',$event) }}">Event details →</a>
                @else
                    <p>{{ number_format(count($report['rows'])) }} {{ Str::plural('event',count($report['rows'])) }} · Outcomes through today</p>
                    <a class="em-link" href="#comparison">Compare events ↓</a>
                @endif
            </div>
            <div class="analytics-metrics recruiting-summary">
                @foreach ([
                    ['ticket','blue','Confirmed RSVPs',$t['confirmed'],number_format($t['waiting']).' waitlisted'],
                    ['user-group','purple','Checked in',$t['attended'],number_format($t['walkIns']).' walk-ins included'],
                    ['chat-bubble-left-right','amber','Interviews completed',$t['interviews'],$t['attended'] ? Metrics::rate($t['interviews'],$t['attended']).' of attendees' : 'No check-ins yet'],
                    ['check-circle','green','Confirmed hires',$t['hires'],number_format($t['starts']).' confirmed starts'],
                ] as [$icon,$tone,$label,$number,$detail])
                    <div class="portal-metric">
                        <span class="metric-symbol {{ $tone }}"><flux:icon :icon="$icon" class="size-5"/></span>
                        <span>{{ $label }}<strong>{{ number_format($number) }}</strong><small>{{ $detail }}</small></span>
                    </div>
                @endforeach
            </div>
            <div class="analytics-panels">
                <section class="portal-section">
                    <header class="portal-section-title"><h2><flux:icon.chart-bar class="size-5"/> Recruiting outcomes</h2></header>
                    <div class="source-list">
                        @foreach (['attended'=>'Checked in','links'=>'Linked to pipeline','offers'=>'Offers sent','accepted'=>'Offers accepted','hires'=>'Confirmed hires','starts'=>'Confirmed starts'] as $key=>$label)
                            <div>
                                <div><span>{{ $label }}</span><strong>{{ number_format($t[$key]) }} · {{ Metrics::rate($t[$key],$t['attended']) }}</strong></div>
                                <div class="source-track" aria-hidden="true"><span style="width:{{ $t['attended'] ? round(100*$t[$key]/$t['attended'],2) : 0 }}%"></span></div>
                            </div>
                        @endforeach
                    </div>
                    <div class="analytics-rates">
                        <div>Offer acceptance<strong>{{ Metrics::rate($t['accepted'],$t['offers']) }}</strong></div>
                        <div>Post-hire withdrawals<strong>{{ number_format($t['withdrawals']) }}</strong></div>
                    </div>
                    <p class="recruiting-caption">Bars show the share of all check-ins. Each offer counts once, for the most recent linked check-in before the first offer for that job. A hire requires a confirmed offer on the linked card. Both parties must confirm a start.</p>
                </section>
                <section class="portal-section">
                    <header class="portal-section-title"><h2><flux:icon.user-group class="size-5"/> RSVP attendance</h2><strong>{{ $rsvpRate }}</strong></header>
                    <div class="recruiting-outcomes">
                        <div class="recruiting-stack" aria-hidden="true">
                            @foreach (['registeredHere'=>'accepted','absent'=>'declined','unmarked'=>'expired'] as $key=>$color)
                                <span class="{{ $color }}" style="width:{{ $t['confirmed'] ? round(100*$t[$key]/$t['confirmed'],2) : 0 }}%"></span>
                            @endforeach
                        </div>
                        @foreach ([
                            ['registeredHere','accepted','Checked in'],['absent','declined','Marked no-show'],['unmarked','expired','Unmarked'],
                        ] as [$key,$color,$label])
                            <div class="recruiting-outcome"><i class="{{ $color }}"></i>{{ $label }}<strong>{{ number_format($t[$key]) }}</strong></div>
                        @endforeach
                    </div>
                    <p class="recruiting-caption">Attendance uses confirmed RSVPs. Walk-ins, cancellations and guests still waiting are excluded. Unmarked guests stay unmarked until the host records attendance.</p>
                    <div class="analytics-rates">
                        <div>Cancelled RSVPs<strong>{{ number_format($t['cancelled']) }}</strong></div>
                        <div>Admitted at desk from waitlist<strong>{{ number_format($t['admitted']) }}</strong></div>
                    </div>
                </section>
            </div>
            <div class="grid gap-x-5 lg:grid-cols-2">
                @foreach ([
                    ['Event interviews','calendar-days', ['Interview slots'=>$t['slots'],'Booked slots'=>$t['booked'],'Completed from bookings'=>$t['scheduledCompleted'],'Completed on the spot'=>$t['interviews']-$t['scheduledCompleted'],'In queue or underway'=>$t['queued'],'Declined'=>$t['declined'],'Missed interviews'=>$t['missed']], 'queue'],
                    ['Follow-ups','clipboard-document-check', ['Scheduled'=>$due,'Completed'=>$t['followed'],'Open'=>$t['pending'],'Overdue'=>$t['overdue'],'Completion rate'=>Metrics::rate($t['followed'],$due)], 'follow'],
                ] as [$heading,$icon,$stats,$tab])
                    <section class="portal-section mb-5">
                        <header class="portal-section-title"><h2><flux:icon :icon="$icon" class="size-5"/> {{ $heading }}</h2>
                            @if ($event)<a class="em-link" href="{{ route('employer.events.desk',[$event,'tab'=>$tab]) }}">Review →</a>@endif
                        </header>
                        <dl class="grid gap-3 px-5 py-4 text-sm">
                            @foreach ($stats as $label=>$count)<div class="flex justify-between gap-3"><dt>{{ $label }}</dt><dd class="font-bold">{{ is_int($count) ? number_format($count) : $count }}</dd></div>@endforeach
                        </dl>
                    </section>
                @endforeach
            </div>
            @unless ($event)
                <section class="portal-section mb-5 scroll-mt-28" id="comparison">
                    <header class="portal-section-title"><h2><flux:icon.calendar-days class="size-5"/> Compare events</h2></header>
                    <div class="overflow-x-auto">
                        <table class="recruiting-stages event-results">
                            <thead><tr><th>Event</th><th>RSVP attendance</th><th>Checked in</th><th>Interviews</th><th>Pipeline links</th><th>Hires</th></tr></thead>
                            <tbody>
                            @foreach ($comparison as $item)
                                @php($row=$report['rows'][$item->id])
                                <tr><th scope="row" class="min-w-40 wrap-anywhere">
                                    <a class="em-link" href="{{ route('employer.analytics.events',['event'=>$item->id]+$overview) }}">{{ $item->title }}</a>
                                    <span class="recruiting-count">{{ $item->starts_at->setTimezone($item->timezone)->format('M j, Y') }}</span>
                                </th>
                                <td data-label="RSVP attendance">{{ Metrics::rate($row['registeredHere'],$row['confirmed']) }}<span class="recruiting-count">{{ $row['registeredHere'] }} of {{ $row['confirmed'] }}</span></td>
                                @foreach (['attended'=>'Checked in','interviews'=>'Interviews','links'=>'Pipeline links','hires'=>'Hires'] as $key=>$label)<td data-label="{{ $label }}">{{ number_format($row[$key]) }}</td>@endforeach</tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    {{ $comparison->links() }}
                    <p class="recruiting-caption">Each guest counts once per event. Repeat attendees can appear in several events. Draft and cancelled events are excluded.</p>
                </section>
            @endunless
            @if ($report['jobs'])
                <section class="portal-section mb-5">
                    <header class="portal-section-title"><h2><flux:icon.briefcase class="size-5"/> Results by position</h2></header>
                    <div class="overflow-x-auto">
                        <table class="recruiting-stages event-results">
                            <thead><tr><th>Position</th><th>Pipeline links</th><th>Offers</th><th>Accepted</th><th>Hires</th><th>Starts</th></tr></thead>
                            <tbody>
                            @foreach ($report['jobs'] as $jobId=>$job)
                                <tr><th scope="row" class="min-w-36 wrap-anywhere">{{ $job['title'] }} · #{{ $jobId }}</th>
                                @foreach (['links'=>'Pipeline links','offers'=>'Offers','accepted'=>'Accepted','hires'=>'Hires','starts'=>'Starts'] as $key=>$label)<td data-label="{{ $label }}">{{ number_format($job[$key]) }}</td>@endforeach</tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
            <section class="portal-section">
                <header class="portal-section-title"><h2><flux:icon.megaphone class="size-5"/> Event promotion</h2></header>
                <dl class="distribution-interest">
                    @foreach (['invited'=>'Invitations sent','inviteSignups'=>'Invited guests confirmed','inviteAttendance'=>'Invited guests attended'] as $key=>$label)
                        <div><dt>{{ $label }}</dt><dd>{{ number_format($t[$key]) }}</dd></div>
                    @endforeach
                </dl>
                @if ($report['channels'])
                    <div class="overflow-x-auto">
                        <table class="recruiting-stages event-results">
                            <thead><tr><th>Sharing source</th><th>Visits</th><th>Confirmed RSVPs</th><th>Checked in</th></tr></thead>
                            <tbody>
                                @foreach (HiringEvent::CHANNELS+['direct'=>'No tracked link'] as $key=>$label)
                                    @continue(!isset($report['channels'][$key]))
                                    @php($traffic=$report['channels'][$key])
                                    <tr><th scope="row">{{ $label }}</th><td data-label="Visits">{{ $key==='direct' ? '—' : number_format($traffic['visits']) }}</td><td data-label="Confirmed RSVPs">{{ number_format($traffic['confirmed']) }}</td><td data-label="Checked in">{{ number_format($traffic['attended']) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                <p class="recruiting-caption">Link visits count once per source, browser session and UTC day. An RSVP uses the last tracked event link opened in the previous seven days. Invited guests may also use a tracked link. External registrations are not measured.</p>
            </section>
        @endif
    </div>
</x-employer.layout>

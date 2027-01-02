@php
    use App\Models\EmployerQuestion;
    use App\Models\HiringEvent;
    use App\Services\LaunchAnalytics;
    use App\Services\RecruitingAnalytics as Metrics;
    $filters = ['company' => $company?->id, 'listing' => $listing?->id];
@endphp
<x-employer.layout title="Employer engagement analytics">
    <div class="analytics recruiting-report">
        <div class="em-heading">
            <div>
                <h1>Employer engagement analytics</h1>
                @if ($company)
                    <p>{{ $company->name }} · {{ $start->format($start->year === $end->year ? 'M j' : 'M j, Y') }} – {{ $end->format('M j, Y') }} UTC</p>
                @endif
            </div>
            <nav class="analytics-period" aria-label="Reporting period">
                @foreach ([7,30,90] as $length)
                    <a href="{{ route('employer.analytics.engagement', ['days' => $length] + $filters) }}" @if ($days === $length) aria-current="page" @endif>{{ $length.' days' }}</a>
                @endforeach
            </nav>
        </div>
        @include('employer.analytics-tabs')
        @if ($company)
            @include('employer.recruiting-filters', ['reportRoute' => 'employer.analytics.engagement', 'singleCompany' => true])
        @endif
        @if (!$company)
            <section class="em-card em-empty">
                <flux:icon.building-office class="size-7"/>
                <h2>Company approval required</h2>
                <p>Only owners of approved companies can review engagement results.</p>
            </section>
        @elseif (!$report)
            <section class="em-card em-empty">
                <flux:icon.chart-bar class="size-7"/>
                <h2>Advanced analytics</h2>
                <p>Choose a company with advanced analytics to see question trends, attendance and hiring outcomes.</p>
                @if (auth()->user()->can(['subscription.own.view', 'company.own.view']))
                    <a class="em-btn primary" href="{{ route('employer.plan', ['company' => $company->id]) }}">Compare plans <flux:icon.arrow-right class="size-4"/></a>
                @endif
            </section>
        @else

            @php
                $questions = $report['questions'];
                $interest = $report['interest']['totals'];
                $visits = $report['visits'];
                $initial = $questions['total'] || !$interest['introductions'] ? 'questions' : 'introductions';
                $companyFilters = ['days' => $days, 'company' => $company->id];
            @endphp
            @if ($listing)
                <p class="mb-5 text-sm wrap-anywhere">Showing questions and introductions started on {{ $listing->title }}.
                    <a class="em-link" href="{{ route('employer.analytics.engagement', $companyFilters) }}">Show company activity, FAQs and visits →</a>
                </p>
            @endif
            <div class="analytics-metrics recruiting-summary">
                @foreach ([
                    ['chat-bubble-left-right', 'blue', 'Questions', number_format($questions['total']), number_format($questions['total'] - $questions['answered']).' awaiting first reply'],
                    ['clock', 'amber', 'Median first reply', LaunchAnalytics::duration($questions['median']), $questions['total'] ? Metrics::rate($questions['answered'], $questions['total']).' answered' : 'No questions received'],
                    ['hand-raised', 'purple', 'Introductions', number_format($interest['introductions']), number_format($interest['invitations']).' invited to apply'],
                    ['document-text', 'green', 'Quick Apply', number_format($interest['applications']), $interest['introductions'] ? Metrics::rate($interest['applications'], $interest['introductions']).' of introductions' : 'From introductions'],
                ] as [$icon, $tone, $label, $value, $detail])
                    <div class="portal-metric">
                        <span class="metric-symbol {{ $tone }}"><flux:icon :icon="$icon" class="size-5"/></span>
                        <span>{{ $label }}<strong>{{ $value }}</strong><small>{{ $detail }}</small></span>
                    </div>
                @endforeach
            </div>
            <div class="analytics-panels">
                <section class="portal-section" aria-label="Daily engagement" x-data="{ metric: '{{ $initial }}', point: {{ $days - 1 }} }">
                    <div class="recruiting-switch m-4 w-fit" role="group" aria-label="Daily activity">
                        @foreach (['questions' => 'Questions', 'introductions' => 'Introductions'] as $key => $label)
                            <button type="button" @click="metric = '{{ $key }}'" :aria-pressed="metric === '{{ $key }}'">{{ $label }}</button>
                        @endforeach
                    </div>
                    @include('employer.daily-activity', ['series' => $report['series'], 'metrics' => ['questions' => ['Questions'], 'introductions' => ['Introductions']]])
                </section>
                <section class="portal-section">
                    <header class="portal-section-title">
                        <h2><flux:icon.inbox class="size-5"/> Follow-up</h2>
                    </header>
                    <dl class="grid gap-4 p-5 text-sm">
                        @foreach ([
                            'Awaiting first reply' => $questions['total'] - $questions['answered'],
                            'Follow-up questions' => $questions['followUps'],
                            'Unreviewed introductions' => $interest['introductions'] - $interest['reviewed'],
                            'Talent community members' => $interest['members'],
                        ] as $label => $count)
                            <div class="flex justify-between gap-3"><dt>{{ $label }}</dt><dd class="font-bold">{{ number_format($count) }}</dd></div>
                        @endforeach
                    </dl>
                    <div class="grid gap-3 px-5 pb-5 text-sm">
                        <a class="em-link" href="{{ route('messages.index', ['folder' => 'questions']) }}">Open questions →</a>
                        <a class="em-link" href="{{ route('employer.interests.index', ['company' => $company->id, 'status' => 'new']) }}">Review introductions →</a>
                    </div>
                </section>
            </div>
            <section class="portal-section mb-5">
                <header class="portal-section-title flex-wrap gap-2">
                    <h2><flux:icon.question-mark-circle class="size-5"/> What candidates ask about</h2>
                    @if (auth()->user()->can(['company.own.view', 'company.own.update']))
                        <a class="em-link" href="{{ route('employer.companies.faqs.index', $company) }}">Manage FAQs →</a>
                    @endif
                </header>
                @if ($questions['topics'])
                    <div class="overflow-x-auto">
                        <table class="recruiting-stages event-results" aria-label="Questions by topic">
                            <thead><tr>
                                <th>Topic</th><th>Questions</th><th>Answered</th><th>Avg. first reply</th>
                                @unless ($listing)<th>Published FAQs</th><th>Helpful votes</th>@endunless
                            </tr></thead>
                            <tbody>
                                @foreach ($questions['topics'] as $topic => $row)
                                    <tr>
                                        <th scope="row">{{ EmployerQuestion::TOPICS[$topic] }}</th>
                                        <td data-label="Questions">{{ number_format($row['questions']) }}</td>
                                        <td data-label="Answered">{{ Metrics::rate($row['answered'], $row['questions']) }}</td>
                                        <td data-label="Avg. first reply">{{ Metrics::average($row['seconds'], $row['answered']) }}</td>
                                        @unless ($listing)
                                            <td data-label="Published FAQs">{{ $row['faqs'] }}</td>
                                            <td data-label="Helpful votes">{{ $row['votes'] ? number_format($row['helpful']).' of '.number_format($row['votes']) : '—' }}</td>
                                        @endunless
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="recruiting-caption">Each available conversation started in this period counts once. Follow-ups keep the original first reply time. @unless ($listing)FAQ feedback counts the latest votes recorded during this period on currently published answers.@endunless</p>
                @else
                    <p class="recruiting-caption">No questions{{ $listing ? '' : ' or published FAQs' }} to show. Try a longer period.</p>
                @endif
            </section>
            <section class="portal-section mb-5">
                <header class="portal-section-title flex-wrap gap-2">
                    <h2><flux:icon.chart-bar class="size-5"/> From introduction to hire</h2>
                    <a class="em-link" href="{{ route('employer.interests.index', ['company' => $company->id]) }}">Candidate interest →</a>
                </header>
                @if ($interest['introductions'])
                    <div class="overflow-x-auto">
                        <table class="recruiting-stages event-results" aria-label="Introduction outcomes">
                            <thead><tr>
                                <th>Started on</th><th>Introductions</th><th>Reviewed</th><th>Invited</th>
                                <th>Quick Apply</th><th>Interviewed</th><th>Hired</th>
                            </tr></thead>
                            <tbody>
                                @foreach ($report['interest']['sources'] as $source => $row)
                                    <tr>
                                        <th scope="row">{{ $source === 'company' ? 'Company page' : 'Job listing' }}</th>
                                        @foreach (['introductions' => 'Introductions', 'reviewed' => 'Reviewed', 'invitations' => 'Invited', 'applications' => 'Quick Apply', 'interviews' => 'Interviewed', 'hires' => 'Hired'] as $key => $label)
                                            <td data-label="{{ $label }}">
                                                {{ number_format($row[$key]) }}
                                                @if ($key !== 'introductions')<span class="recruiting-count">{{ Metrics::rate($row[$key], $row['introductions']) }}</span>@endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="recruiting-caption">
                        @if ($interest['invitations'])
                            <p><strong>{{ number_format($interest['invited_applications']) }} of {{ number_format($interest['invitations']) }} invitations</strong> were followed by Quick Apply ({{ Metrics::rate($interest['invited_applications'], $interest['invitations']) }}).</p>
                        @endif
                        <p>Table percentages use introductions sent in this period, excluding closed and withdrawn introductions. Candidates can apply without an invitation. Each linked application counts once for a completed interview and once for a confirmed hire. External applications and private questions are excluded.</p>
                    </div>
                @else
                    <p class="recruiting-caption">No introductions to show for this period. Candidates can express interest on your career page or a public job listing.</p>
                @endif
            </section>
            @if ($visits !== null)
                <section class="portal-section mb-5">
                    <header class="portal-section-title flex-wrap gap-2">
                        <h2><flux:icon.calendar-days class="size-5"/> Tour and visit attendance</h2>
                        <a class="em-link" href="{{ route('employer.analytics.events', $companyFilters) }}">Event analytics →</a>
                    </header>
                    @if ($visits)
                        <div class="overflow-x-auto">
                            <table class="recruiting-stages event-results" aria-label="Visit attendance">
                                <thead><tr><th>Type</th><th>Sessions</th><th>Confirmed</th><th>Checked in</th><th>No-shows</th><th>Unmarked</th><th>Attendance</th></tr></thead>
                                <tbody>
                                    @foreach ($visits as $type => $row)
                                        <tr>
                                            <th scope="row">{{ HiringEvent::VISIT_TYPES[$type] }}</th>
                                            @foreach (['sessions' => 'Sessions', 'confirmed' => 'Confirmed', 'attended' => 'Checked in', 'absent' => 'No-shows', 'unmarked' => 'Unmarked'] as $key => $label)
                                                <td data-label="{{ $label }}">{{ number_format($row[$key]) }}</td>
                                            @endforeach
                                            <td data-label="Attendance">{{ Metrics::rate($row['attended'], $row['confirmed']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p class="recruiting-caption">Checked-in guests divided by confirmed reservations for completed sessions that started in this period. Unmarked reservations stay separate from recorded no-shows.</p>
                    @else
                        <p class="recruiting-caption">No completed shop tours or workplace visits in this period.</p>
                    @endif
                </section>
            @endif
        @endif
    </div>
</x-employer.layout>

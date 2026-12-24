@if ($insights)
    @php
        $work = $insights['stages'];
        $sources = $insights['sources'];
        $change = array_sum(array_column($sources, 'current')) - array_sum(array_column($sources, 'prior'));
        $scope = Arr::only($filters, ['company', 'listing']);
    @endphp
    <div class="analytics-panels mb-5">
        <section class="portal-section">
            <header class="portal-section-title">
                <h2><flux:icon.arrow-trending-up class="size-5"/> Candidate sources</h2>
                <span class="plan-pill">{{ $change === 0 ? 'No change' : ($change > 0 ? '+' : '').number_format($change) }} vs prior</span>
            </header>
            <div class="overflow-x-auto">
                <table class="recruiting-stages">
                    <thead><tr><th scope="col">Source</th><th scope="col">Added</th><th scope="col">Prior</th><th scope="col">Hired</th></tr></thead>
                    <tbody>
                        @foreach (['sourced' => 'Sourced profiles', 'applied' => 'Quick Apply'] as $key => $label)
                            <tr>
                                <th scope="row">{{ $label }}</th>
                                <td>{{ $sources[$key]['current'] }}</td>
                                <td>{{ $sources[$key]['prior'] }}</td>
                                <td>{{ $sources[$key]['hired'] }} <span class="recruiting-count">{{ \App\Services\RecruitingAnalytics::rate($sources[$key]['hired'], $sources[$key]['current']) }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="recruiting-caption">New entries compared with {{ $insights['previous']->format('M j, Y') }} – {{ $start->subDay()->format('M j, Y') }}. Hired shows how many new entries are now marked hired. Profiles sourced before applying count once under sourced profiles.</p>
        </section>
        <section class="portal-section">
            <header class="portal-section-title">
                <h2><flux:icon.clock class="size-5"/> Open pipeline today</h2>
                @if ($work->sum('overdue'))
                    <a class="em-link" href="{{ route('employer.pipeline.index', ['follow' => 'overdue'] + $scope) }}">{{ $work->sum('overdue') }} overdue →</a>
                @endif
            </header>
            <div class="overflow-x-auto">
                <table class="recruiting-stages">
                    <thead><tr><th scope="col">Stage</th><th scope="col">Open</th><th scope="col">7+ days</th><th scope="col">Overdue</th></tr></thead>
                    <tbody>
                        @foreach (\App\Enums\HiringStage::cases() as $stage)
                            @if ($row = $work->get($stage->value))
                                <tr>
                                    <th scope="row"><a class="em-link" href="{{ route('employer.pipeline.index', ['stage' => $stage->value] + $scope) }}">{{ $stage->label() }} →</a></th>
                                    <td>{{ $row->total }}</td><td>{{ $row->waiting }}</td><td>{{ $row->overdue }}</td>
                                </tr>
                            @endif
                        @endforeach
                        @if ($work->isEmpty())
                            <tr><th colspan="4">No open entries</th></tr>
                        @endif
                    </tbody>
                </table>
            </div>
            <p class="recruiting-caption">Includes all open entries, even those added before this period. Review candidates waiting at least seven days in one stage or past their follow-up date.</p>
        </section>
    </div>
@elseif (! $company && $companies->isNotEmpty())
    <p class="mb-5 text-sm">Select a company to check candidate sources and time in stage with advanced analytics.</p>
@elseif ($company && $company->user_id === auth()->id() && auth()->user()->can(['subscription.own.view', 'company.own.view']))
    <p class="mb-5 text-sm">Compare candidate sources and review stalled entries with advanced analytics. <a class="em-link" href="{{ route('employer.plan', ['company' => $company->id]) }}">Compare plans →</a></p>
@endif

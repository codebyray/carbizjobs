@php
    use App\Services\HiringFeedback;
    use App\Services\ReputationAnalytics;
@endphp
<x-employer.layout title="Reputation analytics">
    <div class="analytics platform-analytics revenue subscription-report">
        @include('admin.analytics-header', ['heading'=>'Reputation analytics'])
        <div class="analytics-panels">
            <section class="portal-section">
                <header class="portal-section-title"><h2><flux:icon.chart-bar class="size-5"/> Review and improvement activity</h2></header>
                <table aria-label="Reputation activity by period">
                    <thead><tr><th>Activity</th><th>This period</th><th>Prior period</th><th>Change</th></tr></thead>
                    <tbody>
                        @foreach ($current as $label => $count)
                            <tr>
                                <th scope="row">{{ $label }}</th>
                                <td data-label="This period">{{ number_format($count) }}</td>
                                <td data-label="Prior period">{{ number_format($previous[$label]) }}</td>
                                <td data-label="Change">{{ sprintf('%+d',$count-$previous[$label]) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="subscription-note">Plan outcomes use the approved score at completion. Only completed plans with additional published ratings can meet their target.</p>
            </section>
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.inbox class="size-5"/> Current queues</h2>
                    @if (auth()->user()->can(['employers.view','employers.update']))
                        <a href="{{ route('admin.companies.reputations.index') }}">Review ratings →</a>
                    @endif
                </header>
                <dl class="revenue-rates">
                    @foreach (['waiting'=>'Summaries awaiting review','drafts'=>'Responses awaiting review','held'=>'Profiles on hold','cases'=>'Open reports and disputes'] as $key => $label)
                        <div><dt>{{ $label }}</dt><dd>{{ number_format($coverage[$key]) }}</dd></div>
                    @endforeach
                </dl>
                <p class="subscription-note">Held profiles are counted separately. Queues and coverage reflect current totals across all dates.</p>
            </section>
        </div>
        @include('analytics.reputation-metrics', ['metrics'=>[
            ['building-office','Rated companies',number_format($coverage['profiles']),'Active with approved scores'],
            ['star','Overall ratings',number_format($coverage['ratings']),'Published contributions'],
            ['calendar-days','Interview ratings',number_format($coverage['interviews']),'Published interview scores'],
            ['chat-bubble-left-right','Response coverage',$coverage['profiles'] ? number_format(100*$coverage['responses']/$coverage['profiles'],1).'%' : '—',number_format($coverage['responses']).' companies with a reply'],
        ]])
        <section class="portal-section">
            <header class="portal-section-title"><h2><flux:icon.chart-bar class="size-5"/> Current benchmarks and score changes</h2></header>
            <table aria-label="Latest approved hiring and interview scores">
                <thead><tr><th>Category</th><th>Companies</th><th>Public median</th><th>Higher</th><th>Unchanged</th><th>Lower</th><th>No comparison</th></tr></thead>
                <tbody>
                    @foreach (HiringFeedback::RATINGS as $key => [$label])
                        @php($row = $trends[$key] ?? ['total'=>0,'higher'=>0,'same'=>0,'lower'=>0])
                        <tr>
                            <th scope="row">{{ $label }}</th>
                            <td data-label="Companies">{{ number_format($row['total']) }}</td>
                            <td data-label="Public median">{{ isset($benchmarks[$key]) ? number_format($benchmarks[$key]['median'],1).' / 5 · '.$benchmarks[$key]['owners'].' owners' : 'Too few peers' }}</td>
                            <td data-label="Higher">{{ $row['higher'] }}</td>
                            <td data-label="Unchanged">{{ $row['same'] }}</td>
                            <td data-label="Lower">{{ $row['lower'] }}</td>
                            <td data-label="No comparison">{{ $row['total']-$row['higher']-$row['same']-$row['lower'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="subscription-note">Changes compare each active company’s latest cumulative score with its previous approved score based on fewer ratings. Public medians require at least {{ ReputationAnalytics::MIN_OWNERS }} distinct owners with public career pages, using one average per owner.</p>
        </section>
    </div>
</x-employer.layout>

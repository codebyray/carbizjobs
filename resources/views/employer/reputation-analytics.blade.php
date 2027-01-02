@php
    use App\Models\EmployerReputation;
    use App\Services\HiringFeedback;
    use App\Services\ReputationAnalytics;
    $month = fn ($value) => \Carbon\CarbonImmutable::createFromFormat('!Y-m', $value)->format('M Y');
    $scores = $profile?->published['categories'] ?? [];
    $delta = fn ($value) => $value === null ? '—' : sprintf('%+.1f', round($value, 1));
@endphp
<x-employer.layout title="Reputation analytics">
    <div class="analytics platform-analytics revenue subscription-report reputation-report">
        <div class="em-heading">
            <div>
                <h1>Reputation analytics</h1>
                <p>Compare candidate experiences and track changes to your hiring process.</p>
            </div>
            @if ($company)
                <div class="em-row">
                    <a class="em-btn" href="{{ route('employer.companies.ratings', $company) }}"><flux:icon.chat-bubble-left-right class="size-4"/> Hiring ratings</a>
                    @if ($profile)
                        <a class="em-btn primary" href="#improvements"><flux:icon.clipboard-document-check class="size-4"/> Improvement plans</a>
                    @endif
                </div>
            @endif
        </div>
        @include('employer.analytics-tabs', ['days'=>30, 'listing'=>null])
        @if (!$company)
            <section class="em-card em-fields">
                <h2>No active companies</h2>
                <p>Reputation analytics are available to owners of approved companies.</p>
                <a class="em-link" href="{{ route('employer.companies.index') }}">Manage companies →</a>
            </section>
        @else
            <div class="em-heading">
                <div>
                    <h2>{{ $company->name }}</h2>
                    <p>Latest approved ratings · All positions</p>
                </div>
                @if ($companies->count() > 1)
                    <form class="em-row" method="get" action="{{ route('employer.analytics.reputation') }}">
                        <select name="company" aria-label="Company">
                            @foreach ($companies as $option)
                                <option value="{{ $option->id }}" @selected($company->is($option))>{{ $option->name }}</option>
                            @endforeach
                        </select>
                        <button class="em-btn">View company</button>
                    </form>
                @endif
            </div>

            @if ($profile)
                @php
                    $overall = $scores['overall'];
                    $positive = $profile->published['distribution'][4] + $profile->published['distribution'][5];
                @endphp
                @include('analytics.reputation-metrics', ['metrics'=>[
                    ['star','Overall experience',number_format($overall['average'],1).'/5', number_format($overall['count']).' candidates'],
                    ['calendar-days','Interview experience',isset($scores['interview']) ? number_format($scores['interview']['average'],1).'/5' : '—',isset($scores['interview']) ? number_format($scores['interview']['count']).' interview ratings' : 'Awaiting a full group'],
                    ['hand-thumb-up','Good or excellent',number_format(100*$positive/$overall['count'],1).'%', 'Overall scores of 4 or 5'],
                    ['clipboard-document-check','Active plans',$active->count(),$active->isEmpty() ? 'Set a goal below' : $active->filter(fn($plan) => $plan->review_on->lte(today()))->count().' due for review'],
                ]])
            @else
                <section class="em-card em-fields mb-5">
                    <h2>No published hiring ratings yet</h2>
                    <p>Scores and improvement plans become available once at least {{ EmployerReputation::MINIMUM }} different candidates opt in and staff publish a summary. You can still explore available benchmarks.</p>
                </section>
            @endif

            <section class="portal-section">
                <header class="portal-section-title"><h2><flux:icon.chart-bar class="size-5"/> Hiring and interview benchmarks</h2></header>
                <table aria-label="Approved scores out of five">
                    <thead><tr><th>Category</th><th>Your score</th><th>Change</th><th>Peer median</th><th>Gap</th><th>Peer group</th></tr></thead>
                    <tbody>
                        @foreach (HiringFeedback::RATINGS as $key => [$label])
                            @php
                                $own = $scores[$key] ?? null;
                                $previous = $profile?->previous_scores[$key] ?? null;
                                $peer = $benchmarks[$key] ?? null;
                            @endphp
                            <tr>
                                <th scope="row">{{ $label }}</th>
                                <td data-label="Your score">{{ $own ? number_format($own['average'],1).' / 5 · '.number_format($own['count']).' ratings' : '—' }}</td>
                                <td data-label="Change">{{ $delta($own && $previous ? $own['average']-$previous['average'] : null) }}</td>
                                <td data-label="Peer median">{{ $peer ? number_format($peer['median'],1).' / 5' : '—' }}</td>
                                <td data-label="Gap">{{ $delta($own && $peer ? $own['average']-$peer['median'] : null) }}</td>
                                <td data-label="Peer group">{{ $peer ? $peer['group'].' · '.number_format($peer['owners']).' owners' : 'Too few peers' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="subscription-note">Change shows how your cumulative score moved since the previous group of ratings. Gap is your score minus the peer median. Interview ratings come from candidates who completed an interview.</p>
                <p class="subscription-note">Each category needs {{ EmployerReputation::MINIMUM }} ratings per company. We compare public career pages from at least {{ ReputationAnalytics::MIN_OWNERS }} other owners in your business type, then look platform-wide if needed. Each owner counts once, using their average company score. All your companies are excluded.</p>
            </section>
            @if ($profile)
                <div class="analytics-panels mt-5">
                    <section class="portal-section">
                        <header class="portal-section-title"><h2><flux:icon.chart-bar class="size-5"/> Recent overall scores</h2></header>
                        <div class="em-fields">
                            @foreach ($profile->published['history'] as $group)
                                <div class="rep-bar">
                                    <span>{{ $month($group['from']) }}{{ $group['from'] === $group['to'] ? '' : ' – '.$month($group['to']) }}</span>
                                    <span aria-hidden="true"><i style="width: {{ $group['average']*20 }}%"></i></span>
                                    <strong>{{ number_format($group['average'],1) }}/5</strong>
                                </div>
                            @endforeach
                            <p>Each bar represents a separate group of {{ EmployerReputation::MINIMUM }} candidates. Up to six groups appear, newest last.</p>
                        </div>
                    </section>
                    <section class="portal-section">
                        <header class="portal-section-title"><h2><flux:icon.light-bulb class="size-5"/> Where to start</h2></header>
                        <div class="em-fields">
                            @forelse (array_slice($tips,0,2) as $tip)
                                <div><strong>{{ $tip['title'] }}</strong><p>{{ $tip['tip'] }}</p></div>
                            @empty
                                <p>Keep the experience consistent. Assign a point of contact and tell candidates when to expect a decision.</p>
                            @endforelse
                        </div>
                    </section>
                </div>
                @include('employer.reputation-plans')
            @endif
        @endif
    </div>
</x-employer.layout>

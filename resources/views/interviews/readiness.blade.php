@php
    use App\Models\InterviewQuestion;
    use App\Services\InterviewReadiness;
    $history = route('interviews.index', ['view' => 'past']);
    $practiceUrl = route('interviews.practice.index');
@endphp
<x-employer.layout title="Interview readiness">
    <div class="em-heading">
        <div>
            <h1>Interview readiness</h1>
            <p>Only you can see this report. It uses your own preparation and practice ratings.</p>
        </div>
        <div class="em-row">
            <a class="em-btn" href="{{ route('interviews.index') }}"><flux:icon.calendar-days class="size-4"/> Interviews</a>
            <a class="em-btn primary" href="{{ $practiceUrl }}"><flux:icon.chat-bubble-left-right class="size-4"/> Interview practice</a>
        </div>
    </div>
    <div class="readiness">
        <div class="readiness-grid">
            <section class="portal-section">
                @if ($next)
                    <x-portal.section-title icon="calendar-days" title="Next interview" action="Prepare" :href="route('interviews.prepare', $next['id'])"/>
                    <div class="readiness-body">
                        <div>
                            <h3>{{ $next['job'] }}</h3>
                            <p>{{ $next['company'] }} · {{ $next['round'] }}</p>
                            <p>{{ $next['start']->format('D, M j · g:i A T') }}</p>
                        </div>
                        <div>
                            <div class="prep-heading">
                                <strong>Preparation checklist</strong>
                                <span>{{ $next['done'] }} of {{ $next['total'] }} done</span>
                            </div>
                            <progress aria-label="Preparation checklist" value="{{ $next['done'] }}" max="{{ $next['total'] }}"></progress>
                        </div>
                        <ul class="grid gap-2">
                            @foreach (['questions' => 'Questions for the employer', 'talking' => 'Talking points', 'rehearsed' => 'Practice for this interview'] as $key => $label)
                                <li class="prep-heading">
                                    <span>{{ $label }}</span>
                                    <span class="em-badge {{ $next[$key] ? 'active' : 'draft' }}">{{ $next[$key] ? 'Done' : 'Open' }}</span>
                                </li>
                            @endforeach
                        </ul>
                        <a class="em-link" href="{{ route('interviews.practice.index', ['interview' => $next['id']]) }}">Practice for this round →</a>
                    </div>
                @else
                    <x-portal.section-title icon="bookmark" title="Your answer library" action="Open library" :href="route('interviews.answers.index')"/>
                    <div class="readiness-body">
                        <h3>Prepare at your own pace</h3>
                        <p>No interview scheduled. Save examples now and bring them into your next practice session.</p>
                        <div class="prep-heading"><strong>Accomplishments</strong><span class="em-badge">{{ $library->get('accomplishment', 0) }}</span></div>
                        <div class="prep-heading"><strong>STAR answers</strong><span class="em-badge">{{ $library->get('star', 0) }}</span></div>
                        @can('applications.own.update')
                            <a class="em-link" href="{{ route('interviews.answers.create', ['kind' => 'accomplishment']) }}">Add accomplishment →</a>
                        @endcan
                    </div>
                @endif
            </section>
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.sparkles class="size-5"/> Recommended next steps</h2>
                </header>
                @forelse ($recommendations as [$label, $reason, $url])
                    <a class="readiness-row" href="{{ $url }}">
                        <span><strong>{{ $label }}</strong><small>{{ $reason }}</small></span>
                        <flux:icon.chevron-right class="size-4 shrink-0"/>
                    </a>
                @empty
                    <p class="readiness-body">You have read-only access to interview preparation.</p>
                @endforelse
            </section>
        </div>
        <div class="prep-heading">
            <div>
                <h2>Practice and interview outcomes</h2>
                <p>{{ $start->format('M j, Y') }} – {{ $now->format('M j, Y') }} Eastern</p>
            </div>
            <nav class="analytics-period" aria-label="Reporting period">
                @foreach (InterviewReadiness::PERIODS as $period)
                    <a @if ($period === $days) aria-current="page" @endif href="{{ route('interviews.readiness', ['days' => $period]) }}">{{ $period }} days</a>
                @endforeach
            </nav>
        </div>
        <div class="em-stats">
            <div>Sessions finished<strong>{{ $practice['finished'] }}</strong></div>
            <div>Questions rated<strong>{{ $practice['rated'] }}</strong></div>
            <div>Rated confident<strong>{{ $practice['rated'] ? round(100 * $practice['confident'] / $practice['rated']).'%' : '—' }}</strong></div>
            <div>Reflections saved<strong>{{ $outcomes['reflected'] }}</strong></div>
        </div>
        <div class="readiness-grid">
            <section class="portal-section">
                <x-portal.section-title icon="chart-bar" title="Confidence by topic" action="Practice" :href="$practiceUrl"/>
                <div class="readiness-body">
                    <p>Bars show the share of answers you rated confident in finished sessions. Previous counts cover the {{ $days }} days before this period.</p>
                    @foreach (InterviewQuestion::TOPICS as $key => $name)
                        @php $stats = $practice['topics'][$key]; @endphp
                        <div>
                            <div class="prep-heading">
                                <a class="em-link" href="{{ route('interviews.practice.index', array_filter(['topic' => $key, 'interview' => $next['id'] ?? null])) }}">{{ $name }} →</a>
                                <strong>{{ $stats['total'] ? $stats['ready'].' of '.$stats['total'].' confident' : 'No ratings' }}</strong>
                            </div>
                            @if ($stats['total'])
                                <progress aria-label="{{ $name }} rated confident" value="{{ $stats['ready'] }}" max="{{ $stats['total'] }}"></progress>
                                <small>Getting there · {{ $stats['building'] }} &nbsp; Needs work · {{ $stats['retry'] }}</small>
                            @endif
                            @if ($stats['previous'])
                                <small class="block">Previously {{ $stats['previousReady'] }} of {{ $stats['previous'] }} confident</small>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
            <section class="portal-section">
                <x-portal.section-title icon="clock" title="Practice history" action="All sessions" :href="$practiceUrl.'#my-practice'"/>
                @if ($practice['draft'])
                    <a class="readiness-row practice-hint" href="{{ route('interviews.practice.show', $practice['draft']) }}">
                        <span><strong>Resume latest draft</strong><small>{{ $practice['draft']->role_name }}</small></span>
                        <flux:icon.arrow-right class="size-4 shrink-0"/>
                    </a>
                @endif
                @forelse ($practice['history'] as $item)
                    <a class="readiness-row" href="{{ route('interviews.practice.show', $item['id']) }}">
                        <span><strong>{{ $item['role'] }}</strong><small>{{ $item['topic'] }} · {{ $item['date']->format('M j') }}</small></span>
                        <span class="em-badge draft">{{ $item['ready'] }} of {{ $item['count'] }} confident</span>
                    </a>
                @empty
                    <p class="readiness-body">No finished sessions in this period. Complete a practice session to see your ratings by topic.</p>
                @endforelse
            </section>
        </div>
        <section class="portal-section">
            <x-portal.section-title icon="calendar-days" title="Outcomes by round" action="Interview history" :href="$history"/>
            <div class="readiness-body">
                @forelse ($outcomes['rounds'] as $round => $row)
                    <article class="readiness-round">
                        <h3>Round {{ $round }}</h3>
                        <dl>
                            @foreach (['past' => 'Past bookings', 'reflected' => 'Reflections', 'advanced' => 'Later round booked', 'offers' => 'First offers'] as $key => $label)
                                <div><dt>{{ $label }}</dt><dd>{{ $row[$key] }}</dd></div>
                            @endforeach
                        </dl>
                    </article>
                @empty
                    <p>No eligible interviews ended in this period. Your round history will appear here after a booked interview ends.</p>
                @endforelse
                @if ($outcomes['latest'])
                    <small>Includes past bookings you can still access, excluding cancellations and declines. Booking counts do not confirm attendance. A later round must be booked for the same job and application or contact. Each first offer counts once against the last round that ended before it.</small>
                    <a class="em-link" href="{{ route('interviews.follow-up', $outcomes['latest']) }}">Review latest interview →</a>
                @endif
            </div>
        </section>
    </div>
</x-employer.layout>

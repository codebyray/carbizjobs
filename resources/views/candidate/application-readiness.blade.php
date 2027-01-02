@php
    use App\Services\RecruitingAnalytics;
    $metrics = ['responses' => 'Responses', 'invites' => 'Invitations', 'bookings' => 'Bookings', 'letters' => 'Cover letters'];
@endphp
<x-employer.layout title="Application readiness">
    <div class="analytics platform-analytics materials-report">
        <div class="em-heading">
            <div>
                <h1>Application readiness</h1>
                <p>{{ $start->format('M j, Y') }} – {{ $end->format('M j, Y') }} Eastern · Only visible to you</p>
            </div>
            <nav class="analytics-period" aria-label="Reporting period">
                @foreach ([7, 30, 90] as $length)
                    <a href="{{ route('candidate.applications.readiness', ['days' => $length]) }}" @if ($days === $length) aria-current="page" @endif>{{ $length }} days</a>
                @endforeach
            </nav>
        </div>

        <section class="em-card materials-library">
            <div>
                <h2>Before you apply</h2>
                <p>{{ $default ? 'Default resume · '.$default : 'No default resume selected' }}</p>
                @if ($outdated)
                    <span class="em-badge pending">{{ $outdated }} {{ Str::plural('PDF', $outdated) }} to review</span>
                @endif
                <p>Choose a resume or write a summary. Quick Apply checks required answers before you send.</p>
            </div>
            <div class="em-row">
                <a class="em-btn compact" href="{{ route('candidate.resumes.index') }}">My resumes</a>
                <a class="em-btn compact" href="{{ route('candidate.letters.index') }}">Cover letters</a>
                @can('jobs.view')
                    <a class="em-btn compact primary" href="{{ route('candidate.resumes.match') }}">Match a job</a>
                @endcan
            </div>
        </section>

        @if ($counts['sent'])
            <div class="em-heading">
                <h2>Quick Apply performance · {{ $counts['sent'] }} sent</h2>
                <a class="em-link" href="{{ route('candidate.submissions.index') }}">Submitted applications →</a>
            </div>
            <dl class="analytics-metrics">
                @foreach (['responses' => ['envelope', 'Response rate'], 'invites' => ['calendar-days', 'Interview invite rate'], 'bookings' => ['calendar', 'Interview booking rate'], 'letters' => ['document-text', 'Cover letter use']] as $key => [$icon, $title])
                    @php($total = $key === 'responses' ? $counts['eligible'] : $counts['sent'])
                    <div class="revenue-total">
                        <dt><flux:icon :icon="$icon" class="size-5"/> {{ $title }}</dt>
                        <dd><strong>{{ RecruitingAnalytics::rate($counts[$key], $total) }}</strong></dd>
                        <dd><small>{{ $counts[$key] }} of {{ $total }} {{ $key === 'responses' ? 'eligible' : 'sent' }}</small></dd>
                    </div>
                @endforeach
            </dl>
            @foreach ([['Resume versions', $versions, true], ['Cover letter use', $letters, false]] as [$title, $rows, $byResume])
                <section class="em-card materials-results">
                    <h2>{{ $title }}</h2>
                    <table aria-label="{{ $title }}">
                        <thead>
                            <tr>
                                <th scope="col">{{ $byResume ? 'Submitted version' : 'Application' }}</th>
                                <th scope="col">Sent</th>
                                @foreach ($metrics as $key => $label)
                                    @if ($byResume || $key !== 'letters')<th scope="col">{{ $label }}</th>@endif
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $index => $row)
                                <tr>
                                    <th scope="row">
                                        @if ($byResume)
                                            {{ $row['label'] }}
                                            @if ($row['uploaded'])<small>Saved {{ $row['uploaded']->format('M j, Y · g:i A T') }}</small>@endif
                                            <a class="em-link" href="{{ route('candidate.submissions.show', $row['latest']) }}">Latest submission #{{ $row['latest'] }} →</a>
                                        @else
                                            {{ $index === 'with' ? 'With a letter' : 'Without a letter' }}
                                        @endif
                                    </th>
                                    <td data-label="Sent">{{ $row['sent'] }}</td>
                                    @foreach ($metrics as $key => $label)
                                        @continue(!$byResume && $key === 'letters')
                                        @php($total = $key === 'responses' ? $row['eligible'] : $row['sent'])
                                        <td data-label="{{ $label }}">
                                            {{ RecruitingAnalytics::rate($row[$key], $total) }}
                                            @if ($total)<small>{{ $row[$key] }} of {{ $total }}</small>@endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if ($byResume)
                        <p>Replacing a file creates a separate version. Earlier attachments without a recorded version appear together.</p>
                    @else
                        <p>Any submitted letter counts, including one typed directly into Quick Apply. Differences can reflect job mix, timing or small samples. They don’t show what caused a response.</p>
                    @endif
                </section>
            @endforeach
            <details class="em-card materials-guide">
                <summary>How these rates work</summary>
                <p>We count Quick Apply submissions sent during this period. External applications, general applications and private tracker entries stay separate.</p>
                <p>A response is an employer update, interview invitation, offer or decision. Views alone don’t count. We exclude applications withdrawn before a response from the response rate and ignore activity after withdrawal.</p>
                <p>Other rates use all submissions. A booking means an interview was confirmed at least once, even if later canceled. It doesn’t indicate attendance. Each application counts once per measure. A dash means there are no eligible submissions.</p>
            </details>
        @else
            <section class="em-card em-empty mb-5">
                <h2>No Quick Apply submissions in this period</h2>
                <p>Once you apply, compare responses, interview invitations and bookings by resume version and cover letter use here.</p>
                <a class="em-link" href="{{ route('jobs.index') }}">Find jobs →</a>
            </section>
        @endif

        @if ($recommendations)
            <section class="em-card materials-actions">
                <h2>Recommended next steps</h2>
                @foreach ($recommendations as [$title, $reason, $url])
                    <div>
                        <a href="{{ $url }}" class="em-link">{{ $title }} →</a>
                        <p>{{ $reason }}</p>
                    </div>
                @endforeach
            </section>
        @endif
        <a class="em-link" href="{{ route('candidate.insights.index', ['days' => $days]) }}">Job search insights →</a>
    </div>
</x-employer.layout>

@php
    use App\Services\SkillGapAnalysis;
@endphp
<x-employer.layout title="Skills gap">
    <div class="em-heading">
        <div>
            <h1>Skills gap analysis</h1>
            <p>Compare your experience with open jobs and see which skills could help you move into a new role.</p>
        </div>
        <div class="em-row">
            @can('profile.own.view')
                <a class="em-btn compact" href="{{ route('candidate.development.index', ['role' => $selected]) }}"><flux:icon.flag class="size-4"/> Career development</a>
                <a class="em-btn compact" href="{{ route('candidate.certifications.index') }}"><flux:icon.academic-cap class="size-4"/> Certifications</a>
            @endcan
            <a class="em-btn compact" href="{{ route('candidate.recommendations.preferences') }}"><flux:icon.adjustments-horizontal class="size-4"/> Job preferences</a>
        </div>
    </div>

    <form class="em-card em-fields gap-selector" method="GET" action="{{ route('candidate.skills-gap') }}">
        <label>Target role
            <select name="role" required>
                <option value="" disabled @selected(! $role)>Choose a role</option>
                @foreach ($guides as $guide)
                    <optgroup label="{{ $guide['name'] }}">
                        @foreach ($guide['roles'] as $key => $option)
                            <option value="{{ $key }}" @selected($key === $selected)>{{ $option['title'] }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </label>
        @if ($filtered)
            <label>Location and workplace
                <select name="scope">
                    <option value="preferred" @selected(! $anywhere)>Use my job preferences</option>
                    <option value="all" @selected($anywhere)>All US openings</option>
                </select>
            </label>
        @endif
        <button class="em-btn primary" @disabled(! $guides)><flux:icon.chart-bar class="size-5"/> Analyze role</button>
        <span class="gap-private"><flux:icon.lock-closed class="size-4"/> Only you can see this analysis</span>
    </form>
    @if (! $role)
        <section class="em-card em-empty">
            <flux:icon.map/>
            <h2>{{ $guides ? 'Which job would you like next?' : 'No career guides available yet' }}</h2>
            @if ($guides)
                <p>Choose a target role above or explore the career paths to find a starting point.</p>
                <a class="em-link" href="{{ route('careers.index') }}">Explore career paths →</a>
            @else
                <a class="em-link" href="{{ route('jobs.index') }}">Browse jobs →</a>
            @endif
        </section>
    @else
        <div class="gap-report" x-data="skillGap(@js($scenarios))">
            <div class="gap-overview">
                <section class="portal-section">
                    <header class="portal-section-title">
                        <h2><flux:icon.arrow-trending-up class="size-5"/> {{ $role['title'] }}</h2>
                        <a class="em-link" href="{{ route('careers.show', $role['department']) }}#{{ $selected }}">Career path →</a>
                    </header>
                    <div class="gap-body">
                        <h3>Your experience</h3>
                        <p>{{ $years === null ? 'Years of experience not entered' : $years.' '.Str::plural('year', $years).' of experience' }}
                            · <a class="em-link" href="{{ route('candidate.recommendations.preferences') }}">Update preferences</a></p>
                        @if ($strengths)
                            <div class="gap-tags">
                                @foreach ($strengths as $item)
                                    <span><flux:icon.check-circle class="size-4"/> {{ $item['label'] }}</span>
                                @endforeach
                            </div>
                        @else
                            <p>Add your specialties and current credentials to highlight relevant strengths here.</p>
                        @endif
                        <h3>Skills and training to explore</h3>
                        <p>{{ $role['experience'] }}</p>
                        @if (empty($role['ase']))
                            <p>{{ $role['training'] }}</p>
                        @else
                            <p>See the <a class="em-link" href="{{ route('careers.show', $role['department']) }}#{{ $selected }}">career guide</a> for ASE test topics and training options.</p>
                        @endif
                        <p><a class="em-link" href="{{ route('training.index', ['specialty' => $role['category']->slug]) }}">Find training for {{ $role['category']->name }} →</a></p>
                        @if ($ideas)
                            <ul class="gap-ideas">
                                @foreach (array_slice($ideas, 0, 6) as $idea)
                                    <li>
                                        <span>{{ $idea['label'] }}</span>
                                        <small>{{ $idea['mentions'] ? 'In '.$idea['mentions'].' '.Str::plural('job', $idea['mentions']) : 'Career guide' }}</small>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        <details class="gap-note">
                            <summary>How we compare your qualifications</summary>
                            <p>We compare whole entries in your job preferences and current certifications enabled for matching.
                                @can('profile.own.view') Comma-separated skills and specialties from your professional profile also help identify strengths. @endcan
                                A missing entry may just mean you haven’t added it. Only explicitly required qualifications and minimum experience count. Preferred items and shop descriptions are suggestions.</p>
                        </details>
                    </div>
                </section>
                <section class="portal-section" id="gap-preview">
                    <header class="portal-section-title">
                        <h2><flux:icon.sparkles class="size-5"/> {{ $scenarios ? 'What if you added…' : 'Requirements check' }}</h2>
                        @if ($scenarios)
                            <button type="button" class="em-link text-sm" @click="reset()">Reset</button>
                        @endif
                    </header>
                    <div class="gap-body em-fields">
                        @if ($scenarios)
                            <p>Choose a qualification or experience level to see which other openings could match. Your saved qualifications won’t change.</p>
                            @if ($required)
                                <fieldset>
                                    <legend>Required qualifications to review</legend>
                                    <div class="gap-choices">
                                        @foreach ($required as $key => $item)
                                            <label class="em-check">
                                                <input type="checkbox" x-model="selected" value="{{ $key }}">
                                                <span>{{ $item['label'] }}</span>
                                                <small>{{ $item['required'] }} {{ Str::plural('job', $item['required']) }}</small>
                                            </label>
                                        @endforeach
                                    </div>
                                </fieldset>
                            @endif
                            @if ($experience)
                                <label>Total experience
                                    <select x-model="years" id="preview-years">
                                        <option value="">Keep current experience</option>
                                        @foreach ($experience as $minimum)
                                            <option value="{{ $minimum }}">{{ $minimum }} {{ Str::plural('year', $minimum) }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            @endif
                            <div class="gap-impact" aria-live="polite">
                                <strong x-text="additional">0</strong>
                                <span>additional <span x-text="additional === 1 ? 'job' : 'jobs'">jobs</span> would match the listed requirements</span>
                            </div>
                            <a x-cloak x-show="additional" class="em-btn primary" href="#gap-jobs" @click="filter = 'additional'">See additional jobs <flux:icon.arrow-down class="size-4"/></a>
                            <p class="text-sm">Each job counts once you meet all its required qualifications and minimum years of experience. This preview doesn’t determine eligibility.</p>
                        @else
                            <p>{{ $counts['match'] ? 'Your answers match the listed requirements for each opening we can assess here.' : 'We need openings with required qualifications or minimum experience to preview additional matches.' }}</p>
                            <p>Try another role or revisit this page when new jobs are posted.</p>
                            <a href="{{ route('careers.index') }}" class="em-link">Explore other career paths →</a>
                        @endif
                    </div>
                </section>
            </div>
            <section class="portal-section" id="gap-jobs">
                <header class="portal-section-title">
                    <h2><flux:icon.briefcase class="size-5"/> {{ $role['category']->name }} openings</h2>
                    <a class="em-link" href="{{ App\Support\JobSearch::url(['category' => $role['category']->slug]) }}">Browse category →</a>
                </header>
                <div class="gap-body">
                    <p>Comparing up to {{ SkillGapAnalysis::LIMIT }} recent direct listings {{ $area->summary ?: 'across the US' }}{{ $workplace ? ' · '.($workplace === 'onsite' ? 'On-site' : ucfirst($workplace)) : '' }}.
                        Tracked and hidden jobs are excluded. If a job has no structured requirements, check the full listing.</p>
                    @if ($area->hint)<p>{{ $area->hint }}</p>@endif
                    @if ($openings)
                        <div class="gap-filter" aria-label="Filter openings" role="group">
                            @foreach (['all' => 'All', 'match' => 'Matches now', 'review' => 'To review', 'unknown' => 'Not enough data'] as $key => $label)
                                <button type="button" @click="filter = '{{ $key }}'" :aria-pressed="filter === '{{ $key }}'">
                                    {{ $label }} · {{ $counts[$key] ?? count($openings) }}
                                </button>
                            @endforeach
                            @if ($scenarios)
                                <button x-cloak x-show="additional || filter === 'additional'" type="button" @click="filter = 'additional'" :aria-pressed="filter === 'additional'">Additional · <span x-text="additional"></span></button>
                            @endif
                        </div>
                        <p x-cloak x-show="filter !== 'all' && !(filter === 'additional' ? additional : @js($counts)[filter])">No openings in this group. Choose another filter.</p>
                    @else
                        <h3>No openings to compare yet</h3>
                        <p>Try another role{{ $filtered && ! $anywhere ? ' or select All US openings' : '' }}. You can still use the career guide to plan your next step.</p>
                    @endif
                </div>
                @foreach ($openings as $opening)
                    @php
                        $job = $opening['job'];
                        $status = $opening['status'];
                        $location = $job->workplace === App\Enums\Workplace::Remote ? 'Remote · '.implode(', ', $job->eligible_states ?: ['US']) : implode(', ', array_filter([$job->city, $job->state_code]));
                    @endphp
                    <article class="gap-opening" x-show="filter === 'all' || filter === '{{ $status }}' || (filter === 'additional' && projected({{ $job->id }}))">
                        <div>
                            <a class="em-link" href="{{ $job->publicUrl() }}">{{ $job->title }}</a>
                            <p>{{ $job->publicCompanyName() }} · {{ $location }}</p>
                            @if ($opening['met'])<p class="gap-met">Matches · {{ implode(', ', $opening['met']) }}</p>@endif
                            @if ($opening['missing'])<p class="gap-review">Review · {{ implode(', ', $opening['missing']) }}</p>@endif
                            @if ($opening['extras'])<p>Also mentioned · {{ implode(', ', $opening['extras']) }}</p>@endif
                        </div>
                        <div class="gap-status">
                            @if ($status === 'review')
                                <span class="em-badge active" x-cloak x-show="projected({{ $job->id }})">Matches in preview</span>
                                <a class="em-btn compact" href="#gap-preview" @click="preview({{ $job->id }})">Preview requirements</a>
                            @elseif ($status === 'match')
                                <span class="em-badge active">Matches now</span>
                            @else
                                <span class="em-badge draft">Not enough data</span>
                            @endif
                        </div>
                    </article>
                @endforeach
            </section>
        </div>
    @endif
</x-employer.layout>

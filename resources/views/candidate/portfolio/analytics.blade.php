<x-employer.layout title="Portfolio insights">
    <div class="analytics platform-analytics revenue">
        <a class="em-link" href="{{ route('candidate.portfolio.index') }}">← Project portfolio</a>
        <div class="em-heading mt-4">
            <div>
                <h1>Portfolio insights</h1>
                <p>{{ $start->format('M j, Y') }} – {{ $end->format('M j, Y') }} UTC · Only visible to you</p>
            </div>
            <nav class="analytics-period" aria-label="Reporting period">
                @foreach ([7, 30, 90] as $length)
                    <a href="{{ route('candidate.portfolio.analytics', ['days' => $length]) }}" @if ($days === $length) aria-current="page" @endif>{{ $length }} days</a>
                @endforeach
            </nav>
        </div>
        @if ($projects->isEmpty())
            <section class="em-card em-empty">
                <flux:icon.photo class="size-8"/>
                <h2>Start with a project</h2>
                <p>Share a work sample to see how often people view your work and enlarge your photos.</p>
                @can('profile.own.update')
                    <a class="em-btn primary" href="{{ route('candidate.portfolio.create') }}">Add project <flux:icon.plus class="size-4"/></a>
                @endcan
            </section>
        @else
            @if (!$shared || $projects->every(fn ($project) => $project->held || $project->visibility === 'private'))
                <p class="em-card mb-5 p-5 text-sm">Your projects are private. Earlier views are still included.
                    <a class="em-link" href="{{ route($shared ? 'candidate.portfolio.index' : 'candidate.profile.edit') }}">Review visibility →</a>
                </p>
            @elseif (!$series['views']['total'])
                <p class="em-card mb-5 p-5 text-sm">No views in this period. Try linking a relevant project the next time you use Quick Apply.</p>
            @endif
            <x-portfolio-activity :series="$series" :dates="$dates" :days="$days" :sources="$sources" :applications="$applications"/>
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.photo class="size-5"/> Project performance</h2>
                    <a class="em-link" href="{{ route('candidate.portfolio.index') }}">Manage projects →</a>
                </header>
                @foreach ($projects as $project)
                    @php($row = $stats->get($project->id))
                    <div class="grid items-center gap-4 border-b border-slate-200 px-5 py-4 last:border-0 md:grid-cols-2 dark:border-slate-700">
                        <div class="min-w-0 wrap-anywhere">
                            <a class="em-link" href="{{ route('candidate.portfolio.index') }}#project-{{ $project->id }}">{{ $project->title }}</a>
                            <p class="platform-context">{{ $project->held ? 'On hold' : ($shared ? \App\Models\PortfolioProject::AUDIENCES[$project->visibility] : 'Only me') }}</p>
                        </div>
                        <dl class="grid grid-cols-3 gap-2 text-sm">
                            @foreach (['views' => 'Views', 'employers' => 'Employer views', 'photos' => 'Photo enlargements'] as $metric => $label)
                                <div class="min-w-0 wrap-anywhere">
                                    <dt class="platform-context">{{ $label }}</dt>
                                    <dd class="text-lg font-bold">{{ number_format($row?->$metric ?? 0) }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>
                @endforeach
            </section>
            <p class="platform-context mt-4">Select a metric to compare the previous {{ $days }} days. Your own visits and previews are excluded. Views do not indicate a hiring decision.</p>
        @endif
    </div>
</x-employer.layout>

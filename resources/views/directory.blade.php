<x-board.layout>
    <x-slot:head>
        <x-board.meta :title="$title" :canonical="$canonical" :indexable="$indexable"
            :description="$title.'. Compare current openings posted directly by automotive employers, including pay, workplace and employment type.'" />
        @if ($indexable && config('app.public_indexing'))
            <script type="application/ld+json">{!! Illuminate\Support\Js::encode(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $breadcrumbs]) !!}</script>
        @endif
    </x-slot:head>

    <main class="regional">
        <section class="board-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
            <div class="board-wrap">
                <nav aria-label="Breadcrumb">
                    @foreach (array_slice($breadcrumbs, 0, -1) as $crumb)
                        @unless ($loop->first)<flux:icon.chevron-right class="size-3"/>@endunless
                        <a href="{{ $crumb['item'] }}">{{ $crumb['name'] }}</a>
                    @endforeach
                </nav>
                <h1>{{ $heading }}</h1>
                <p>{{ number_format($jobs->total()) }} {{ Str::plural('opening', $jobs->total()) }} posted directly by employers</p>
                <div class="flex flex-wrap gap-3">
                    <a class="board-button" href="{{ App\Support\JobSearch::url($filters) }}"><flux:icon.magnifying-glass class="size-4"/> Search all sources</a>
                    @if (auth()->guest() || auth()->user()->can(['candidate-portal', 'job-alerts.own.view', 'job-alerts.own.create']))
                        <a class="board-button regional-alert" href="{{ route('candidate.alerts.create', $filters) }}"><flux:icon.bell class="size-4"/> Get job alerts</a>
                    @endif
                </div>
            </div>
        </section>
        <div class="board-wrap regional-layout">
            <section aria-label="Current openings" class="min-w-0 space-y-4">
                @foreach ($jobs as $job)
                    <article class="regional-card" data-impression="search:{{ $job->id }}">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h2><a href="{{ $job->publicUrl() }}">{{ $job->title }}</a></h2>
                            <time datetime="{{ $job->published_at->toDateString() }}">{{ $job->published_at->format('M j') }}</time>
                        </div>
                        <p>{{ $job->publicCompanyName() }} · {{ $job->workplace === App\Enums\Workplace::Remote ? 'Remote · '.implode(', ', $job->eligible_states ?: ['US']) : $job->city.', '.$job->state_code }}</p>
                        @if (! $job->is_confidential && $job->employer->is_business_verified)<x-business-badge/>@endif
                        @if ($job->summary)<p>{{ Str::limit($job->summary, 180) }}</p>@endif
                        <div class="regional-tags">
                            <span>{{ $job->employmentType->name }}</span>
                            @if ($job->workplace !== App\Enums\Workplace::Remote)<span>{{ $job->workplace === App\Enums\Workplace::Hybrid ? 'Hybrid' : 'On-site' }}</span>@endif
                            @if ($pay = $job->payLabel())<span class="regional-pay">{{ $pay }}</span>@endif
                        </div>
                    </article>
                @endforeach
                {{ $jobs->links() }}
            </section>
            <aside class="space-y-4" aria-label="Explore more jobs">
                @foreach ($sections as $label => $links)
                    <section class="regional-card">
                        <h2>{{ $label }}</h2>
                        @foreach ($links as $url => $group)
                            <a class="regional-row" href="{{ $url }}">
                                {{ $group['label'] }}
                                <span>{{ number_format($group['count']) }} <span class="sr-only">openings</span><flux:icon.chevron-right class="size-4"/></span>
                            </a>
                        @endforeach
                    </section>
                @endforeach
                <section class="regional-card regional-hiring">
                    <h2>Hiring in your area?</h2>
                    <p>Reach local automotive professionals with a free job listing.</p>
                    <a href="{{ route('employers') }}" class="board-button mt-4">For Employers <flux:icon.arrow-right class="size-4"/></a>
                </section>
            </aside>
        </div>
    </main>
</x-board.layout>

<header class="listing-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
    <div class="board-wrap">
        <a href="{{ route('jobs.index') }}" class="listing-back"><flux:icon.arrow-left class="size-4"/> Browse all jobs</a>
        <div class="listing-heading">
            <div class="company-icon" aria-hidden="true">
                @if ($logo)
                    <img src="{{ $logo }}" alt="" width="82" height="82">
                @else
                    {{ $initials }}
                @endif
            </div>
            <div>
                <h1>{{ $job->title }}</h1>
                <div class="listing-byline">
                    @if ($companyUrl)
                        <a href="{{ $companyUrl }}">{{ $company }}</a>
                        @if ($job->employer->is_founding ?? false)<x-founding-badge/>@endif
                    @else
                        <span>{{ $company }}</span>
                    @endif
                    <span><flux:icon.map-pin class="size-4"/> {{ $location }}</span>
                </div>
            </div>
        </div>
        @unless ($demo)
            <a href="#job-actions" class="listing-jump">Jump to job actions ↓</a>
        @endunless
    </div>
</header>
@if ($companyUrl)<x-employer-trust :trust="$trust" :report-slug="$job->employer->profile_slug"/>@endif
<div class="board-wrap">
    <div class="listing-grid">
        <section class="listing-panel listing-overview">
            <h2>Job overview</h2>
            <dl class="listing-facts">
                <div>
                    <dt><flux:icon.briefcase class="size-4"/> Employment</dt>
                    <dd>{{ $job->employmentType->name }}</dd>
                </div>
                <div>
                    <dt><flux:icon.building-office class="size-4"/> Workplace</dt>
                    <dd>{{ $workplace }}</dd>
                </div>
                @if ($pay)
                    <div>
                        <dt><flux:icon.banknotes class="size-4"/> {{ ($job->program_type ?? null) && $job->pay_min_cents !== null ? 'Starting pay' : 'Pay' }}</dt>
                        <dd class="listing-salary">{{ $pay }}</dd>
                    </div>
                @endif
            </dl>
            @if ($kind === 'direct' && $job->category?->is_active && $job->category->department?->is_active)
                <a class="mt-4 inline-flex items-center gap-2 text-sm font-semibold text-blue-700 hover:underline"
                    href="{{ route('salaries.show', array_filter([$job->category->slug, $job->state ? Str::slug($job->state->name) : null])) }}">
                    <flux:icon.chart-bar class="size-4"/> {{ $job->category->name }} salary guide →
                </a>
                @if ($career = App\Support\CareerPaths::forCategory($job->category->slug))
                    <a class="mt-3 flex items-center gap-2 text-sm font-semibold text-blue-700 hover:underline" href="{{ $career }}">
                        <flux:icon.map class="size-4"/> Explore {{ $job->category->department->name }} career paths →
                    </a>
                    @if (auth()->user()?->can(['candidate-portal', 'jobs.view']))
                        <a class="mt-3 flex items-center gap-2 text-sm font-semibold text-blue-700 hover:underline"
                            href="{{ route('candidate.skills-gap', ['role' => $job->category->slug]) }}">
                            <flux:icon.arrow-trending-up class="size-4"/> Check my skills for this job category →
                        </a>
                    @endif
                @endif
            @endif
            @if ($fit)<x-job-match :fit="$fit" open/>@endif
            <div class="listing-description">
                @include('components.board.job-content')
                @if (! $job->summary && ! $job->description && $kind === 'direct')
                    <p>Visit the employer’s job page for the full description and requirements.</p>
                @endif
            </div>
        </section>

        <aside id="job-actions" class="listing-panel listing-actions" aria-label="Job actions">
            <h2>{{ $kind === 'direct' ? 'Direct listing' : 'Partner listing' }}</h2>
            <dl>
                @if ($job->published_at)
                    <div><dt>Posted</dt><dd>{{ $job->published_at->format('M j, Y') }}</dd></div>
                @endif
                @if ($kind === 'direct')
                    <div><dt>Closes</dt><dd>{{ $job->expires_at->format('M j, Y') }}</dd></div>
                @else
                    <div><dt>Source</dt><dd>{{ $job->source->attribution ?: $job->source->name }}</dd></div>
                @endif
            </dl>
            @include('components.board.job-actions')
            @if ($companyUrl && !$demo)
                <x-board.express-interest :company="$job->employer" :job="$job"/>
                <x-board.ask-employer :company="$job->employer" :job="$job"/>
            @endif
            @if (isset($job->is_saved))
                @can($job->is_saved ? 'jobs.saved.delete' : 'jobs.saved.create')
                    <form action="{{ route('candidate.bookmark', [$kind, $job->id, 'school' => $via === 'school' ? request()->query('school') : null]) }}" method="POST">
                        @csrf @method($job->is_saved ? 'DELETE' : 'PUT')
                        <input type="hidden" name="return_to" value="listing">
                        <input type="hidden" name="via" value="{{ $via }}">
                        <x-board.save-button :saved="$job->is_saved" :label="$saveLabel" type="submit"/>
                    </form>
                @endcan
            @elseif (auth()->guest())
                <a class="job-action" href="{{ route('login') }}"><flux:icon.bookmark class="size-4"/>Sign in to save jobs</a>
            @endif
            @if (auth()->user()?->can(['candidate-portal', 'applications.own.view']))
                <a class="job-action" href="{{ route('candidate.applications.track', [$kind, $job->id]) }}" rel="nofollow">
                    <flux:icon.clipboard-document-list class="size-4"/> Track application
                </a>
            @endif
            @if (! $demo && in_array($kind, ['direct', 'partner'], true) && auth()->user()?->can(['candidate-portal', 'jobs.view', 'profile.own.view']))
                <a class="job-action" href="{{ route('candidate.resumes.match', ['job' => $kind.'-'.$job->id]) }}" rel="nofollow">
                    <flux:icon.document-text class="size-4"/> Match my resume
                </a>
                @can('profile.own.update')
                    <a class="job-action" href="{{ route('candidate.letters.create', ['job' => $kind.'-'.$job->id]) }}" rel="nofollow">
                        <flux:icon.pencil-square class="size-4"/> Write cover letter
                    </a>
                @endcan
            @endif
            <x-board.compare-button :job="$job" :kind="$kind" class="job-action"/>
            <div class="listing-share">
                <a class="job-action" href="{{ $job->publicUrl() }}" data-copy-job><flux:icon.link class="size-4"/> Copy link</a>
                @if (isset($job->is_saved))
                    <a class="job-action" href="{{ route('candidate.saved') }}"><flux:icon.bookmark-square class="size-4"/> View saved jobs</a>
                @endif
            </div>
            @if ($kind === 'direct' && !$job->is_confidential && !$job->previewOnly())
                <button type="button" class="job-action" data-share-job="{{ $job->publicUrl('shared') }}" data-title="{{ $job->title }} · {{ $company }}">
                    <flux:icon.share class="size-4"/> Share job
                </button>
            @endif
            <x-board.report-link :job="$job" :kind="$kind"/>
        </aside>

        <div class="listing-secondary">
            @if ($companyUrl)
                <section class="listing-panel">
                    <h2>About {{ $company }}</h2>
                    @if ($job->employer->description)
                        <p class="whitespace-pre-line">{{ Str::limit($job->employer->description, 360) }}</p>
                    @endif
                    <div class="listing-company-actions">
                        <a href="{{ $companyUrl }}">View company and open positions →</a>
                        @if (\App\Models\EmployerFaq::publishedFor($job->employer)->exists())
                            <a href="{{ $companyUrl }}#faqs">Employer FAQs →</a>
                        @endif
                        <x-board.follow :company="$job->employer" from="listing" :job-id="$job->id"/>
                    </div>
                </section>
            @endif
            {{ $slot }}
        </div>
    </div>
</div>

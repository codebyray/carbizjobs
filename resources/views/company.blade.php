@php($workplaces = App\Support\WorkplaceProfile::profiles($company, $photos))
<x-board.layout>
    <x-slot:head>
        <x-board.meta :title="$title" :description="$description" :canonical="$canonical" :indexable="$indexable" :image="$company->coverUrl()" />
    </x-slot:head>

    <main class="careers">
        @if ($preview)
            <div class="board-wrap careers-preview">
                <a class="board-clear" href="{{ route('employer.companies.index') }}">← Companies</a>
                <span>Private preview · Only live, non-confidential jobs appear here.</span>
            </div>
        @endif
        <header class="careers-banner">
            <img class="careers-cover" src="{{ $company->coverUrl() ?? asset('images/automotive.webp') }}" alt="" fetchpriority="high">
            <div class="board-wrap">
                <x-employer.logo :company="$company"/>
                <div class="careers-identity">
                    <div class="careers-eyebrow">Careers at</div>
                    <h1>{{ $company->name }}</h1>
                    <div class="careers-facts">
                        @if ($company->is_founding ?? false)<x-founding-badge/>@endif
                        @if ($company->business_type)
                            <span><flux:icon.building-office class="size-4"/>{{ $company->business_type->label() }}</span>
                        @endif
                        @if ($location)
                            <span><flux:icon.map-pin class="size-4"/>{{ $location }}</span>
                        @endif
                        @if ($website)
                            <a href="{{ $website }}" rel="noopener noreferrer nofollow ugc" target="_blank">Company website <flux:icon.arrow-up-right class="size-4"/></a>
                        @endif
                    </div>
                </div>
                @unless ($preview)
                    <div class="careers-company-actions">
                        <x-board.company-compare-button :company="$company"/>
                        <x-board.save-employer :company="$company" from="profile" :saved="(bool) \App\Models\SavedEmployer::savedIds(auth()->user(), [$company->id])"/>
                        <x-board.follow :company="$company" from="profile"/>
                        <x-board.express-interest :company="$company"/>
                        <x-board.ask-employer :company="$company"/>
                    </div>
                @endunless
            </div>
        </header>
        <x-employer-trust :trust="$trust" :report-slug="$preview ? null : $company->profile_slug"/>
        <div class="careers-tools">
            <div class="board-wrap">
                <nav aria-label="Company profile">
                    <a href="#openings"><span class="hidden sm:inline">Open positions</span><span class="sm:hidden">Jobs</span> <span class="careers-count">{{ $jobs->total() }}</span></a>
                    @if ($events->whereNotNull('visit_type')->isNotEmpty())<a href="#visits">Tours &amp; visits</a>@endif
                    @if ($faqs->isNotEmpty())<a href="#faqs">FAQs</a>@endif
                    @if ($reputation)
                        <a href="#hiring-ratings"><flux:icon.star variant="solid" class="size-4 text-amber-500"/> {{ number_format($reputation['categories']['overall']['average'], 1) }} · Hiring ratings</a>
                    @endif
                    @if ($company->description || $company->culture)<a href="#about">About</a>@endif
                    @if ($benefits->isNotEmpty())<a href="#benefits">Benefits</a>@endif
                    @if ($company->career_growth)<a href="#growth">Career growth</a>@endif
                    @if ($workplaces)<a href="#facilities">Workplace</a>@endif
                    @if ($company->career_locations)<a href="#locations">Locations</a>@endif
                    @if ($photos || $video)<a href="#workplace">Inside the company</a>@endif
                </nav>
                @unless ($preview)
                    <a class="careers-share" href="{{ $company->publicUrl() }}" data-copy-profile aria-label="Copy career page link" title="Copy career page link">
                        <flux:icon.link class="size-4"/><span>Copy link</span>
                    </a>
                @endunless
            </div>
        </div>
        <div class="board-wrap careers-body">
            <div class="min-w-0">
                @if ($photos || $video)
                    @include('career-media')
                @endif
                @foreach (['visits' => $events->whereNotNull('visit_type'), 'events' => $events->whereNull('visit_type')] as $section => $sessions)
                    @continue($sessions->isEmpty())
                    <section id="{{ $section }}" class="mb-6">
                        <h2>{{ $section === 'visits' ? 'Shop tours and workplace visits' : 'Upcoming hiring events' }}</h2>
                        @foreach ($sessions as $event)
                            <a class="careers-opening" href="{{ $event->publicUrl() }}">
                                <div>
                                    @if ($event->visit_type)
                                        <div class="mb-2 text-sm font-semibold text-blue-700">{{ $event->visitLabel() }} · {{ $event->registrationLabel() }}</div>
                                    @endif
                                    <h3>{{ $event->title }}</h3>
                                    <div class="careers-facts">
                                        <span><flux:icon.calendar-days class="size-4"/> {{ $event->schedule() }}</span>
                                        <span><flux:icon.map-pin class="size-4"/> {{ $event->location() }}</span>
                                    </div>
                                </div>
                                <flux:icon.arrow-right class="size-5 text-blue-600"/>
                            </a>
                        @endforeach
                    </section>
                @endforeach
                @if ($canApply)
                    <section class="mb-5 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-blue-100 bg-blue-50 p-5">
                        <div class="min-w-0 flex-1 basis-64">
                            <h2>Interested in future roles?</h2>
                            <p class="mt-1 text-sm">Send a general application. You can also join our talent community for future openings.</p>
                        </div>
                        <a class="board-button" href="{{ route('candidate.general.create', $company->profile_slug) }}" rel="nofollow">
                            <flux:icon.paper-airplane class="size-4"/> General application
                        </a>
                    </section>
                @endif
                <section id="openings" aria-labelledby="openings-heading">
                    <div class="careers-opening-title">
                        <h2 id="openings-heading">Open positions</h2>
                        @if ($places->count() > 1 || $place)
                            <form method="GET" action="{{ $preview ? route('employer.companies.preview', $company) : $company->publicUrl() }}#openings">
                                <select name="place" aria-label="Job location">
                                    <option value="">All locations</option>
                                    @foreach ($places->keys() as $city)
                                        <option value="{{ $city }}" @selected($place === $city)>{{ $city }}</option>
                                    @endforeach
                                </select>
                                <button class="board-button" type="submit">Filter</button>
                            </form>
                        @endif
                    </div>
                    @forelse ($jobs as $job)
                        <a class="careers-opening" @unless ($preview) data-impression="company:{{ $job->id }}" @endunless href="{{ $job->publicUrl($preview ? null : 'company') }}">
                            <div>
                                <h3>{{ $job->title }}</h3>
                                <div class="careers-facts">
                                    <span><flux:icon.map-pin class="size-4"/>{{ $job->workplace === App\Enums\Workplace::Remote ? 'Remote · '.implode(', ', $job->eligible_states ?: ['US']) : $job->city.', '.$job->state_code }}</span>
                                    <span><flux:icon.briefcase class="size-4"/>{{ $job->employmentType->name }}</span>
                                    @if ($job->workplace === App\Enums\Workplace::Hybrid)<span>Hybrid</span>@endif
                                </div>
                                @if ($pay = $job->payLabel())<span class="careers-pay">{{ $pay }}</span>@endif
                            </div>
                            <div class="careers-posted">
                                <time datetime="{{ $job->published_at->toDateString() }}">{{ $job->published_at->format('M j') }}</time>
                                <flux:icon.arrow-right class="size-5"/>
                            </div>
                        </a>
                    @empty
                        <div class="careers-empty">
                            <flux:icon.briefcase class="size-7"/>
                            <h3>No open positions right now</h3>
                            @if ($preview)
                                <p>Approved openings that show your company name will appear here.</p>
                            @else
                                <p>Follow {{ $company->name }} to get alerts when new jobs are posted.</p>
                                <a class="board-clear" href="{{ route('jobs.index') }}">Browse all jobs →</a>
                            @endif
                        </div>
                    @endforelse
                    {{ $jobs->fragment('openings')->links('pagination::tailwind') }}
                </section>
                @if ($faqs->isNotEmpty())
                    @include('employer-faqs')
                @endif
                <x-workplace-profiles :profiles="$workplaces"/>
                @if ($reputation)
                    <section id="hiring-ratings" class="mt-6" aria-label="Candidate hiring ratings">
                        <x-employer-reputation :summary="$reputation"/>
                        @unless ($preview)
                            <a class="board-clear mt-3 inline-flex items-center gap-2 text-sm" rel="nofollow" href="{{ route('disputes.ratings.index', ['company' => $company->id]) }}"><flux:icon.flag class="size-4"/> Report a ratings concern</a>
                        @endunless
                    </section>
                @endif
            </div>
            @if ($company->description || $company->culture || $benefits->isNotEmpty() || $company->career_growth || $company->career_locations)
                <aside class="careers-info">
                    @if ($company->description || $company->culture)
                        <section id="about">
                            @if ($company->description)
                                <h2>About us</h2>
                                <p>{{ $company->description }}</p>
                            @endif
                            @if ($company->culture)
                                <h2>Working here</h2>
                                <p>{{ $company->culture }}</p>
                            @endif
                        </section>
                    @endif
                    @if ($benefits->isNotEmpty())
                        <section id="benefits">
                            <h2>Benefits</h2>
                            <ul>
                                @foreach ($benefits as $benefit)
                                    <li><flux:icon.check-circle class="size-5"/>{{ $benefit }}</li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                    @if ($company->career_growth)
                        <section id="growth">
                            <h2>Career growth</h2>
                            <p>{{ $company->career_growth }}</p>
                        </section>
                    @endif
                    @if ($company->career_locations)
                        <section id="locations">
                            <h2>Work locations</h2>
                            <ul>
                                @foreach ($company->career_locations as $site)
                                    @php($city = $site['city'].', '.$site['state'])
                                    <li>
                                        <flux:icon.map-pin class="size-5"/>
                                        <div>
                                            <strong>{{ $site['name'] }}</strong>
                                            <p>{{ $city }}</p>
                                            @if ($places->has($city) && $place !== $city)
                                                <a class="board-clear text-sm" href="{{ ($preview ? route('employer.companies.preview', $company) : $company->publicUrl()).'?'.http_build_query(['place' => $city]) }}#openings">Jobs in {{ $site['city'] }} →</a>
                                            @endif
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                </aside>
            @endif
        </div>
    </main>
</x-board.layout>

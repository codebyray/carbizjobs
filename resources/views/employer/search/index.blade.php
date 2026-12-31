@php
    use App\Actions\SearchCandidates;
    use App\Models\CandidateProfile;
    $company = $tools->company;
    $bulk = $tools->allows('bulk_actions');
    $shortlists = route('employer.shortlists.index', ['company' => $company?->id]);
@endphp
<x-employer.layout title="Candidate search">
    <div class="em-heading">
        <div>
            <h1>Candidate search</h1>
            <p>Find automotive professionals by specialty, credentials and career interests.</p>
        </div>
        <a class="em-btn primary" href="{{ $shortlists }}"><flux:icon.bookmark-square class="size-4"/> Candidate shortlists</a>
    </div>
    <div class="em-row mb-5 justify-between">
        @include('employer.search.company', ['action' => route('employer.search.index'), 'keep' => $filters ?? []])
        <a class="em-link text-sm" href="{{ route('candidates.index') }}">Browse public directory →</a>
    </div>
    @if (! $tools->allows('advanced_search'))
        <section class="em-card em-empty">
            <flux:icon.lock-closed class="size-7"/>
            @if ($company)
                <h2>Advanced search is outside this company’s plan</h2>
                <p>Choose a plan with advanced search to combine professional filters and save searches.</p>
                @if (auth()->user()->can(['subscription.own.view','company.own.view']))
                    <a class="em-btn primary" href="{{ route('employer.plan', ['company' => $company->id]) }}">Compare plans</a>
                @endif
            @else
                <h2>An approved company is required</h2>
                <p>Company owners can search once their business has been approved.</p>
                @can('company.own.view')
                    <a class="em-btn primary" href="{{ route('employer.companies.index') }}">Manage companies</a>
                @endcan
            @endif
        </section>
    @else
        @include('employer.search.saved')
        <div class="talent-layout" x-data="{ filtersOpen: false }">
            <button type="button" class="em-btn talent-toggle mb-4" aria-controls="talent-search" :aria-expanded="filtersOpen" @click="filtersOpen = !filtersOpen">
                <flux:icon.adjustments-horizontal class="size-4"/> <span x-text="filtersOpen ? 'Hide filters' : 'Search filters'">Search filters</span>
                @if ($count = count(Arr::except($filters, 'sort'))) ({{ $count }}) @endif
            </button>
            <form class="em-card em-fields talent-filters" action="{{ route('employer.search.index') }}" method="get" role="search" id="talent-search" :class="{ 'is-open': filtersOpen }">
                <input type="hidden" name="company" value="{{ $company->id }}">
                <div class="em-row justify-between">
                    <button class="em-btn primary compact"><flux:icon.magnifying-glass class="size-4"/> Search</button>
                    <a class="em-link" href="{{ route('employer.search.index', ['company' => $company->id]) }}">Reset</a>
                </div>
                <label>Keywords
                    <input type="search" name="q" maxlength="100" placeholder="Name, role or keyword" value="{{ $filters['q'] ?? '' }}">
                </label>
                <div class="em-pair">
                    <label>City<input type="text" name="city" maxlength="80" value="{{ $filters['city'] ?? '' }}"></label>
                    <label>State
                        <select name="state">
                            <option value="">All states</option>
                            @foreach ($states as $code => $name)
                                <option value="{{ $code }}" @selected(strtoupper($filters['state'] ?? '') === $code)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <p class="text-sm">Separate up to five terms per field with commas. All terms must match.</p>
                @foreach (SearchCandidates::FIELDS as $key => $label)
                    <label>{{ $label }}
                        <input type="search" name="{{ $key }}" maxlength="100" value="{{ $filters[$key] ?? '' }}"
                               placeholder="{{ ['skills'=>'Diagnostics, electrical', 'specialties'=>'Diesel', 'credentials'=>'ASE', 'target_roles'=>'Service advisor'][$key] }}">
                    </label>
                    @if ($key === 'credentials')
                        <div>
                            <label class="em-check"><input type="checkbox" name="reviewed" value="1" @checked($filters['reviewed'] ?? false)> Document reviewed only</label>
                            <small>Enter exact ASE codes above (A5, L1), or leave blank for any reviewed ASE document.</small>
                        </div>
                    @endif
                @endforeach
                @foreach (['availability' => ['Availability', CandidateProfile::AVAILABILITY], 'workplace' => ['Work preference', CandidateProfile::WORKPLACES], 'updated' => ['Profile updated', [7=>'Last 7 days', 30=>'Last 30 days', 90=>'Last 90 days']]] as $key => [$label, $options])
                    <label>{{ $label }}
                        <select name="{{ $key }}">
                            <option value="">Any</option>
                            @foreach ($options as $value => $text)
                                <option value="{{ $value }}" @selected(($filters[$key] ?? '') == $value)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
                <label class="em-check"><input type="checkbox" name="contactable" value="1" @checked($filters['contactable'] ?? false)> Accepting your contact requests</label>
                <label class="em-check"><input type="checkbox" name="unsaved" value="1" @checked($filters['unsaved'] ?? false)> Hide candidates already saved</label>
                <button class="em-btn primary"><flux:icon.magnifying-glass class="size-4"/> Search candidates</button>
            </form>
            <div class="min-w-0">
                <section class="portal-section" x-data="{ picked: [] }">
                    <header class="portal-section-title flex-wrap">
                        <h2>Matches <span class="shortlist-count">{{ number_format($profiles->total()) }}</span></h2>
                        <select name="sort" form="talent-search" aria-label="Sort candidates" onchange="this.form.requestSubmit()">
                            <option value="updated">Recently updated</option>
                            <option value="name" @selected(($filters['sort'] ?? '') === 'name')>Name A–Z</option>
                        </select>
                    </header>
                    @if ($bulk && $profiles->isNotEmpty())
                        @include('employer.shortlists.bulk', ['items' => $profiles, 'source' => 'search'])
                    @endif
                    @forelse ($profiles as $profile)
                        <article class="shortlist-entry">
                            @if ($profile->photo)
                                <img class="size-14 rounded-full" src="{{ route('candidates.photo', $profile->handle) }}" alt="" loading="lazy">
                            @else
                                <span class="shortlist-initials">{{ $profile->initials() }}</span>
                            @endif
                            <div class="min-w-0">
                                @if ($bulk)
                                    <label class="talent-select"><input type="checkbox" form="bulk-shortlist" name="picked[]" value="{{ $profile->id }}" x-model="picked"> Select<span class="sr-only">{{ $profile->display_name }}</span></label>
                                @endif
                                <h3><a class="em-link" href="{{ $profile->url() }}">{{ $profile->display_name }} <flux:icon.arrow-up-right class="inline size-4"/></a></h3>
                                <strong>{{ $profile->headline }}</strong>
                                <p class="text-sm">{{ implode(' · ', array_filter([$profile->location(), CandidateProfile::AVAILABILITY[$profile->availability] ?? null, CandidateProfile::WORKPLACES[$profile->workplace] ?? null])) }}</p>
                                <x-credential-badges :certificates="$profile->certifications->where('document_reviewed', true)"/>
                                @php($reported = $profile->certifications->where('document_reviewed', false))
                                @if ($reported->isNotEmpty())
                                    <p class="mt-2 text-sm"><strong>Self-reported certifications</strong> · {{ Str::limit($reported->pluck('shared_label')->join(', '), 140) }}</p>
                                @endif
                                @foreach (SearchCandidates::FIELDS as $key => $label)
                                    @if ($profile->$key)
                                        <p class="mt-2 text-sm"><strong>{{ $label }}</strong> · {{ Str::limit($profile->$key, 140) }}</p>
                                    @endif
                                @endforeach
                            </div>
                            <div class="shortlist-actions">
                                <x-board.save-candidate :profile="$profile" :company-id="$company->id" compact/>
                                @include('contacts.trigger')
                                <small>Updated {{ $profile->updated_at->diffForHumans() }}</small>
                            </div>
                        </article>
                    @empty
                        <div class="em-empty">
                            <flux:icon.magnifying-glass class="size-7"/>
                            <h2>No matching candidates</h2>
                            <p>Try fewer filters or a broader location. Only candidates who opted into discovery appear here.</p>
                        </div>
                    @endforelse
                </section>
                {{ $profiles->links() }}
            </div>
        </div>
        <template id="board-toast"><x-portal-toast><span data-toast-text></span></x-portal-toast></template>
        <template id="board-error-toast"><x-portal-toast error><span data-toast-text></span></x-portal-toast></template>
        @include('contacts.composer')
    @endif
</x-employer.layout>

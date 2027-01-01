<x-board.layout>
    <x-slot:head>
        <x-board.meta :title="$title" :canonical="$canonical" :indexable="$indexable"
            :description="$title.'. Explore full-time automotive job postings, compare hourly and flat-rate pay and estimate weekly earnings.'"/>
    </x-slot:head>
    <main class="regional salaries">
        <section class="board-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
            <div class="board-wrap">
                @if ($crumbs)
                    <nav aria-label="Breadcrumb">
                        @foreach ($crumbs as $link => $label)
                            <a href="{{ $link }}">{{ $label }}</a>
                            <flux:icon.chevron-right class="size-3"/>
                        @endforeach
                        <span aria-current="page">{{ $place }}</span>
                    </nav>
                @endif
                <h1>{{ $title }}</h1>
                <p>Explore posted pay for full-time roles and compare what different pay plans could mean for your week.</p>
                <form class="salary-search" action="{{ route('salaries.index') }}">
                    <label>Job role
                        <select name="role" required>
                            <option value="">Choose a role</option>
                            @foreach ($roles as $slug => $category)
                                <option value="{{ $slug }}" @selected($role === $slug)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Location
                        <select name="state">
                            <option value="">United States</option>
                            @foreach ($states as $slug => $region)
                                <option value="{{ $slug }}" @selected($state === $slug)>{{ $region->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="board-button"><flux:icon.magnifying-glass class="size-4"/> View pay</button>
                </form>
            </div>
        </section>
        <div class="board-wrap regional-layout">
            <div class="grid min-w-0 content-start gap-6">
                @if ($role)
                    <section aria-labelledby="ranges">
                        <div class="salary-title">
                            <h2 id="ranges">Posted pay · {{ $place }}</h2>
                            <a href="{{ App\Support\JobSearch::url($filters) }}">Find jobs →</a>
                        </div>
                        <div class="salary-ranges">
                            @forelse ($ranges as $basis => $range)
                                <article class="regional-card">
                                    <h3>{{ $range['label'] }}</h3>
                                    <strong>{{ $range['range'] }}</strong>
                                    <span>{{ $range['unit'] }}</span>
                                    <dl>
                                        <div><dt>Median midpoint</dt><dd>{{ $range['midpoint'] }}</dd></div>
                                        <div><dt>Employer accounts</dt><dd>{{ $range['owners'] }}</dd></div>
                                    </dl>
                                </article>
                            @empty
                                <div class="regional-card">
                                    <h3>More pay ranges needed</h3>
                                    <p>We don’t have enough comparable postings for this role in {{ $place }} yet. You can still check individual jobs or compare offers below.</p>
                                </div>
                            @endforelse
                        </div>
                        @if ($national)
                            <a class="salary-national" href="{{ $national }}">Compare with US pay →</a>
                        @endif
                    </section>
                @elseif ($available)
                    <section>
                        <div class="salary-title"><h2>US pay by role</h2></div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            @foreach ($roles as $slug => $category)
                                @if (isset($available[$category->id]))
                                    <a class="regional-card regional-row" href="{{ route('salaries.show', $slug) }}">
                                        {{ $category->name }} <flux:icon.chevron-right class="size-4"/>
                                    </a>
                                @endif
                            @endforeach
                        </div>
                    </section>
                @else
                    <section class="regional-card">
                        <h2>How much do automotive jobs pay?</h2>
                        <p>We’re gathering posted ranges. Choose a role above to find openings, or try the calculator with two offers you’re considering.</p>
                    </section>
                @endif
                <section class="regional-card salary-calc" x-data="weeklyPay">
                    <h2><flux:icon.calculator class="size-5"/> Hourly vs. flat rate</h2>
                    <p>Hourly pay uses time on the clock. Flat-rate pay uses the hours credited for completed work, often called flagged hours.</p>
                    <div class="salary-plans">
                        @foreach (['hourly' => ['Hourly', 'Clock hours'], 'flat' => ['Flat rate', 'Flagged hours']] as $plan => [$name, $hours])
                            <fieldset>
                                <legend>{{ $name }}</legend>
                                <label>Rate ($)
                                    <input type="number" name="{{ $plan }}Rate" x-model="{{ $plan }}Rate" min="0" max="9999" step=".01" inputmode="decimal" placeholder="0.00">
                                </label>
                                <label>{{ $hours }}
                                    <input type="number" name="{{ $plan }}Hours" x-model="{{ $plan }}Hours" min="0" max="999" step=".01" inputmode="decimal">
                                </label>
                                <output aria-label="{{ $name }} weekly pay" x-text="money({{ $plan }})">—</output>
                                <small>per week</small>
                            </fieldset>
                        @endforeach
                    </div>
                    <p class="salary-result" aria-live="polite" x-text="difference"></p>
                    <p class="text-sm">Gross pay for one week before taxes. This estimate excludes overtime premiums, guarantees, bonuses and commissions. Your entries stay in this browser.</p>
                </section>
                @if ($local)
                    <section class="regional-card">
                        <h2>Pay by {{ $state ? 'city' : 'state' }}</h2>
                        @foreach ($local as $url => $label)
                            <a class="regional-row" href="{{ $url }}">{{ $label }} <flux:icon.chevron-right class="size-4"/></a>
                        @endforeach
                    </section>
                @endif
            </div>
            <aside class="grid content-start gap-5">
                <section class="regional-card">
                    <h2>Career paths</h2>
                    <p>See the experience and training that could help you move into a new role.</p>
                    <a class="regional-row" href="{{ ($role ? App\Support\CareerPaths::forCategory($role) : null) ?? route('careers.index') }}">Explore career paths <flux:icon.arrow-right class="size-4"/></a>
                </section>
                <section class="regional-card">
                    <h2>How we calculate pay</h2>
                    <p>We require at least {{ App\Services\SalaryInsights::MIN_OWNERS }} distinct employer accounts for the same role, location and pay type.</p>
                    <p>We use live, public full-time postings with both pay limits. We exclude confidential, sample, partner and commission-based jobs. Remote jobs count only in US totals.</p>
                    <p>We count each pay range once per employer. We find each account’s median low, high and midpoint, then take the median across accounts. This gives every employer equal weight.</p>
                    <p>These are advertised amounts. Actual earnings can vary with experience, hours and incentives.</p>
                    <time datetime="{{ now()->toDateString() }}">As of {{ now()->format('M j, Y') }}</time>
                </section>
                <section class="regional-card regional-hiring">
                    <h2>Hiring for your shop?</h2>
                    <p>Enter a pay range in your listing to compare it with other employers before you publish.</p>
                    <a class="board-button mt-4" href="{{ route('employers') }}">For Employers <flux:icon.arrow-right class="size-4"/></a>
                </section>
            </aside>
        </div>
    </main>
</x-board.layout>

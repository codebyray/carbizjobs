<x-board.layout>
    <x-slot:head>
        <x-board.meta :title="$title" :canonical="$canonical" :indexable="$indexable" :description="$description"/>
    </x-slot:head>
    <main class="regional career-paths">
        <section class="board-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
            <div class="board-wrap">
                @if ($guide)
                    <nav aria-label="Breadcrumb">
                        <a href="{{ route('careers.index') }}">Career paths</a>
                        <flux:icon.chevron-right class="size-3"/>
                        <span aria-current="page">{{ $guide['name'] }}</span>
                    </nav>
                @endif
                <h1>{{ $title }}</h1>
                <p>{{ $description }}</p>
                @if ($guide)
                    <a class="board-button" href="{{ route('jobs.department', $department) }}">
                        <flux:icon.briefcase class="size-4"/> Browse department jobs
                    </a>
                @else
                    <form class="career-search" role="search" action="{{ route('careers.index') }}">
                        <label>
                            <flux:icon.magnifying-glass class="size-5"/>
                            <span class="sr-only">Department, role or certification</span>
                            <input type="search" name="q" value="{{ $query }}" maxlength="100" placeholder="Department, role or certification">
                        </label>
                        <button class="board-button">Search paths</button>
                    </form>
                @endif
            </div>
        </section>
        @if (! $guide)
            <div class="board-wrap career-directory">
                <div class="salary-title">
                    <h2>{{ $query !== '' ? 'Results for “'.$query.'”' : 'Explore by department' }}</h2>
                    @if ($query !== '')
                        <a href="{{ route('careers.index') }}">Clear search</a>
                    @else
                        <div class="flex flex-wrap gap-4">
                            <a href="{{ route('training.index') }}">Find training →</a>
                            <a href="{{ route('salaries.index') }}">Compare salaries →</a>
                        </div>
                    @endif
                </div>
                <div class="career-grid">
                    @forelse ($guides as $slug => $path)
                        <article class="regional-card">
                            <h3>
                                <a href="{{ route('careers.show', $slug) }}">
                                    <span class="career-icon"><flux:icon :icon="$path['icon']" class="size-6"/></span>
                                    {{ $path['name'] }}
                                    <flux:icon.arrow-right class="ms-auto size-5 shrink-0 text-blue-700"/>
                                </a>
                            </h3>
                            <p>{{ $path['description'] }}</p>
                            <ul>
                                @foreach ($path['roles'] as $key => $role)
                                    <li><a href="{{ route('careers.show', $slug) }}#{{ $key }}">
                                        {{ $role['title'] }} <flux:icon.chevron-right class="size-4 shrink-0"/>
                                    </a></li>
                                @endforeach
                            </ul>
                        </article>
                    @empty
                        <section class="regional-card col-span-full">
                            <h3>{{ $query !== '' ? 'No matching paths' : 'No career paths available yet' }}</h3>
                            <p>{{ $query !== '' ? 'Try a broader term like sales, technician or ASE.' : 'Explore current openings across departments.' }}</p>
                            <a class="board-button mt-4" href="{{ route('jobs.index') }}">Find jobs</a>
                        </section>
                    @endforelse
                </div>
            </div>
        @else
            <div class="board-wrap career-guide">
                <nav class="regional-card career-jumps" aria-label="Roles in this guide">
                    <h2><flux:icon.map class="size-5"/> Explore roles</h2>
                    @foreach ($guide['roles'] as $key => $role)
                        <a href="#{{ $key }}">{{ $role['title'] }} <flux:icon.chevron-down class="size-4 shrink-0"/></a>
                    @endforeach
                </nav>
                <div class="career-roles">
                    @foreach ($guide['roles'] as $key => $role)
                        @php
                            $category = $role['category'];
                            $moves = array_intersect($role['next'], array_keys($roles));
                        @endphp
                        <article class="regional-card career-role" id="{{ $key }}" tabindex="-1" aria-labelledby="{{ $key }}-title">
                            <header>
                                <span class="career-icon"><flux:icon :icon="$guide['icon']" class="size-6"/></span>
                                <div>
                                    <span class="career-level">{{ $role['stage'] }}</span>
                                    <h2 id="{{ $key }}-title">{{ $role['title'] }}</h2>
                                </div>
                            </header>
                            <div class="career-advice">
                                <section>
                                    <h3><flux:icon.briefcase class="size-5"/> Experience to build</h3>
                                    <p>{{ $role['experience'] }}</p>
                                </section>
                                <section>
                                    <h3><flux:icon.academic-cap class="size-5"/> Training &amp; certifications</h3>
                                    <p>{{ $role['training'] }}</p>
                                    <a class="regional-row mt-2 w-fit" href="{{ route('training.index', ['specialty' => $category->slug]) }}">Find training <flux:icon.arrow-right class="size-4"/></a>
                                </section>
                            </div>
                            <div class="career-pay">
                                <div>
                                    <h3>US posted pay · {{ $category->name }}</h3>
                                    @forelse ($pay[$category->id] ?? [] as $range)
                                        <p><strong>{{ $range['range'] }}</strong> {{ $range['unit'] }}</p>
                                    @empty
                                        <p>More postings needed for a reliable range.</p>
                                    @endforelse
                                    <a href="{{ route('salaries.show', $category->slug) }}">Salary guide <flux:icon.arrow-right class="size-4"/></a>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    @if (auth()->user()?->can(['candidate-portal', 'jobs.view']))
                                        <a class="board-button regional-alert" href="{{ route('candidate.skills-gap', ['role' => $key]) }}">
                                            <flux:icon.arrow-trending-up class="size-4"/> Check my skills
                                        </a>
                                    @endif
                                    <a class="board-button" href="{{ App\Support\JobSearch::url(['category' => $category->slug]) }}"
                                        aria-label="Find {{ $category->name }} jobs">Find jobs <flux:icon.arrow-right class="size-4"/></a>
                                </div>
                            </div>
                            @if ($moves)
                                <div class="career-next">
                                    <h3>Possible next roles</h3>
                                    @foreach ($moves as $move)
                                        <a href="{{ $roles[$move]['department'] === $department ? '' : route('careers.show', $roles[$move]['department']) }}#{{ $move }}">
                                            {{ $roles[$move]['title'] }} <flux:icon.arrow-up-right class="size-4 shrink-0"/>
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </article>
                    @endforeach
                    <a class="regional-row justify-self-start" href="{{ route('careers.index') }}"><flux:icon.arrow-left class="size-4"/> All career paths</a>
                </div>
                <aside class="grid gap-5">
                    <section class="regional-card">
                        <h2>Planning your next move</h2>
                        <p>These are possible moves. Check each employer’s requirements before choosing training.</p>
                        @if (collect($guide['roles'])->contains(fn ($item) => str_contains($item['training'], 'ASE ')))
                            <p>ASE credentials have specific tests and experience requirements.</p>
                            <a class="regional-row" href="https://ase.com/tests/ase-certification-test-series/">ASE certification tests <flux:icon.arrow-up-right class="size-4"/></a>
                            <a class="regional-row" href="https://ase.com/tests/work-experience/">ASE work experience <flux:icon.arrow-up-right class="size-4"/></a>
                        @endif
                        @can('candidate-portal')
                            @can('profile.own.view')
                                <a class="regional-row" href="{{ route('candidate.certifications.index') }}">My certifications <flux:icon.academic-cap class="size-5"/></a>
                            @endcan
                        @endcan
                    </section>
                    <section class="regional-card">
                        <h2>About posted pay</h2>
                        <p>US ranges reflect full-time postings from at least {{ App\Services\SalaryInsights::MIN_OWNERS }} employer accounts per job category and pay type. Roles in the same category share a range.</p>
                        <a class="regional-row" href="{{ route('salaries.index') }}">How pay is calculated <flux:icon.arrow-right class="size-4"/></a>
                    </section>
                </aside>
            </div>
        @endif
    </main>
</x-board.layout>

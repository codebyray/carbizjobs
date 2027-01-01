<x-board.layout>
    <x-slot:head>
        <x-board.meta title="Automotive trade schools" :canonical="route('schools.index')" :indexable="$indexable"
            description="Browse verified automotive trade schools, compare programs and find campus recruiting events and job opportunities."/>
    </x-slot:head>
    <main class="company-directory training">
        <section class="board-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
            <div class="board-wrap">
                <h1>Automotive trade schools</h1>
                <p>Find a program, explore local jobs and meet employers on campus.</p>
                <form class="company-search school-search" action="{{ route('schools.index') }}" role="search">
                    <label>
                        <flux:icon.magnifying-glass class="size-5"/>
                        <input type="search" aria-label="School, program or city" name="q" maxlength="100" placeholder="School, program or city" value="{{ $q }}">
                    </label>
                    <label>
                        <select name="state" aria-label="State">
                            <option value="">All states</option>
                            @foreach ($states as $code => $name)
                                <option value="{{ $code }}" @selected($code === $state)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="board-button">Search schools</button>
                </form>
            </div>
        </section>
        <div class="board-wrap company-results">
            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                <h2>Verified schools <span>{{ number_format($schools->total()) }}</span></h2>
                <a class="regional-row mb-4" href="{{ route('training.index') }}">All training &amp; education <flux:icon.arrow-right class="size-4"/></a>
            </div>
            @if ($schools->isNotEmpty())
                <div class="company-grid">
                    @foreach ($schools as $school)
                        <a class="regional-card training-job training-program wrap-anywhere" href="{{ $school->publicUrl() }}">
                            <header><flux:icon.academic-cap class="size-6 shrink-0 text-blue-700"/><h3>{{ $school->name }}</h3></header>
                            <p>{{ $school->city }}, {{ $school->state_code }}</p>
                            <div class="regional-tags mb-4">
                                @foreach ($school->programs as $program)
                                    <span>{{ $program->name }}</span>
                                @endforeach
                            </div>
                            <footer><span>{{ $school->programs_count }} {{ Str::plural('program', $school->programs_count) }}</span> View school <flux:icon.arrow-right class="size-4"/></footer>
                        </a>
                    @endforeach
                </div>
                {{ $schools->links() }}
            @else
                <section class="company-empty">
                    <flux:icon.academic-cap class="size-9"/>
                    @if ($q !== '' || $state)
                        <h2>No schools match your search</h2>
                        <a class="board-button" href="{{ route('schools.index') }}">Clear filters</a>
                    @else
                        <h2>School profiles are coming soon</h2>
                        <p>Explore other training programs while schools join the directory.</p>
                        <a class="board-button" href="{{ route('training.index') }}">Browse training</a>
                    @endif
                </section>
            @endif
            @if (auth()->guest() || auth()->user()->can(['employer-portal', 'company.own.view', 'company.own.update']))
            <section class="regional-card mt-6 flex flex-wrap items-center justify-between gap-4">
                <div><h3>Represent a trade school?</h3><p>Use an approved employer account to list your programs and host recruiting events.</p></div>
                <a class="board-button" href="{{ route('employer.schools.index') }}">List your school</a>
            </section>
            @endif
        </div>
    </main>
</x-board.layout>

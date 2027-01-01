<x-board.layout>
    <x-slot:head>
        <x-board.meta :title="$school->name.' · Automotive programs'" :canonical="$school->publicUrl()" :description="Str::limit($school->summary, 155)"/>
    </x-slot:head>
    @php($canSubscribe = auth()->user()?->can(['candidate-portal','job-alerts.own.view','job-alerts.own.create']))
    <main class="company-directory training wrap-anywhere">
        <section class="board-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
            <div class="board-wrap">
                <a class="mb-4 inline-flex items-center gap-2 text-sm text-blue-100" href="{{ route('schools.index') }}"><flux:icon.arrow-left class="size-4"/> All trade schools</a>
                <h1>{{ $school->name }}</h1>
                <p class="flex flex-wrap items-center gap-2"><flux:icon.check-badge class="size-5 text-sky-300"/> Verified school · {{ $school->city }}, {{ $school->state_code }}</p>
                <a class="board-button" href="{{ $school->website }}" rel="noopener nofollow" target="_blank">Visit school website <flux:icon.arrow-up-right class="size-4"/></a>
            </div>
        </section>
        <div class="board-wrap company-results grid gap-8">
            <section class="regional-card">
                <h3>About the school</h3>
                <p class="whitespace-pre-line">{{ $school->summary }}</p>
                <p class="text-sm">Car Business Jobs checks school identity and the representative’s authority. Check accreditation and program requirements directly with the school.</p>
                @if ($canSubscribe)
                    <a class="board-button mt-4" href="{{ route('candidate.alerts.create', ['campus'=>'school-'.$school->id]) }}"><flux:icon.bell class="size-4"/> Get school job alerts</a>
                @endif
            </section>
            <section>
                <h2>Automotive programs <span>{{ $school->programs->count() }}</span></h2>
                <div class="company-grid">
                    @forelse ($school->programs as $program)
                        <article class="regional-card training-program">
                            <h3>{{ $program->name }}</h3>
                            <div class="regional-tags"><span>{{ $program->credential }}</span><span>{{ $program->format }}</span></div>
                            <p>{{ $program->description }}</p>
                            <footer>
                                <span><flux:icon.clock class="size-4"/> {{ $program->months }} {{ Str::plural('month', $program->months) }}</span>
                                @if ($program->url)<a href="{{ $program->url }}" rel="noopener nofollow" target="_blank">Program details <flux:icon.arrow-up-right class="size-4"/></a>@endif
                            </footer>
                            @if ($canSubscribe)
                                <a class="board-button mt-4" href="{{ route('candidate.alerts.create', ['campus'=>'program-'.$program->id]) }}" aria-label="Get job alerts for {{ $program->name }}"><flux:icon.bell class="size-4"/> Get program job alerts</a>
                            @endif
                        </article>
                    @empty
                        <p>Visit the school website for current programs.</p>
                    @endforelse
                </div>
            </section>
            @if ($jobs->isNotEmpty())
                <section>
                    <h2>Job opportunities <span>{{ $jobs->count() }}</span></h2>
                    <div class="company-grid">
                        @foreach ($jobs as $job)
                            <x-board.training-job :job="$job" :school="$school" :school-program="$school->programs->find($job->pivot->school_program_id)?->name"/>
                        @endforeach
                    </div>
                </section>
            @endif
            @if ($events->isNotEmpty())
                <section>
                    <h2>Campus recruiting events <span>{{ $events->count() }}</span></h2>
                    <div class="company-grid">
                        @foreach ($events as $event)
                            <a class="regional-card training-job" href="{{ $event->publicUrl() }}">
                                <h3>{{ $event->title }} <flux:icon.arrow-right class="size-4 shrink-0"/></h3>
                                <p>{{ $event->company->name }} · {{ $event->location() }}</p>
                                <p>{{ $event->schedule() }}</p>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif
            @if (auth()->guest() || auth()->user()->can(['employer-portal', 'company.own.view', 'company.own.update']))
                <section class="regional-card flex flex-wrap items-center justify-between gap-4">
                    <div><h3>Recruit from {{ $school->name }}</h3><p>Partner with this school to share opportunities and recruiting events.</p></div>
                    @if (auth()->id() === $school->owner_id)
                        <a class="board-button" href="{{ route('employer.schools.index', ['company'=>$school->employer_id]) }}">Manage school</a>
                    @else
                        <a class="board-button" href="{{ route('employer.schools.index', ['school'=>$school->id]) }}">Request partnership</a>
                    @endif
                </section>
            @endif
        </div>
    </main>
</x-board.layout>

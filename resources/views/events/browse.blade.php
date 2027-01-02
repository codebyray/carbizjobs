<x-board.layout>
    <x-slot:head>
        <x-board.meta title="Automotive hiring events" description="Find in-person and virtual hiring events at dealerships, repair shops and automotive companies across the US."
            :canonical="route('events.index')" :indexable="!$filters && $events->isNotEmpty()"/>
    </x-slot:head>
    <main class="company-directory">
        <section class="board-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
            <div class="board-wrap">
                <h1>Hiring events</h1>
                <p>Meet automotive employers at shop tours, workplace visits and hiring days near you.</p>
                <form class="company-search" action="{{ route('events.index') }}" method="get" role="search">
                    <label><flux:icon.magnifying-glass class="size-5"/>
                        <input type="search" name="q" maxlength="100" aria-label="Event, company or job" placeholder="Event, company or job" value="{{ $filters['q'] ?? '' }}">
                    </label>
                    <label><flux:icon.map-pin class="size-5"/>
                        <input type="search" name="location" maxlength="100" aria-label="City, state or ZIP" placeholder="City, state or ZIP" value="{{ $filters['location'] ?? '' }}">
                    </label>
                    <label><select name="format" aria-label="Event format">
                        @foreach ([''=>'All formats','in_person'=>'In person','virtual'=>'Virtual','visits'=>'Tours & visits'] + \App\Models\HiringEvent::VISIT_TYPES as $value=>$label)
                            <option value="{{ $value }}" @selected(($filters['format'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select></label>
                    <label><select name="days" aria-label="Event date">
                        <option value="">All dates</option>
                        @foreach ([7,30,90] as $days)
                            <option value="{{ $days }}" @selected(($filters['days'] ?? null) == $days)>Next {{ $days }} days</option>
                        @endforeach
                    </select></label>
                    <button type="submit" class="board-button">Search</button>
                </form>
            </div>
        </section>
        <section class="board-wrap company-results">
            <div class="company-results-bar">
                <h2>{{ number_format($events->total()) }} {{ Str::plural('event', $events->total()) }}</h2>
                @if ($filters)<a class="board-clear" href="{{ route('events.index') }}">Clear filters</a>@endif
                @can('candidate-portal')
                    <a href="{{ route('candidate.events.index') }}" class="board-button ml-auto">My events <flux:icon.arrow-right class="size-4"/></a>
                @endcan
            </div>
            @if ($events->isEmpty())
                <div class="company-empty">
                    <flux:icon.calendar-days class="size-8"/>
                    <h2>{{ $filters ? 'No events match your search' : 'No upcoming events' }}</h2>
                    <p>{{ $filters ? 'Try another location or include virtual events.' : 'Check back for hiring days or explore current openings.' }}</p>
                    <a class="board-button" href="{{ $filters ? route('events.index') : route('jobs.index') }}">{{ $filters ? 'See all events' : 'Find jobs' }}</a>
                </div>
            @else
                <div class="company-grid">
                    @foreach ($events as $event)
                        @php($date = $event->starts_at->setTimezone($event->timezone))
                        <a href="{{ $event->publicUrl() }}" class="company-card gap-4 py-5 transition hover:border-blue-400 hover:shadow-md">
                            <div class="flex items-center gap-3">
                                <div class="shrink-0 overflow-hidden rounded-xl border border-blue-100 text-center">
                                    <div class="bg-blue-700 px-3 py-1 text-xs font-bold uppercase tracking-wide text-white">{{ $date->format('M') }}</div>
                                    <div class="py-1 text-xl font-bold">{{ $date->format('j') }}</div>
                                </div>
                                <div><h3 class="text-lg font-bold leading-tight">{{ $event->title }}</h3>
                                    <div class="mt-1 text-sm text-slate-600">{{ $event->company->name }}</div>
                                    @if ($event->company->is_business_verified)<x-business-badge/>@endif
                                </div>
                            </div>
                            <div class="grid gap-2 text-sm text-slate-600">
                                <div class="flex gap-2"><flux:icon.clock class="size-4"/> {{ $event->schedule() }}</div>
                                <div class="flex gap-2"><flux:icon :icon="$event->format === 'virtual' ? 'video-camera' : 'map-pin'" class="size-4"/> {{ $event->location() }}</div>
                                @if ($event->visit_type)<strong class="text-blue-700">{{ $event->visitLabel() }}</strong>@endif
                                @if ($event->slots_count)<div class="flex gap-2"><flux:icon.calendar-days class="size-4"/> Interviews offered</div>@endif
                            </div>
                            <div class="mt-auto flex items-center justify-between gap-3 border-t border-slate-200 pt-4 text-sm font-semibold">
                                <span class="rounded-lg bg-blue-50 px-2 py-1 text-blue-800">{{ $event->registrationLabel() }}</span>
                                <span class="text-blue-700">{{ $event->visit_type ? 'View visit' : 'View event' }} →</span>
                            </div>
                        </a>
                    @endforeach
                </div>
                {{ $events->links('pagination::tailwind') }}
            @endif
        </section>
    </main>
</x-board.layout>

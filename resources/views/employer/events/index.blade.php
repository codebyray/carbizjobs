<x-employer.layout title="Hiring events">
    <div class="em-heading">
        <div>
            <h1>{{ $visits ? 'Shop tours and workplace visits' : 'Hiring events' }}</h1>
            <p>Schedule shop tours, workplace visits and hiring events.</p>
        </div>
        <div class="em-row">
            @if ($companies->isNotEmpty())
                @can('applications.own.view')
                    <a class="em-btn" href="{{ route('employer.analytics.events',['company'=>$company?->id]) }}"><flux:icon.chart-bar class="size-4"/> Event analytics</a>
                @endcan
                @php($host = $company ?? ($companies->count() === 1 ? $companies->first() : null))
                <a class="em-btn" href="{{ $host ? route('employer.events.create', [$host, 'visit' => 1]) : '#visit-host' }}"
                    @unless ($host) x-data @click.prevent="document.getElementById('visit-host').showModal()" @endunless>
                    <flux:icon.map-pin class="size-4"/> Schedule a visit
                </a>
                <a class="em-btn primary" href="{{ $host ? route('employer.events.create', $host) : '#choose-host' }}"
                    @unless ($host) x-data @click.prevent="document.getElementById('choose-host').showModal()" @endunless>
                    <flux:icon.plus class="size-4"/> New event
                </a>
            @endif
        </div>
    </div>
    @if ($companies->isEmpty())
        <div class="em-card em-empty">
            <flux:icon.building-office class="size-7"/>
            <h2>Start with an approved company</h2>
            <p>Company owners can create hiring events once their company is approved.</p>
            <a class="em-btn primary" href="{{ route('employer.companies.index') }}">Manage companies</a>
        </div>
    @else
        @if ($companies->count() > 1)
            @foreach (['choose-host' => false, 'visit-host' => true] as $dialog => $visit)
                <dialog class="account-dialog" id="{{ $dialog }}" aria-labelledby="{{ $dialog }}-title" x-data @click.self="$el.close()">
                    <header>
                        <h2 id="{{ $dialog }}-title">Which company is hosting?</h2>
                        <button type="button" aria-label="Close" @click="$root.close()"><flux:icon.x-mark class="size-5"/></button>
                    </header>
                    <div class="dialog-content grid gap-3">
                        @foreach ($companies as $host)
                            <a class="em-link" href="{{ route('employer.events.create', [$host, 'visit' => $visit ? 1 : null]) }}">{{ $host->name }} →</a>
                        @endforeach
                    </div>
                </dialog>
            @endforeach
            <form class="em-card em-fields" method="get">
                @if ($visits)<input type="hidden" name="visits" value="1">@endif
                <input type="hidden" name="tab" value="{{ $tab }}">
                <div class="flex flex-wrap items-end gap-3">
                    <label class="flex-1 basis-48">Company
                        <select name="company">
                            <option value="">All companies</option>
                            @foreach ($companies as $host)
                                <option value="{{ $host->id }}" @selected($host->is($company))>{{ $host->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="em-btn primary"><flux:icon.funnel class="size-4"/> Filter</button>
                </div>
            </form>
        @endif
        <nav class="em-tabs" aria-label="Hiring events">
            @foreach (['upcoming' => 'Upcoming', 'drafts' => 'Drafts', 'history' => 'Past & cancelled'] as $key => $label)
                <a href="{{ route('employer.events.index', ['tab' => $key, 'company' => $company?->id, 'visits' => $visits ?: null]) }}" @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
            <a class="ms-auto" href="{{ route('employer.events.index', ['tab' => $tab, 'company' => $company?->id, 'visits' => $visits ? null : 1]) }}">{{ $visits ? 'Show all events' : 'Tours & visits only' }}</a>
        </nav>
        <section class="em-card em-list">
            @forelse ($events as $event)
                <a class="listing-line" href="{{ route('employer.events.show', $event) }}">
                    <div class="shrink-0 rounded-xl bg-[var(--soft)] px-3 py-2 text-center">
                        <small class="block uppercase">{{ $event->starts_at->setTimezone($event->timezone)->format('M') }}</small>
                        <strong class="text-xl">{{ $event->starts_at->setTimezone($event->timezone)->format('j') }}</strong>
                    </div>
                    <div class="em-main">
                        @if ($event->visit_type)<div class="em-kicker">{{ $event->visitLabel() }}</div>@endif
                        <strong class="em-link">{{ $event->title }}</strong>
                        <p>{{ $event->company->name }} · {{ $event->location() }}</p>
                        <small>{{ $event->schedule() }}</small>
                    </div>
                    <span class="em-badge {{ $tab === 'upcoming' ? 'active' : ($event->cancelled_at ? 'rejected' : 'draft') }}">{{ $event->status() }}</span>
                    <flux:icon.chevron-right class="size-4"/>
                </a>
            @empty
                <div class="em-empty">
                    <flux:icon.calendar-days class="size-7"/>
                    <h2>{{ match ($tab) {'upcoming' => 'No upcoming events', 'drafts' => 'No event drafts', default => 'No past or cancelled events'} }}</h2>
                    @if ($tab === 'upcoming')<p>Choose {{ $visits ? 'Schedule a visit' : 'New event' }} to start a draft and preview it before publishing.</p>@endif
                </div>
            @endforelse
        </section>
        {{ $events->links() }}
    @endif
</x-employer.layout>

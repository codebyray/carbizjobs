<x-employer.layout title="Hiring events">
    <div class="em-heading">
        <div>
            <h1>Hiring events</h1>
            <p>Host an open house, recruiting day or virtual hiring session.</p>
        </div>
        <div class="em-row">
            @if ($companies->isNotEmpty())
                @can('applications.own.view')
                    <a class="em-btn" href="{{ route('employer.analytics.events',['company'=>$company?->id]) }}"><flux:icon.chart-bar class="size-4"/> Event analytics</a>
                @endcan
                <a class="em-btn primary" href="{{ $company || $companies->count() === 1 ? route('employer.events.create', $company ?? $companies->first()) : '#choose-host' }}"
                    @if (!$company && $companies->count() > 1) x-data @click.prevent="document.getElementById('choose-host').showModal()" @endif>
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
            <dialog class="account-dialog" id="choose-host" aria-labelledby="host-title" x-data @click.self="$el.close()">
                <header>
                    <h2 id="host-title">Which company is hosting?</h2>
                    <button type="button" aria-label="Close" @click="$root.close()"><flux:icon.x-mark class="size-5"/></button>
                </header>
                <div class="dialog-content grid gap-3">
                    @foreach ($companies as $host)
                        <a class="em-link" href="{{ route('employer.events.create', $host) }}">{{ $host->name }} →</a>
                    @endforeach
                </div>
            </dialog>
            <form class="em-card em-fields" method="get">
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
                <a href="{{ route('employer.events.index', ['tab' => $key, 'company' => $company?->id]) }}" @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <section class="em-card em-list">
            @forelse ($events as $event)
                <a class="listing-line" href="{{ route('employer.events.show', $event) }}">
                    <div class="shrink-0 rounded-xl bg-[var(--soft)] px-3 py-2 text-center">
                        <small class="block uppercase">{{ $event->starts_at->setTimezone($event->timezone)->format('M') }}</small>
                        <strong class="text-xl">{{ $event->starts_at->setTimezone($event->timezone)->format('j') }}</strong>
                    </div>
                    <div class="em-main">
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
                    @if ($tab === 'upcoming')<p>Choose New event to draft a free event and preview it before publishing.</p>@endif
                </div>
            @endforelse
        </section>
        {{ $events->links() }}
    @endif
</x-employer.layout>

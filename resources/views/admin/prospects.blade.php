<x-employer.layout title="Employer prospects">
    <div x-data="{ adding: @js($waitlist !== null || old('email') !== null || old('name') !== null || $errors->has('email')) }">
        <div class="em-heading">
            <div>
                <h1>Employer prospects</h1>
                <p>Track outreach, follow-ups and employer registrations.</p>
            </div>
            <button class="em-btn primary" type="button" @click="adding = !adding" :aria-expanded="adding" aria-controls="new-prospect">
                <flux:icon.plus class="size-4"/> Add prospect
            </button>
        </div>
        <div class="portal-metrics">
            <x-portal.metric icon="building-office" label="All prospects" :value="$total" :href="route('admin.prospects.index')"/>
            <x-portal.metric icon="clock" label="Follow-ups due" :value="$due" tone="amber" :href="route('admin.prospects.index', ['when' => 'due'])"/>
            <x-portal.metric icon="calendar" label="My follow-ups due" :value="$mine" tone="purple" :href="route('admin.prospects.index', ['when' => 'due', 'owner' => auth()->id()])"/>
            <x-portal.metric icon="check-circle" label="Registered" :value="$registered" tone="green" :href="route('admin.prospects.index', ['stage' => 'registered'])"/>
        </div>
        <section class="portal-section mb-5" id="new-prospect" x-cloak x-show="adding">
            <header class="portal-section-title"><h2><flux:icon.user-plus class="size-5"/> New prospect</h2></header>
            <form method="post" action="{{ route('admin.prospects.store') }}" class="em-fields">
                @csrf
                @include('admin.prospect-fields')
                <label>First follow-up (optional)<input type="date" name="follow_up_on" min="{{ today('UTC')->toDateString() }}" value="{{ old('follow_up_on') }}"></label>
                <div class="em-row justify-between gap-3">
                    <p class="text-sm">Assigned to you. Saving does not send an email.</p>
                    <div class="em-row gap-2">
                        <button type="button" class="em-btn" @click="adding = false">Cancel</button>
                        <button class="em-btn primary">Save prospect</button>
                    </div>
                </div>
            </form>
        </section>
    </div>
    <section class="portal-section">
        <header class="portal-section-title">
            <h2><flux:icon.users class="size-5"/> Prospect directory</h2><span>{{ number_format($prospects->total()) }}</span>
        </header>
        <form class="em-fields items-end sm:grid-cols-2 xl:grid-cols-[1.5fr_1fr_1fr_1fr_auto]">
            @if (!empty($filters['state']))
                <div class="col-span-full">
                    <input type="hidden" name="state" value="{{ $filters['state'] }}">
                    <input type="hidden" name="city" value="{{ $filters['city'] ?? '' }}">
                    <strong>Prospects in {{ implode(', ', array_filter([$filters['city'] ?? null, $filters['state']])) }}</strong>
                </div>
            @endif
            <label>Search<input name="q" type="search" maxlength="150" placeholder="Company, contact or source" value="{{ $filters['q'] ?? '' }}"></label>
            <label>Stage
                <select name="stage">
                    <option value="">All stages</option>
                    @foreach ($stages as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['stage'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Assigned to
                <select name="owner">
                    <option value="">All staff</option>
                    @foreach ($owners as $id => $name)
                        <option value="{{ $id }}" @selected(($filters['owner'] ?? '') == $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Follow-up
                <select name="when">
                    <option value="">Any date</option>
                    @foreach (['due' => 'Due or overdue', 'upcoming' => 'Upcoming', 'unscheduled' => 'Unscheduled'] as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['when'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <div class="em-row gap-2">
                <button class="em-btn primary">Filter</button>
                @if (array_filter($filters))<a class="em-btn" href="{{ route('admin.prospects.index') }}">Clear</a>@endif
            </div>
        </form>
        @forelse ($prospects as $row)
            <a href="{{ route('admin.prospects.show', $row) }}" class="grid items-center gap-3 border-t border-[var(--line)] p-5 text-sm [overflow-wrap:anywhere] hover:bg-[var(--subtle)] sm:grid-cols-2 xl:grid-cols-[1.6fr_1fr_1fr_1fr_auto]">
                <div>
                    <strong class="text-base text-[var(--blue)]">{{ $row->name }}</strong>
                    <p>{{ $row->contact ? $row->contact.' · ' : '' }}{{ $row->email }}</p>
                    <p>{{ implode(', ', array_filter([$row->city, $row->state])) }}</p>
                </div>
                <div><span @class(['em-status', 'active' => $row->registered_at, 'pending' => $row->stage === 'interested'])>{{ $stages[$row->stage] }}</span>
                    <p class="mt-1">{{ $row->owner?->name ?? 'Unassigned' }}</p>
                </div>
                <div><p>Last contact</p><strong>{{ $row->last_contact_at?->format('M j, Y') ?? 'No contact yet' }}</strong></div>
                <div>
                    <p>{{ $row->registered_at ? 'Registered' : 'Follow-up' }}</p>
                    <strong @class(['text-[var(--negative)]' => $row->follow_up_on?->isBefore(today('UTC'))])>
                        {{ ($row->registered_at ?? $row->follow_up_on)?->format('M j, Y') ?? ($row->open() ? 'Unscheduled' : '—') }}
                    </strong>
                </div>
                <flux:icon.chevron-right class="hidden size-4 xl:block"/>
            </a>
        @empty
            <p class="border-t border-[var(--line)] p-6 text-center">{{ $total ? 'No prospects match these filters.' : 'Add your first prospect to start tracking outreach.' }}</p>
        @endforelse
        @if ($prospects->hasPages())<div class="p-5">{{ $prospects->links() }}</div>@endif
    </section>
</x-employer.layout>

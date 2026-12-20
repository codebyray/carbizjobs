@php
    use App\Support\AuditLog;
    $today = now('UTC')->toDateString();
    $week = now('UTC')->subDays(6)->toDateString();
    $dates = array_diff_key($filters, array_flip(['from', 'to', 'page']));
    $range = ($filters['to'] ?? null) === $today ? ($filters['from'] ?? null) : null;
@endphp
<x-employer.layout title="Audit log">
    <div class="em-heading">
        <div>
            <h1>Audit log</h1>
            <p>Review administrator actions and automatic account changes. All times are UTC.</p>
        </div>
        <nav class="audit-dates" aria-label="Date shortcuts">
            @foreach (['All time' => null, 'Today' => $today, 'Last 7 days' => $week] as $label => $start)
                <a href="{{ route('admin.audit.index', $dates + ($start ? ['from' => $start, 'to' => $today] : [])) }}"
                    @if ($start ? $range === $start : !isset($filters['from']) && !isset($filters['to'])) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </div>
    <section class="portal-section audit-log">
        <header class="portal-section-title">
            <h2><flux:icon.clock class="size-5"/> Activity</h2>
            <span class="platform-context">{{ number_format($events->total()) }} {{ Str::plural('event', $events->total()) }}</span>
        </header>
        <form class="audit-filters" role="search" method="GET" action="{{ route('admin.audit.index') }}">
            @if (isset($filters['subject']))
                <input type="hidden" name="subject" value="{{ $filters['subject'] }}">
                <div class="audit-scope">
                    {{ Str::headline(Str::before($filters['subject'], ':')) }} #{{ Str::after($filters['subject'], ':') }}
                    <a class="em-link" href="{{ route('admin.audit.index', Arr::except($filters, ['page', 'subject'])) }}">Remove filter</a>
                </div>
            @endif
            <label class="audit-search">Search
                <span><flux:icon.magnifying-glass class="size-5"/>
                    <input type="search" name="q" maxlength="150" placeholder="Action, name, job title or ID" value="{{ $filters['q'] ?? '' }}">
                </span>
            </label>
            <label>Performed by
                <select name="actor">
                    <option value="">Everyone</option>
                    <option value="system" @selected(($filters['actor'] ?? '') === 'system')>System</option>
                    @foreach ($actors as $id => $name)
                        <option value="{{ $id }}" @selected(($filters['actor'] ?? '') === (string) $id)>{{ $name }} · #{{ $id }}</option>
                    @endforeach
                    @if (isset($filters['actor']) && $filters['actor'] !== 'system' && ! $actors->has($filters['actor']))
                        <option value="{{ $filters['actor'] }}" selected>Administrator #{{ $filters['actor'] }}</option>
                    @endif
                </select>
            </label>
            <label>Area
                <select name="area">
                    <option value="">All areas</option>
                    @foreach (array_keys(AuditLog::AREAS) as $area)
                        <option @selected(($filters['area'] ?? '') === $area)>{{ $area }}</option>
                    @endforeach
                </select>
            </label>
            <label>Action
                <select name="action">
                    <option value="">All actions</option>
                    @foreach (AuditLog::AREAS as $area => $actions)
                        <optgroup label="{{ $area }}">
                            @foreach ($actions as $key => $label)
                                <option value="{{ $key }}" @selected(($filters['action'] ?? '') === $key)>{{ $label }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </label>
            <label>Outcome
                <select name="outcome">
                    <option value="">All outcomes</option>
                    @foreach (AuditLog::OUTCOMES as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['outcome'] ?? '') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>From<input type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
            <label>Through<input type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label>
            <div class="em-row">
                <button type="submit" class="em-btn primary"><flux:icon.funnel class="size-4"/> Filter</button>
                <a class="em-link" href="{{ route('admin.audit.index') }}">Reset</a>
            </div>
        </form>
        @if ($events->isNotEmpty())
            <div class="audit-row audit-labels" aria-hidden="true">
                <span>Action</span><span>Affected record</span><span>Performed by</span><span>Outcome</span><span>Time (UTC)</span>
            </div>
        @endif
        @forelse ($events as $event)
            @php($row = AuditLog::describe($event, $permitted))
            <a class="audit-row audit-event" aria-haspopup="dialog" aria-controls="audit-event-dialog"
                href="{{ route('admin.audit.show', ['event' => $event] + $filters) }}">
                <div class="user-identity">
                    <span class="user-avatar">
                        <flux:icon :icon="match ($row['type']) {
                            'user' => in_array($event->action, ['verification', 'password-reset']) ? 'key' : 'user-circle',
                            'company' => 'building-office', 'role' => 'shield-check', 'report' => 'flag',
                            'statement' => 'credit-card', 'feed' => 'arrow-path', default => 'briefcase',
                        }" class="size-5"/>
                    </span>
                    <div><strong>{{ $row['label'] }}</strong><p>Event #{{ $event->id }}</p></div>
                </div>
                <div class="audit-target">{{ $row['name'] ?? $row['identifier'] }}@if ($row['name'])<small>{{ $row['identifier'] }}</small>@endif</div>
                <span class="audit-by">{{ $row['actor'] }}</span>
                <span class="em-badge {{ $row['tone'] }}">{{ $row['outcome'] }}</span>
                <time datetime="{{ $event->created_at->toAtomString() }}">{{ $event->created_at->format('M j, Y') }} <small>{{ $event->created_at->format('H:i:s') }}</small></time>
                <flux:icon.chevron-right class="size-4"/>
            </a>
        @empty
            <div class="em-empty">
                <flux:icon.clock/>
                @if ($filters)
                    <h2>No matching activity</h2>
                    <p>Try a wider date range or a different search.</p>
                    <a class="em-link" href="{{ route('admin.audit.index') }}">Clear filters →</a>
                @else
                    <h2>No activity recorded yet</h2>
                    <p>Administrator actions will appear here as they happen.</p>
                @endif
            </div>
        @endforelse
        @if ($events->hasPages())
            <div class="p-5">{{ $events->links() }}</div>
        @endif
    </section>
    <dialog id="audit-event-dialog" class="account-dialog audit-dialog" aria-labelledby="audit-dialog-title"
        x-data="{
            html: '', failed: false, request: null, url: '',
            async load(url) {
                this.request?.abort()
                const request = this.request = new AbortController()
                this.url = url
                this.html = ''
                this.failed = false
                if (!this.$root.open) this.$root.showModal()
                try {
                    const response = await fetch(url, {
                        headers: { Accept: 'application/json' }, signal: request.signal, cache: 'no-store'
                    })
                    if (!response.ok) throw new Error()
                    const data = await response.json()
                    if (!request.signal.aborted) this.html = data.html
                } catch {
                    if (!request.signal.aborted) this.failed = true
                }
            }
        }"
        @click.window="
            const row = $event.target.closest('a.audit-event')
            if (row && !$event.defaultPrevented && !$event.ctrlKey && !$event.metaKey && !$event.shiftKey && !$event.altKey) {
                $event.preventDefault()
                load(row.href)
            }
        "
        @close="request?.abort(); html = ''; failed = false"
        @click.self="$root.close()">
        <header>
            <span class="user-avatar"><flux:icon.clock class="size-5"/></span>
            <h2 id="audit-dialog-title">Audit event</h2>
            <button type="button" autofocus aria-label="Close audit event" @click="$root.close()"><flux:icon.x-mark class="size-5"/></button>
        </header>
        <div class="audit-dialog-body">
            <p x-show="!html && !failed" role="status">Loading event details…</p>
            <div class="em-row" x-show="failed" x-cloak>
                <p role="alert">Unable to load this event.</p>
                <button type="button" class="em-btn" @click="load(url)">Try again</button>
                <a class="em-link" :href="url">Open event</a>
            </div>
            <div x-html="html" :aria-busy="!html && !failed"></div>
        </div>
    </dialog>
</x-employer.layout>

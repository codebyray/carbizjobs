<x-employer.layout title="Audit event">
    <a class="em-link" href="{{ route('admin.audit.index', $filters) }}">← Back to audit log</a>
    <div class="em-heading">
        <div>
            <div class="em-kicker">Event #{{ $event->id }}</div>
            <h1>{{ $details['label'] }}</h1>
            <p>{{ $event->created_at->format('M j, Y · H:i:s T') }}</p>
        </div>
        <span class="em-badge {{ $details['tone'] }}">{{ $details['outcome'] }}</span>
    </div>
    <div class="portal-review-body access-layout">
        <div>
            <section class="portal-section">
                <header class="portal-section-title"><h2><flux:icon.document-text class="size-5"/> Event details</h2></header>
                @if (! $details['allowed'])
                    <p class="access-footnote"><flux:icon.lock-closed class="size-4"/> Additional details require access to this area.</p>
                @else
                    @if ($changes)
                        <div class="audit-diff audit-labels"><span>Field</span><span>Before</span><span>After</span></div>
                        @foreach ($changes as $field => $values)
                            <div class="audit-diff">
                                <strong>{{ Str::ucfirst(str_replace('_', ' ', $field)) }}</strong>
                                @foreach ($values as $value)
                                    <div><small>{{ $loop->first ? 'Before' : 'After' }}</small>{{ match (true) {
                                        is_bool($value) => $value ? 'Yes' : 'No',
                                        is_array($value) => implode(', ', $value) ?: 'None',
                                        $value === null || $value === '' => '—',
                                        default => $value,
                                    } }}</div>
                                @endforeach
                            </div>
                        @endforeach
                    @endif
                    @if ($event->suspended_until)
                        <p class="access-footnote">Suspended until {{ $event->suspended_until->format('M j, Y · H:i T') }}</p>
                    @endif
                    @if ($event->comment)
                        <div class="access-card">
                            <strong>{{ $event->action === 'note' ? 'Private note' : 'Recorded details' }}</strong>
                            <div class="whitespace-pre-wrap">{{ $event->comment }}</div>
                        </div>
                    @elseif (! $changes)
                        <p class="access-footnote">{{ match ($event->action) {
                            'verification', 'password-reset' => 'The log records the delivery outcome. Email contents and links are excluded.',
                            default => $event->outcome === 'failed' ? 'The request failed. No raw error or response was stored.' : 'No field changes were recorded for this event.',
                        } }}</p>
                    @endif
                @endif
            </section>
        </div>
        <aside>
            <section class="portal-section">
                <header class="portal-section-title"><h2><flux:icon.identification class="size-5"/> Activity context</h2></header>
                <div class="access-card">
                    <div>
                        <p>Performed by</p>
                        <strong>{{ $details['actor'] }}{{ $event->actor_id ? ' · #'.$event->actor_id : '' }}</strong>
                    </div>
                    @if ($event->actor_id || $event->action === 'expired')
                        <a class="em-link" href="{{ route('admin.audit.index', ['actor' => $event->actor_id ?? 'system']) }}">{{ $event->actor_id ? 'All actions by this administrator' : 'All automatic actions' }} →</a>
                    @endif
                    <div>
                        <p>Affected record</p>
                        <strong>{{ $details['name'] ? $details['name'].' · ' : '' }}{{ $details['identifier'] }}</strong>
                    </div>
                    @if ($event->subject_id)
                        <a class="em-link" href="{{ route('admin.audit.index', ['subject' => $details['type'].':'.$event->subject_id]) }}">View record history →</a>
                    @endif
                    @if ($link)
                        <a class="em-btn" href="{{ $link }}">Open {{ in_array($details['type'], ['partner-job','statement','feed']) ? 'provider' : $details['type'] }} <flux:icon.arrow-right class="size-4"/></a>
                    @endif
                </div>
            </section>
        </aside>
    </div>
</x-employer.layout>

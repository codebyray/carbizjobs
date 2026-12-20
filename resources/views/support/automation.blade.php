<x-employer.layout title="Support automations">
    <div class="em-heading">
        <div>
            <h1>Support automations</h1>
            <p>The scheduler checks verified requests every 15 minutes. A public reply starts a new waiting period.</p>
        </div>
    </div>
    @include('support.tabs')
    <div class="support-grid">
        <form class="em-card em-fields" method="POST" action="{{ route('admin.support.automation.update') }}"
              data-confirm="Apply these rules to existing and future requests at the next scheduled check? Enabled closures can close inactive requests.">
            @csrf
            @method('PUT')
            <input type="hidden" name="revision" value="{{ old('revision', $settings->revision) }}">
            <h2>Waiting for the requester</h2>
            <input type="hidden" name="reminders" value="0">
            <label class="em-check"><input type="checkbox" name="reminders" value="1" @checked(old('reminders', $settings->reminders))> Send one reminder per waiting period</label>
            <input type="hidden" name="auto_close" value="0">
            <label class="em-check"><input type="checkbox" name="auto_close" value="1" @checked(old('auto_close', $settings->auto_close))> Close inactive requests automatically</label>
            <div class="em-pair">
                <label>Remind after (days)<input type="number" min="1" max="90" name="reminder_days" value="{{ old('reminder_days', $settings->reminder_days) }}" required></label>
                <label>Close after (days)<input type="number" min="2" max="365" name="close_days" value="{{ old('close_days', $settings->close_days) }}" required></label>
            </div>
            <p>Both intervals start when the request moves to “Waiting for requester.” Internal notes don’t reset them. When reminders are enabled, closure waits at least 24 hours after the reminder check.</p>
            <hr>
            <h2>Waiting for staff</h2>
            <input type="hidden" name="overdue_alerts" value="0">
            <label class="em-check"><input type="checkbox" name="overdue_alerts" value="1" @checked(old('overdue_alerts', $settings->overdue_alerts))> Alert staff when the reply deadline passes</label>
            <p>Alert the assigned agent once per deadline. If they’re unavailable or the request is unassigned, notify the eligible support team.</p>
            <button type="submit" class="em-btn primary"><flux:icon.check class="size-4"/> Save rules</button>
        </form>
        <aside>
            <section class="em-card">
                <header class="support-heading"><flux:icon.clock class="size-5"/><h2>Due now</h2></header>
                <div class="em-fields">
                    <p>These counts use the saved rules. Viewing this page takes no action.</p>
                    @foreach (['ticket-reminder' => 'Requester reminders', 'ticket-auto-closed' => 'Inactivity closures', 'ticket-overdue' => 'Overdue alerts'] as $key => $label)
                        <div class="em-row justify-between"><span>{{ $label }}</span><strong>{{ number_format($counts[$key]) }}</strong></div>
                    @endforeach
                </div>
            </section>
            <section class="em-card em-fields">
                <h2>Staff reply targets</h2>
                @foreach (config('support.response_hours') as $priority => $hours)
                    <div class="em-row justify-between"><span>{{ ucfirst($priority) }}</span><strong>{{ $hours }} hours</strong></div>
                @endforeach
            </section>
        </aside>
    </div>
</x-employer.layout>

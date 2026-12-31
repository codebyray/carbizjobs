<x-employer.layout title="Action center">
    <div class="em-heading">
        <div>
            <h1>Action center</h1>
            <p>Quick Apply and pipeline tasks, ordered by the earliest deadline.</p>
        </div>
        <div class="em-row">
            <a class="em-btn" href="{{ route('employer.analytics.responsiveness') }}"><flux:icon.chart-bar class="size-4"/> Responsiveness</a>
            <a class="em-btn" href="{{ route('notifications.preferences') }}#topic-applicant_reminder"><flux:icon.bell class="size-4"/> Reminder preferences</a>
            <a class="em-btn primary" href="{{ route('employer.applicants.index') }}"><flux:icon.inbox class="size-4"/> Applicants</a>
        </div>
    </div>
    <details class="em-card px-5 py-4" @if ($errors->any()) open @endif>
        <summary class="cursor-pointer font-semibold">My recruiting deadlines</summary>
        <form method="POST" action="{{ route('employer.actions.deadlines') }}" class="em-fields mt-4">
            @csrf
            @method('PATCH')
            <p>Set your own targets in days. Review and response both start at submission. Scheduling starts when the candidate replies or an invitation expires. Decisions start when the interview ends or the offer is resolved.</p>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach (['review' => 'Review', 'response' => 'First response', 'schedule' => 'Schedule interview', 'decision' => 'Hiring decision'] as $name => $label)
                    <label>{{ $label }} (days)
                        <input type="number" name="{{ $name }}" min="1" max="30" required value="{{ is_numeric(old($name)) ? old($name) : $deadlines[$name] }}"/>
                    </label>
                @endforeach
            </div>
            <div class="em-row">
                <button class="em-btn primary"><flux:icon.check class="size-4"/> Save deadlines</button>
                <small>Applies to existing tasks. Pipeline follow-up dates stay as scheduled.</small>
            </div>
        </form>
    </details>
    <div data-live-list="actions">
        @include('employer.actions.list')
    </div>
</x-employer.layout>

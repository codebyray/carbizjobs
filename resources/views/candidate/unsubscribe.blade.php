<x-layouts::auth :title="__('Job alert preferences')">
    <div class="grid gap-5">
        @if ($following)
            <h1 class="text-2xl font-bold">{{ $paused ? 'Employer updates paused' : 'Pause updates for this employer?' }}</h1>
            <p>You’ll still follow the employer. Inbox and email updates will stop until you resume them.</p>
            @unless ($paused)
                <form method="POST" action="{{ request()->fullUrl() }}">
                    @csrf
                    <flux:button type="submit" variant="primary" class="w-full">Pause employer updates</flux:button>
                </form>
            @endunless
            <a href="{{ route('candidate.following.index') }}" class="text-blue-700">Manage followed employers</a>
        @elseif ($paused)
            <h1 class="text-2xl font-bold">Job alert paused</h1>
            <p>You won’t receive any more emails for this search unless you resume the alert.</p>
            <a href="{{ route('candidate.alerts.index') }}" class="text-blue-700">Manage job alerts</a>
        @else
            <h1 class="text-2xl font-bold">Stop emails for this search?</h1>
            <p>This pauses both inbox and email updates for this search. Your other alerts will stay as they are.</p>
            <form method="POST" action="{{ request()->fullUrl() }}">
                @csrf
                <flux:button type="submit" variant="primary" class="w-full">Unsubscribe from this alert</flux:button>
            </form>
        @endif
    </div>
</x-layouts::auth>

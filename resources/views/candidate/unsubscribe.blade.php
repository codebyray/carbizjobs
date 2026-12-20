<x-layouts::auth :title="__('Job alert preferences')">
    <div class="grid gap-5">
        @if ($paused)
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

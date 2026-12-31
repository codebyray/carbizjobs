<x-employer.layout title="Notifications">
    <div class="em-editor">
        <div class="em-heading">
            <div><h1>Notifications</h1><x-portal.live-status /></div>
            <a class="em-btn" href="{{ route('notifications.preferences') }}"><flux:icon.adjustments-horizontal class="size-4"/> Preferences</a>
        </div>
        <div data-live-list="notifications">
            @include('notifications.list')
        </div>
    </div>
</x-employer.layout>

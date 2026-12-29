@can('use-interviews')
    <flux:sidebar.item :href="route('interviews.index')" :current="request()->routeIs('interviews.*')">Interviews</flux:sidebar.item>
@endcan
@can('use-offers')
    <flux:sidebar.item :href="route('offers.index')" :current="request()->routeIs('offers.*')">Job offers</flux:sidebar.item>
@endcan

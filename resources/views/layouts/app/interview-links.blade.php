@can('use-interviews')
    <flux:sidebar.item :href="route('interviews.index')" :current="request()->routeIs('interviews.*')">Interviews</flux:sidebar.item>
@endcan
@can('use-offers')
    <flux:sidebar.item :href="route('offers.index')" :current="request()->routeIs('offers.*')">Job offers</flux:sidebar.item>
    <flux:sidebar.item :href="route('hires.index')" :current="request()->routeIs('hires.*')">New hire workspace</flux:sidebar.item>
@endcan

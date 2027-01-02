@can('use-interviews')
    <flux:sidebar.item :href="route('interviews.index')" :current="request()->routeIs('interviews.*') && !request()->routeIs('interviews.practice.*', 'interviews.answers.*', 'interviews.readiness')">Interviews</flux:sidebar.item>
    @can('candidate-portal')
        <flux:sidebar.item :href="route('interviews.readiness')" :current="request()->routeIs('interviews.readiness')">Interview readiness</flux:sidebar.item>
        <flux:sidebar.item :href="route('interviews.practice.index')" :current="request()->routeIs('interviews.practice.*')">Interview practice</flux:sidebar.item>
        <flux:sidebar.item :href="route('interviews.answers.index')" :current="request()->routeIs('interviews.answers.*')">Answer library</flux:sidebar.item>
    @endcan
@endcan
@can('use-offers')
    <flux:sidebar.item :href="route('offers.index')" :current="request()->routeIs('offers.*')">Job offers</flux:sidebar.item>
    <flux:sidebar.item :href="route('hires.index')" :current="request()->routeIs('hires.*')">New hire workspace</flux:sidebar.item>
@endcan

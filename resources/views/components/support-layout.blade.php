@props(['guest', 'title'])
@if ($guest)
    <x-board.layout>
        <x-slot:head>
            <x-board.meta :title="$title" description="Get help with your Car Business Jobs account or job listing." :canonical="route('guest.support.create')" :indexable="false"/>
        </x-slot:head>
        <main class="board-wrap support-public">
            <div class="employer">
                @if ($errors->any())
                    <x-portal-toast :error="true" :message="$errors->first()"/>
                @endif
                <a class="em-link" href="{{ route('help.index') }}">← Help Center</a>
                {{ $slot }}
            </div>
        </main>
        <x-board.footer/>
    </x-board.layout>
@else
    <x-employer.layout :title="$title">{{ $slot }}</x-employer.layout>
@endif

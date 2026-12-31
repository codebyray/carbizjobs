<x-board.layout>
    <x-slot:head>
        <x-board.meta title="Automotive jobs by location" :canonical="$canonical" :indexable="$indexable"
            description="Explore current automotive jobs by state, city, department and role. Find openings posted directly by dealerships, repair shops and other US employers."/>
    </x-slot:head>
    <main class="regional">
        <section class="board-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
            <div class="board-wrap">
                <h1>Automotive jobs by location</h1>
                <p>Choose a state to explore on-site and hybrid jobs by city, department and role.</p>
                <a href="{{ route('jobs.index') }}" class="board-button">Find all jobs <flux:icon.arrow-right class="size-4"/></a>
            </div>
        </section>
        <section class="board-wrap py-10">
            <h2 class="mb-5">States with openings</h2>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @forelse ($states as $state)
                    <a class="regional-card regional-row" href="{{ route('jobs.place', Str::slug($state->name)) }}">
                        {{ $state->name }}
                        <span>{{ number_format($state->openings) }} {{ Str::plural('job', $state->openings) }} <flux:icon.chevron-right class="size-4"/></span>
                    </a>
                @empty
                    <p class="regional-card col-span-full">
                        No local jobs are posted directly by employers right now.
                        <a href="{{ route('jobs.index') }}">Search remote and partner listings</a>
                    </p>
                @endforelse
            </div>
        </section>
    </main>
</x-board.layout>

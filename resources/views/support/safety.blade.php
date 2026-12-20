<x-board.layout>
    <x-slot:head>
        <x-board.meta title="Trust &amp; Safety" description="Report fraud or ask for another review of an account or employer decision." :canonical="route('safety')"/>
    </x-slot:head>
    <main class="company-directory">
        <section class="board-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
            <div class="board-wrap"><h1>Trust &amp; Safety</h1><p>Report a concern or request a review of a decision.</p></div>
        </section>
        <div class="board-wrap company-results company-grid">
            @foreach ([
                ['flag', 'Report fraud or a scam', 'Use “Report this job” on a listing to flag it for review. For a private follow-up, send us the job link and a description of what happened.', route('guest.support.create', ['category' => 'fraud']), 'Report a concern'],
                ['shield-check', 'Appeal a suspension', 'You can submit an appeal while signed out. Use your account email and confirm the link we send to start your review.', route('guest.support.create', ['category' => 'appeal']), 'Start an appeal'],
                ['building-office', 'Dispute verification', 'Sign in to your employer account, open Companies and choose the verification decision you want reviewed.', route('employer.companies.index'), 'View companies'],
            ] as [$icon, $title, $copy, $url, $action])
                <section class="company-card py-6 gap-4">
                    <flux:icon :icon="$icon" class="size-7 text-sky-600"/><h2>{{ $title }}</h2><p>{{ $copy }}</p>
                    <a class="board-button mt-auto" href="{{ $url }}">{{ $action }} <flux:icon.arrow-right class="size-4"/></a>
                </section>
            @endforeach
        </div>
    </main>
    <x-board.footer/>
</x-board.layout>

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
        <section class="board-wrap pb-10">
            <h2 class="text-2xl font-bold">Before you share personal information</h2>
            <div class="trust-facts mt-4">
                <p>Find the company’s official website yourself. Call a published number to confirm the recruiter and opening, especially if someone wants to move to a private chat app.</p>
                <p>Never send money, buy gift cards or cash an equipment check to get hired. Keep passwords, one-time codes, bank details and identity documents out of chat.</p>
                <p>Use Report under a message or Report this job on a listing. To flag a business, open Employer details on its public page and choose Report company impersonation.</p>
            </div>
        </section>
        <section id="employer-indicators" class="board-wrap scroll-mt-28 pb-12">
            <h2 class="text-2xl font-bold">How employer indicators work</h2>
            <div class="trust-facts mt-4">
                <section>
                    <h3 class="font-bold">Verified business</h3>
                    <p>Our team checked the business and the owner’s authority to represent it. Verification is free and expires after a year unless renewed. A paid plan, posting approval or Founding Employer badge alone cannot earn this label.</p>
                    <p>Check each job and recruiter independently. A business review cannot guarantee the safety of an offer.</p>
                </section>
                <section>
                    <h3 class="font-bold">Member since</h3>
                    <p>This is when the company profile was created here. It tells you how long the company has had a presence on Car Business Jobs.</p>
                </section>
                <section>
                    <h3 class="font-bold">Usually responds</h3>
                    <p>We look at 90 days of Quick Apply submissions ending a week ago. At least 10 different applicants must qualify. We show the shortest period in which at least 80% received an update, interview invitation, offer or decision.</p>
                    <p>Unanswered submissions count. We exclude withdrawals before a reply, confidential jobs, samples and external applications. A missing label can mean there is too little history.</p>
                </section>
            </div>
        </section>
    </main>
</x-board.layout>

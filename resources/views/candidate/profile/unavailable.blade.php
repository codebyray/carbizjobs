<x-board.layout>
    <x-slot:head>
        <x-board.meta title="Profile preview" description="Review your profile audience." :canonical="route('candidate.privacy.index')" :indexable="false"/>
    </x-slot:head>
    <main class="company-directory">
        @include('candidate.profile.preview-bar')
        <div class="board-wrap py-12">
            <section class="rounded-2xl border border-slate-200 bg-white p-8 text-center">
                <flux:icon.lock-closed class="mx-auto mb-3 size-7 text-blue-700"/>
                <h1 class="text-2xl font-bold">Your profile is hidden from {{ $audience === 'visitor' ? 'public visitors' : 'approved employers' }}</h1>
                <p class="mt-2 text-slate-600">This audience cannot open your profile or its projects with your current settings.</p>
            </section>
        </div>
    </main>
</x-board.layout>

@php
    $page = config('information.'.$slug);
    $draft = \App\Support\PublicInformation::isDraft($slug);
    $email = \App\Models\PlatformSetting::option('contact_email');
    $phone = \App\Models\PlatformSetting::option('contact_phone');
@endphp
<x-board.layout>
    <x-slot:head>
        <x-board.meta :title="$page['title']" :description="$page['summary']" :canonical="route('info.'.$slug)" :indexable="!$draft"/>
    </x-slot:head>
    <main class="company-directory">
        <section class="board-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
            <div class="board-wrap"><h1>{{ $page['title'] }}</h1><p>{{ $page['summary'] }}</p></div>
        </section>
        <div class="board-wrap company-results grid items-start gap-6 lg:grid-cols-[2fr_1fr]">
            <article class="rounded-2xl border border-slate-200 bg-white p-6 md:p-9">
                @if ($draft)
                    <p class="mb-6 rounded-xl bg-amber-50 p-4 text-amber-950"><strong>Draft for review</strong> · This policy has not been approved or put into effect.</p>
                @elseif (!empty($page['effective_on']))
                    <p class="mb-6 text-sm text-slate-600">Effective <time datetime="{{ $page['effective_on'] }}">{{ \Carbon\CarbonImmutable::parse($page['effective_on'])->format('F j, Y') }}</time></p>
                @endif
                @foreach ($page['sections'] as $heading => $copy)
                    <section class="mb-6 last:mb-0">
                        <h2 class="mb-2 text-xl font-bold">{{ $heading }}</h2>
                        <p class="leading-7 text-slate-600">{{ $copy }}</p>
                    </section>
                @endforeach
            </article>
            <aside class="grid gap-4 rounded-2xl border border-slate-200 bg-white p-6">
                <h2 class="text-xl font-bold">Get in touch</h2>
                <a class="board-button" href="{{ route('guest.support.create') }}">Contact support <flux:icon.arrow-right class="size-4"/></a>
                @if ($slug === 'contact')
                    @if ($email)<a class="break-all" href="mailto:{{ $email }}">{{ $email }}</a>@endif
                    @if ($phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}">{{ $phone }}</a>@endif
                @endif
                <a class="font-semibold text-blue-700" href="{{ route('help.index') }}">Browse the Help Center</a>
                <a class="font-semibold text-blue-700" href="{{ route('safety') }}">Trust &amp; Safety</a>
            </aside>
        </div>
    </main>
</x-board.layout>

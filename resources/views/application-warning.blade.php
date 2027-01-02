<x-board.layout>
    <x-slot:head>
        <meta name="robots" content="noindex,nofollow">
        <title>Check the application link | Car Business Jobs</title>
    </x-slot:head>
    <main class="board-wrap py-12">
        <section class="mx-auto max-w-xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            <div class="mb-4 inline-flex rounded-xl bg-amber-100 p-3 text-amber-900"><flux:icon.shield-exclamation class="size-6"/></div>
            <h1 class="text-2xl font-bold">Check the application link</h1>
            <p class="mt-3 text-slate-600">You’re leaving Car Business Jobs for</p>
            <p class="my-3 rounded-lg bg-slate-100 p-3 font-semibold wrap-anywhere"><bdi>{{ $host }}</bdi></p>
            @foreach ($warnings as $warning)<p class="mt-2 font-semibold">{{ $warning }}</p>@endforeach
            <p class="my-4 text-slate-600">Check the opening on the employer’s official careers page. Never send money, login codes or bank details to apply.</p>
            <div class="flex flex-wrap items-center gap-4">
                <a class="board-button" href="{{ $back }}">Go back</a>
                <a class="board-clear" href="{{ $report }}" data-report-job="{{ $title }}" aria-haspopup="dialog" aria-controls="job-report">Report a concern</a>
            </div>
            <form method="POST" action="{{ $continue }}" class="mt-5 border-t border-slate-200 pt-4">
                @csrf
                <button type="submit" class="cursor-pointer text-sm font-semibold text-slate-600 underline underline-offset-4">Continue to external site</button>
            </form>
        </section>
    </main>
    <x-board.report-dialog/>
</x-board.layout>

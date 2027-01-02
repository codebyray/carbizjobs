@props(['text', 'reportable' => false])
@if ($warnings = \App\Services\RecruitmentSafety::prompts($text))
    <aside class="my-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-950" aria-label="Recruiting safety">
        <strong class="inline-flex items-center gap-1"><flux:icon.shield-exclamation class="size-4"/> Before you respond</strong>
        @foreach ($warnings as $warning)
            <p class="mt-1 text-amber-950!">{{ $warning }}</p>
        @endforeach
        @if ($reportable)
            <p class="mt-1 text-amber-950!">Use Report below to flag this message for review.</p>
        @else
            <a class="mt-1 inline-block font-semibold underline" href="{{ route('support.create', ['category' => 'fraud']) }}">Report a concern</a>
        @endif
    </aside>
@endif

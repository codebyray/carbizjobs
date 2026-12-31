@props(['job'])
@php($facts = \App\Support\AutomotiveDetails::facts($job))
@if ($facts)
    <div class="my-4 min-w-0 rounded-xl border border-[var(--line)] p-4 text-sm">
        <strong class="flex items-center gap-2"><flux:icon.wrench-screwdriver class="size-4 text-[var(--blue)]"/> Automotive details</strong>
        <dl class="mt-3 grid grid-cols-[repeat(auto-fit,minmax(min(100%,12rem),1fr))] gap-3 wrap-anywhere">
            @foreach ($facts as $label => $value)
                <div>
                    <dt class="text-xs">{{ $label }}</dt>
                    <dd class="mt-0.5 font-semibold">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
    </div>
@endif

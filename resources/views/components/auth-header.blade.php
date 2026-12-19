@props(['title', 'description'])

<header class="mb-1">
    <h1 class="text-[clamp(1.875rem,3vw,2.25rem)] leading-tight font-bold tracking-tight">{{ $title }}</h1>
    <p class="mt-2 text-[15px] leading-relaxed text-slate-600">{{ $description }}</p>
</header>

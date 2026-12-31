@props(['certificates'])
@if ($certificates?->isNotEmpty())
    <span class="my-1 flex flex-wrap items-center gap-2">
        @foreach ($certificates as $certificate)
            <x-credential-badge :label="$certificate->shared_label"/>
        @endforeach
    </span>
@endif

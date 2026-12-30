@props(['company'])
@if ($company->logoUrl())
    <img class="em-logo" src="{{ $company->logoUrl() }}" alt="" width="44" height="44" decoding="async" loading="lazy">
@else
    <span class="em-logo" aria-hidden="true">{{ Str::of($company->name)->explode(' ')->take(2)->map(fn ($word) => Str::substr($word, 0, 1))->implode('') }}</span>
@endif

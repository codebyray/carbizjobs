@props(['templatesOnly' => false])
@if (! $templatesOnly && (session('newsletter_error') || $errors->newsletter->any()))
    <x-portal-toast :error="true">{{ session('newsletter_error') ?? $errors->newsletter->first() }}</x-portal-toast>
@endif
@if (! $templatesOnly && session('notice'))
    <x-portal-toast>
        {{ session('notice') }}
        @if (session('savedCompany'))
            <a href="{{ route('candidate.employers.saved', ['company' => session('savedCompany')]) }}">Add private note</a>
        @endif
        @if (session('followCompany'))
            <a href="{{ route('candidate.following.index') }}">Manage follows</a>
        @endif
    </x-portal-toast>
@endif

<template id="board-toast">
    <x-portal-toast><span data-toast-text></span></x-portal-toast>
</template>
<template id="board-error-toast">
    <x-portal-toast :error="true">
        <span data-toast-text></span>
        <input type="text" aria-label="Link to copy" readonly hidden @click="$el.select()">
    </x-portal-toast>
</template>

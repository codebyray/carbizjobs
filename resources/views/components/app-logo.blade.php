@props(['sidebar' => false])
<a {{ $attributes->class('inline-flex items-center') }}>
    <img src="{{ asset('images/logo.png') }}" alt="Car Business Jobs" width="200" height="29" class="dark:hidden">
    <img src="{{ asset('images/logo_white.png') }}" alt="Car Business Jobs" width="200" height="29" class="hidden dark:block">
</a>

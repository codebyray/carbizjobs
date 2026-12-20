@props(['title'])
<x-layouts::app :title="$title">
    <div class="employer">
        @php($actionError = request()->routeIs('admin.users.*', 'admin.roles.*') ? $errors->first() : null)
        @if (session('notice') || $actionError)
            <x-portal-toast :error="(bool) $actionError" :message="$actionError ?: session('notice')" />
        @endif
        @if ($errors->any() && ! request()->routeIs('admin.users.*', 'admin.roles.*'))
            <div role="alert" class="message error">
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        {{ $slot }}
        @if (request()->routeIs('admin.*') && ! request()->routeIs('admin.users.show', 'admin.users.index'))
            <x-admin.confirm-action/>
        @endif
    </div>
</x-layouts::app>

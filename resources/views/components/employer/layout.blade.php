@props(['title'])
<x-layouts::app :title="$title">
    <div class="employer">
        @if (session('notice'))
            <div role="status" class="message success"><flux:icon.check-circle class="size-5"/> {{ session('notice') }}</div>
        @endif
        @if ($errors->any())
            <div role="alert" class="message error">
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        {{ $slot }}
    </div>
</x-layouts::app>

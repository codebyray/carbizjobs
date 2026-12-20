@props(['permissions'])
<div class="access-list">
    @forelse (collect($permissions)->groupBy(fn ($key) => Str::before($key, '.')) as $group => $keys)
        <div>
            <strong>{{ Str::headline($group) }}</strong>
            <div class="access-keys">
                @foreach ($keys as $key)
                    <code>{{ $key }}</code>
                @endforeach
            </div>
        </div>
    @empty
        <p>No permissions assigned.</p>
    @endforelse
</div>

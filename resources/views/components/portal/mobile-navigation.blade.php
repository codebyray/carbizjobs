@props(['links', 'employer', 'unread'])

@php
    $hiring = $employer && ! request()->routeIs('candidate.*');
    $tabs = ['home', $hiring ? 'applicants' : 'saved', 'shortcuts', $hiring ? 'pipeline' : 'applied', 'messages'];
    $shortcuts = array_diff_key($links, array_flip($tabs));
    $current = fn ($route) => $route === 'employer.listings.index'
        ? request()->routeIs($route, 'employer.listings.show', 'employer.listings.edit')
        : request()->routeIs(str_ends_with($route, '.index') ? substr($route, 0, -5).'*' : $route);
@endphp

<div class="portal-mobile" x-data>
    <nav class="portal-dock" aria-label="Mobile navigation">
        @foreach ($tabs as $key)
            @if ($key === 'shortcuts')
                <button type="button" x-ref="launcher" aria-controls="portal-shortcuts" aria-haspopup="dialog" @click="$refs.shortcuts.showModal()">
                    <span class="dock-launch"><flux:icon.squares-2x2 class="size-5" /></span>
                    Shortcuts
                </button>
            @elseif (isset($links[$key]))
                @php([$route, $label, $icon] = $links[$key])
                <a href="{{ route($route) }}" @if ($current($route)) aria-current="page" @endif>
                    <span class="dock-icon" @if ($key === 'messages') data-thread-badge @endif>
                        <flux:icon :icon="$icon" class="size-[22px]" />
                        @if ($key === 'messages' && $unread)
                            <span class="dock-count" data-unread-threads>{{ $unread }}<span class="sr-only"> unread conversations</span></span>
                        @endif
                    </span>
                    {{ $label }}
                </a>
            @endif
        @endforeach
    </nav>

    <dialog id="portal-shortcuts" x-ref="shortcuts" aria-labelledby="shortcuts-title"
        @close="$refs.launcher.focus({ preventScroll: true })"
        @click.self="$el.close()" @resize.window="if ($el.open && matchMedia('(min-width: 64rem)').matches) $el.close()">
        <div>
            <header>
                <h2 id="shortcuts-title">{{ $hiring ? 'Hiring shortcuts' : 'Candidate shortcuts' }}</h2>
                <form method="dialog">
                    <button type="submit" aria-label="Close shortcuts" autofocus><flux:icon.x-mark class="size-5" /></button>
                </form>
            </header>
            <nav aria-label="Quick links">
                @foreach ($shortcuts as $key => [$route, $label, $icon])
                    <a href="{{ route($route) }}" @if ($current($route)) aria-current="page" @endif>
                        <span><flux:icon :icon="$icon" class="size-5" /></span>
                        {{ $label }}
                        @if ($key === 'find')
                            <flux:icon.arrow-up-right class="ms-auto size-3.5" />
                            <span class="sr-only">on the public job board</span>
                        @endif
                    </a>
                @endforeach
            </nav>
        </div>
    </dialog>
</div>

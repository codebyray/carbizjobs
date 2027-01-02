@props(['quality', 'title', 'edit' => null, 'live' => false, 'id' => 'quality'])
@php
    $next = array_values($quality->missing)[0]['tip'] ?? 'All checks complete.';
@endphp
<details {{ $attributes }} id="{{ $id }}" class="em-card quality-panel" @if ($live) x-ref="quality" @else x-data x-init="if (location.hash === '#' + $el.id) $el.open = true" @endif>
    <summary>
        <span class="quality-ring" style="--completion: {{ $quality->score }}%" @if ($live) :style="{ '--completion': score + '%' }" @endif>
            <strong @if ($live) x-text="score + '%'" @endif>{{ $quality->score }}%</strong>
        </span>
        <span>
            <strong>{{ $title }}</strong>
            <span class="quality-tip" @if ($live) x-text="nextTip" @endif>{{ $next }}</span>
        </span>
        <flux:icon.chevron-down class="size-5"/>
    </summary>
    <div class="quality-checks">
        <p>These suggestions measure completeness. Your score doesn’t affect approval, price or placement.</p>
        @foreach ($quality->checks as $key => $check)
            <div @class(['quality-check', 'done' => !$live && $check['done']])
                 @if ($live) :class="{ done: done.{{ $key }} }" @endif>
                <span class="quality-tick"><flux:icon.check class="size-4"/></span>
                <span class="sr-only" @if ($live) x-text="done.{{ $key }} ? 'Complete' : 'Incomplete'" @endif>{{ $check['done'] ? 'Complete' : 'Incomplete' }}</span>
                <div>
                    <strong>{{ $check['label'] }}</strong>
                    <p>{{ $check['tip'] }}</p>
                </div>
                <span class="quality-points">{{ $check['points'] }} pts</span>
                @if ($live || $edit)
                    <a class="em-link" href="{{ $edit }}#{{ $check['anchor'] }}" aria-label="Edit {{ $check['label'] }}">Edit</a>
                @endif
            </div>
        @endforeach
    </div>
</details>

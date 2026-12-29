@props(['step'])
<ol class="setup-progress" aria-label="First job progress">
    @foreach (['Company', 'Job details', 'Preview & submit', 'Publication'] as $name)
        <li @class(['complete' => $loop->iteration < $step]) @if ($loop->iteration === $step) aria-current="step" @endif>
            <span>
                @if ($loop->iteration < $step)
                    <flux:icon.check class="size-4"/><span class="sr-only">Completed</span>
                @else
                    {{ $loop->iteration }}
                @endif
            </span>
            {{ $name }}
        </li>
    @endforeach
</ol>

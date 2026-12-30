@props(['progress', 'editing' => false])
@php
    $base = $editing ? '' : route('candidate.profile.edit');
@endphp
<section class="em-card setup-card" aria-label="Profile checklist">
    <div class="setup-top">
        <span class="em-kicker">Professional profile · {{ $progress->completed }} of {{ count($progress->checks) }} complete</span>
        @unless ($editing)
            <x-portal.welcome-tour/>
        @endunless
    </div>
    <ol class="setup-progress profile-steps">
        @foreach ($progress->checks as $key => $check)
            <li @class(['complete' => $check['done']]) @if ($key === $progress->next) aria-current="step" @endif>
                <span>
                    @if ($check['done'])
                        <flux:icon.check class="size-4"/><span class="sr-only">Completed</span>
                    @else
                        {{ $loop->iteration }}
                    @endif
                </span>
                <a href="{{ $base }}#setup-{{ $key }}">{{ $check['label'] }}</a>
            </li>
        @endforeach
    </ol>
    <div class="setup-next">
        <span class="quality-ring" style="--completion: {{ $progress->percent }}%"><strong>{{ $progress->percent }}%</strong></span>
        <div>
            @if ($progress->next)
                <h2>{{ $progress->checks[$progress->next]['label'] }}</h2>
                <p>{{ $progress->checks[$progress->next]['tip'] }}</p>
            @else
                <h2>Profile checklist complete</h2>
                <p>You can keep your profile private or choose who can see it under Visibility.</p>
            @endif
        </div>
        @if (! $editing && $progress->next)
            <a class="em-btn primary" href="{{ $base }}#setup-{{ $progress->next }}">
                {{ $progress->completed ? 'Continue profile' : 'Set up profile' }} <flux:icon.arrow-right class="size-4"/>
            </a>
        @endif
    </div>
    @if ($editing && $progress->next)
        <p class="setup-foot"><flux:icon.lock-closed class="size-4"/> Progress updates when you save. All steps can be completed privately.</p>
    @endif
</section>

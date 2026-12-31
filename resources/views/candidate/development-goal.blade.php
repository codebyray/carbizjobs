<article class="development-row development-goal" id="goal-{{ $goal->id }}">
    <div class="development-line">
        <h3>{{ $goal->title }}</h3>
        @if ($goal->completed_on)
            <span class="em-badge active">Completed {{ $goal->completed_on->format('M j, Y') }}</span>
        @elseif ($goal->target_on)
            <span class="em-badge {{ $goal->target_on->lt(today()) ? 'rejected' : 'draft' }}">
                {{ $goal->target_on->lt(today()) ? 'Overdue' : 'Target' }} · {{ $goal->target_on->format('M j, Y') }}
            </span>
        @endif
    </div>
    @if (isset($roles[$goal->role]))
        <a class="em-link" href="{{ route('candidate.development.index', ['role' => $goal->role]) }}#next-steps">{{ $roles[$goal->role]['title'] }} →</a>
    @endif
    @if ($goal->milestones)
        <div class="development-progress">
            <progress value="{{ $goal->done() }}" max="{{ count($goal->milestones) }}" aria-label="Milestones for {{ $goal->title }}"></progress>
            <small>{{ $goal->done() }} of {{ count($goal->milestones) }} milestones</small>
        </div>
        <ul>
            @foreach ($goal->milestones as $index => $step)
                <li>
                    <form method="POST" action="{{ route('candidate.development.goals.toggle', [$goal, $index]) }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="revision" value="{{ $goal->revision }}">
                        <button class="development-step" aria-pressed="{{ $step['completed_on'] ? 'true' : 'false' }}" @disabled(! $editable || $goal->completed_on)>
                            @if ($step['completed_on'])
                                <flux:icon.check-circle class="size-5 shrink-0"/>
                            @else
                                <span aria-hidden="true" class="size-5 shrink-0 rounded-full border-2 border-current opacity-50"></span>
                            @endif
                            <span class="step-label">{{ $step['title'] }}</span>
                            @if ($step['completed_on'])<small>{{ $step['completed_on'] }}</small>@endif
                        </button>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif
    @if ($editable)
        <div class="development-buttons mt-4">
            @if ($goal->completed_on || $goal->done() === count($goal->milestones))
                <form method="POST" action="{{ route('candidate.development.goals.toggle', $goal) }}">
                    @csrf @method('PATCH')
                    <input type="hidden" name="revision" value="{{ $goal->revision }}">
                    <button class="em-btn compact primary">{{ $goal->completed_on ? 'Reopen goal' : 'Complete goal' }}</button>
                </form>
            @endif
            @include('candidate.development-actions', ['kind' => 'goals', 'item' => $goal])
        </div>
    @endif
</article>

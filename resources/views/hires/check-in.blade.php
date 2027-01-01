@php
    $mine = $owner ? $hire->employer_confirmed_at : $hire->candidate_confirmed_at;
    $both = $hire->employer_confirmed_at && $hire->candidate_confirmed_at;
    $name = $terms['candidate'];
    $startDate = $hire->startDay()->format('M j, Y');
    $prompt = $mine ? 'Remove your confirmation? The other person’s response will stay unchanged.'
        : ($owner ? "Confirm that $name started work on $startDate?" : "Confirm that you started work on $startDate?");
@endphp
<section class="em-card scroll-mt-28" id="check-in">
    <header class="portal-section-title flex-wrap gap-2">
        <h2><flux:icon.check-circle class="size-5"/> First-day confirmation</h2>
        <span class="em-badge {{ $both ? 'active' : 'pending' }}">{{ $both ? 'Both confirmed' : 'Pending' }}</span>
    </header>
    <div class="offer-body">
        <p>{{ $both ? 'You’ve both confirmed the start.' : 'Confirm only after work has started. Each person confirms separately.' }}</p>
        <p><strong>Start date · {{ $startDate }}</strong><br>If the date changed, update the start details before confirming.</p>
        <dl>
            @foreach (['candidate_confirmed_at' => 'Candidate', 'employer_confirmed_at' => 'Employer'] as $field => $role)
                <div>
                    <dt>{{ $role }}{{ ($role === 'Employer') === $owner ? ' (you)' : '' }}</dt>
                    <dd>{{ $hire->$field?->setTimezone($zone)->format('M j, Y · g:i A T') ?? 'Awaiting confirmation' }}</dd>
                </div>
            @endforeach
        </dl>
        @can('applications.own.update')
            <form method="post" data-confirm="{{ $prompt }}" action="{{ route('hires.check-in', $hire) }}">
                @csrf @method('PATCH')
                <input type="hidden" name="version" value="{{ $hire->version }}">
                <input type="hidden" name="revision" value="{{ $owner ? $hire->employer_check_in_revision : $hire->candidate_check_in_revision }}">
                <input type="hidden" name="action" value="{{ $mine ? 'undo' : 'confirm' }}">
                <button class="em-btn {{ $mine ? '' : 'primary' }}">
                    <flux:icon :icon="$mine ? 'arrow-uturn-left' : 'check'" class="size-4"/>
                    {{ $mine ? 'Undo my confirmation' : ($owner ? 'Confirm new hire started' : 'Confirm I started') }}
                </button>
            </form>
        @endcan
    </div>
</section>

@php
    $today = now(\App\Models\PipelineEntry::TIMEZONE)->toDateString();
    $date = $card->follow_up_on?->toDateString();
@endphp
<section class="pipeline-follow">
    <h3>Recruiting follow-up</h3>
    @if ($date)
        <p>{{ $card->followUpLabel() }}</p>
    @endif
    <form data-follow="{{ route('employer.pipeline.show', $card) }}" method="post" action="{{ route('employer.pipeline.follow-up', $card) }}">
        @csrf @method('PATCH')
        <input type="hidden" name="revision" value="{{ $card->revision }}">
        <input type="hidden" name="action" value="schedule">
        <input aria-label="Follow-up date" type="date" name="follow_up_on" required min="{{ $today }}" value="{{ $date >= $today ? $date : '' }}">
        <button class="em-btn primary">{{ $date ? 'Reschedule' : 'Set follow-up' }}</button>
    </form>
    @if ($date)
        <div class="em-row">
            @foreach (['complete'=>'Mark complete','clear'=>'Clear'] as $action=>$label)
                <form data-follow="{{ route('employer.pipeline.show', $card) }}" method="post" action="{{ route('employer.pipeline.follow-up', $card) }}" @if ($action==='clear') data-confirm="Remove this follow-up and stop its reminders?" @endif>
                    @csrf @method('PATCH')
                    <input type="hidden" name="revision" value="{{ $card->revision }}">
                    <input type="hidden" name="action" value="{{ $action }}">
                    <button class="em-btn {{ $action === 'clear' ? 'danger' : '' }}">{{ $label }}</button>
                </form>
            @endforeach
        </div>
    @endif
    <small>Reminders start at 9 a.m. Eastern. The owner and assigned recruiter can receive reminders.</small>
</section>

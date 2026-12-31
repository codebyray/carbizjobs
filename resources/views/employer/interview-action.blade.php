@php
    $meeting = $entry->latestInterview;
    $action = null;
    $status = null;
    if ($meeting && !$meeting->canRetry() && $meeting->attendance !== 'completed') {
        $action = [route('interviews.show', $meeting), $meeting->canRecord() && !$meeting->attendance ? 'Record attendance' : 'View interview'];
    } elseif ($eligible && !$entry->invited_at) {
        if ($waiting) {
            $status = 'Waiting for candidate information';
        } else {
            $action = [route('employer.applicants.compose', ['applications' => [$entry->id], 'interview' => 1]), 'Invite to interview'];
        }
    } elseif ($eligible && $meeting?->status === 'cancelled') {
        $action = [route('interviews.application.create', $entry), 'Reschedule interview'];
    } elseif ($eligible && $entry->interview_reply === 'interested') {
        $action = [route('interviews.application.create', $entry), $meeting?->attendance === 'completed' ? 'Schedule next round' : 'Schedule interview'];
    } elseif ($eligible && !$entry->replied_at) {
        $status = 'Awaiting interview reply';
    } elseif ($eligible && $entry->interview_reply === 'declined') {
        $status = 'Interview declined';
    }
@endphp
@if ($action)
    <a @class(['em-btn', 'primary' => $primaryInterviewAction ?? true, 'compact' => $compactInterviewAction ?? true]) href="{{ $action[0] }}" data-interview-action>
        <flux:icon.calendar-days class="size-4"/> {{ $action[1] }}
    </a>
@elseif ($status && !isset($guide))
    <small>{{ $status }}</small>
@endif

@php($appointment = $submission->hired_at ? null : $submission->latestInterview)
<span @class([
    'em-badge',
    'draft' => ! $submission->withdrawn_at && ! $submission->reviewed_at,
    'active' => $appointment ? $appointment->active_until->isFuture()
        : ! $submission->withdrawn_at && $submission->reviewed_at && ! $submission->rejected_at && $submission->interview_reply !== 'declined',
])>{{ $appointment ? 'Interview · '.$appointment->label() : $submission->status() }}</span>

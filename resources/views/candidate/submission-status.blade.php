<span @class([
    'em-badge',
    'draft' => ! $submission->withdrawn_at && ! $submission->reviewed_at,
    'active' => ! $submission->withdrawn_at && $submission->reviewed_at && ! $submission->rejected_at && $submission->interview_reply !== 'declined',
])>{{ $submission->status() }}</span>

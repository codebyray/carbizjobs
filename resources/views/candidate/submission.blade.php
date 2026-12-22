<x-employer.layout title="Application details">
    <div class="em-editor">
        <a class="em-link" href="{{ route('candidate.submissions.index') }}">← Submitted applications</a>
        <div class="em-heading">
            <div>
                <h1>{{ $submission->job_title }}</h1>
                <p>{{ $submission->company_name }} · Application #{{ $submission->id }}</p>
            </div>
            @include('candidate.submission-status')
        </div>
        @if ($offer)
            <div class="em-card em-fields">
                <div class="em-row">
                    <h2>Job offer</h2>
                    <span class="em-badge draft">{{ ucfirst($offer->state()) }}</span>
                    <a class="em-btn primary" href="{{ route('offers.show', $offer) }}"><flux:icon.document-text class="size-4"/> View offer</a>
                </div>
            </div>
        @endif
        @if (! $submission->withdrawn_at && ! $submission->hired_at && ($submission->invited_at || $submission->rejected_at))
            <section class="em-card submission-panel">
                <header><h2><flux:icon.envelope class="size-5"/> {{ $submission->rejected_at ? 'Hiring decision' : $submission->invitation->label().' invitation' }}</h2></header>
                <div class="submission-body">
                    @if ($submission->rejected_at)
                        <p>{{ \App\Enums\ApplicationTemplate::Rejection->message() }}</p>
                    @elseif ($submission->latestInterview)
                        @include('interviews.application', ['meeting' => $submission->latestInterview, 'candidateView' => true])
                    @elseif ($submission->replied_at)
                        <p>{{ $submission->interview_reply === 'interested'
                            ? 'You expressed interest. When the employer offers times, you can choose one here or in Interviews.'
                            : 'You declined this invitation. The employer has received your response.' }}</p>
                    @elseif ($canReply && ! in_array($offer?->state(), ['pending', 'accepted'], true))
                        <p>{{ $submission->invitation->message() }}</p>
                        <div class="em-row interview-reply">
                            @foreach (['interested' => 'I’m interested', 'declined' => 'Decline invitation'] as $reply => $label)
                                <form method="POST" action="{{ route('candidate.submissions.reply', $submission) }}"
                                    data-confirm="{{ $reply === 'interested' ? 'The employer will see your interest and can send you times to choose from.' : 'The employer will see that you declined. Your application will stay on file.' }} You can only respond once.">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="reply" value="{{ $reply }}">
                                    <button @class(['em-btn', 'primary' => $reply === 'interested'])>
                                        <flux:icon :icon="$reply === 'interested' ? 'check' : 'x-mark'" class="size-4"/> {{ $label }}
                                    </button>
                                </form>
                            @endforeach
                        </div>
                    @else
                        <p>This invitation is unavailable for replies.</p>
                    @endif
                </div>
            </section>
        @endif
        <section class="em-card submission-panel">
            <header><h2><flux:icon.clock class="size-5"/> Application history</h2></header>
            <ol class="submission-body">
                @foreach ([
                    'Submitted' => $submission->created_at,
                    'Reviewed by employer' => $submission->reviewed_at,
                    $submission->invitation?->label().' invitation' => $submission->invited_at,
                    $submission->interview_reply === 'interested' ? 'You expressed interest' : 'You declined' => $submission->replied_at,
                    'Hired' => $submission->hired_at,
                    'Not selected' => $submission->rejected_at,
                    'Withdrawn' => $submission->withdrawn_at,
                ] as $label => $date)
                    @if ($date)
                        <li><strong>{{ $label }}</strong><time datetime="{{ $date->toAtomString() }}">{{ $date->format('M j, Y · g:i A T') }}</time></li>
                    @endif
                @endforeach
            </ol>
            @if ($submission->withdrawn_at)
                <p class="submission-body">The employer can no longer view this application here. You can only apply once per listing.</p>
            @endif
        </section>
        @php($applicant = $submission->applicant)
        <section class="em-card submission-panel">
            <header><h2><flux:icon.paper-airplane class="size-5"/> What you sent</h2></header>
            <div class="submission-body">
                <strong>{{ $applicant['name'] }}</strong>
                <p>{{ $applicant['email'] }}</p>
                <p>Sharing at submission · {{ $submission->share_with_recruiter ? 'Listing owner and assigned recruiter' : 'Listing owner only' }}</p>
                @include('candidate.application-content', ['fileRoute' => 'candidate.submissions.resume', 'entry' => $submission])
            </div>
        </section>
        <div class="em-row">
            @if ($submission->listing)
                <a class="em-btn" href="{{ $submission->listing->publicUrl() }}">View listing <flux:icon.arrow-up-right class="size-4"/></a>
            @endif
            @can('applications.own.withdraw')
                @unless ($submission->withdrawn_at)
                    <form method="POST" action="{{ route('candidate.submissions.withdraw', $submission) }}"
                        data-confirm="This removes your application for {{ $submission->job_title }} and any attached resume from the employer’s inbox and revokes recruiter access. {{ $submission->hired_at ? 'You may lose access to your offer letter. Withdrawing does not reverse a confirmed hire.' : 'This also cancels any active interview and pending offer for this application. Remove downloaded events from your calendar.' }} You can’t reapply to this listing.">
                        @csrf
                        @method('PATCH')
                        <button class="em-btn danger">Withdraw application</button>
                    </form>
                @endunless
            @endcan
        </div>
    </div>
    @include('support.preview', ['previewId' => 'application-preview', 'previewTitle' => 'Submitted resume'])
</x-employer.layout>

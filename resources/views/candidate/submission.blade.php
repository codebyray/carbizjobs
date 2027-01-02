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
        @php
            $last = $submission->communications->first();
            $appointment = $submission->latestInterview;
            $closed = $submission->withdrawn_at || $submission->hired_at || $submission->rejected_at;
            $guidance = ! $closed && ! $offer && $submission->interview_reply !== 'declined'
                && ($appointment ? $last?->followsInterview($appointment) : (! $submission->invited_at || $last?->kind === $submission->invitation))
                ? $last : null;
        @endphp
        <section class="em-card submission-panel application-next">
            <header><h2><flux:icon.arrow-right-circle class="size-5"/> {{ $closed ? 'Application outcome' : 'What’s next' }}</h2></header>
            <div class="submission-body">
                @if ($submission->withdrawn_at)
                    <p>The employer can no longer view this application here. You can only apply once per listing.</p>
                @elseif ($submission->hired_at)
                    <p>Your hire is confirmed. Follow the start instructions you agreed on with the employer.</p>
                @elseif ($submission->rejected_at)
                    <p>The employer decided not to move forward. You can read their decision below.</p>
                @elseif (in_array($offer?->state(), ['pending', 'accepted'], true))
                    <p>{{ $offer->state() === 'pending' ? 'Review your offer and respond before it expires.' : 'You accepted the offer. The employer will confirm the hire.' }}</p>
                @elseif ($canAnswer)
                    <p>The employer requested more information. <a class="em-link" href="#application-answer">Reply to the question below ↓</a></p>
                @elseif ($appointment)
                    @include('interviews.application', ['meeting' => $appointment, 'candidateView' => true])
                @elseif ($submission->replied_at)
                    <p>{{ $submission->interview_reply === 'interested'
                        ? 'You expressed interest. When the employer offers times, you can choose one here or in Interviews.'
                        : 'You declined this invitation. The employer has received your response.' }}</p>
                @elseif ($canReply)
                    <p>Read the {{ strtolower($submission->invitation->label()) }} invitation below, then let the employer know if you’re interested.</p>
                @elseif ($submission->invited_at || $last?->awaitingAnswer())
                    <p>This request is unavailable for replies.</p>
                @elseif (! $guidance?->next_steps && ! $guidance?->expected_response_on)
                    <p>{{ $submission->reviewed_at ? 'The employer has reviewed your application.' : 'Your application is with the employer.' }} No response date has been shared.</p>
                @endif
                @if ($guidance?->next_steps)
                    <x-recruitment-safety :text="$guidance->next_steps"/>
                    <div><strong>Next steps from the employer</strong><p class="whitespace-pre-line">{{ $guidance->next_steps }}</p></div>
                @endif
                @if ($guidance?->expected_response_on)
                    @php($passed = $guidance->expected_response_on->toDateString() < now('America/New_York')->toDateString())
                    <div class="application-estimate">
                        <flux:icon.calendar-days class="size-5"/>
                        <div>
                            <strong>{{ $passed ? 'Expected response date passed' : 'Expected response by' }} · {{ $guidance->expected_response_on->format('M j, Y') }}</strong>
                            <p>{{ $passed ? 'The employer’s estimate has passed. Your application is still open.' : 'An estimate from the employer, in Eastern time.' }}</p>
                        </div>
                    </div>
                @endif
                @if ($offer)
                    <div class="em-row">
                        <strong>Job offer · {{ ucfirst($offer->state()) }}</strong>
                        <a class="em-btn primary" href="{{ route('offers.show', $offer) }}"><flux:icon.document-text class="size-4"/> View offer</a>
                    </div>
                @endif
                @if (! $closed && $canReply && ! in_array($offer?->state(), ['pending', 'accepted'], true))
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
                @endif
            </div>
        </section>
        @include('candidate.hiring-feedback.prompt')
        @include('candidate.application-timeline')
        @php($applicant = $submission->applicant)
        <section class="em-card submission-panel">
            <header><h2><flux:icon.paper-airplane class="size-5"/> What you sent</h2></header>
            <div class="submission-body">
                <strong>{{ $applicant['name'] }}</strong>
                <p>{{ $applicant['email'] }}</p>
                <p>Sharing at submission · {{ $submission->share_with_recruiter ? 'Listing owner and assigned recruiter' : 'Listing owner only' }}</p>
                @if ($submission->relationLoaded('portfolioProjects') && $submission->portfolioProjects->isNotEmpty())
                    <div class="grid gap-3">
                        <h3 class="font-bold">Linked projects</h3>
                        <p>These links show your current work. Removing a link here leaves your <a class="em-link" href="{{ route('candidate.portfolio.index') }}">profile portfolio</a> unchanged.</p>
                        @foreach ($submission->portfolioProjects as $project)
                            <div class="em-row justify-between wrap-anywhere">
                                <strong>{{ $project->title }}</strong>
                                @can('applications.own.withdraw')
                                    <form method="POST" action="{{ route('candidate.submissions.portfolio.remove', [$submission, $project]) }}"
                                          data-confirm="Remove this link from the application? You won’t be able to add it back.">
                                        @csrf @method('DELETE')
                                        <button class="em-btn compact"><flux:icon.x-mark class="size-4"/> Remove link<span class="sr-only"> to {{ $project->title }}</span></button>
                                    </form>
                                @endcan
                            </div>
                        @endforeach
                    </div>
                @endif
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

<x-employer.layout title="Application details">
    <div class="em-editor">
        <a class="em-link" href="{{ route('candidate.submissions.index') }}">← Submitted applications</a>
        <div class="em-heading">
            <div>
                <h1>{{ $submission->job_title }}</h1>
                <p>{{ $submission->company_name }}</p>
            </div>
            @include('candidate.submission-status')
        </div>
        <section class="em-card submission-panel">
            <header><h2><flux:icon.clock class="size-5"/> Application history</h2></header>
            <ol class="submission-body">
                @foreach (['Submitted' => $submission->created_at, 'Reviewed by employer' => $submission->reviewed_at, 'Withdrawn' => $submission->withdrawn_at] as $label => $date)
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
                        data-confirm="This removes your application for {{ $submission->job_title }} and any attached resume from the employer’s inbox and revokes recruiter access. They may already have saved a copy. You can’t reapply to this listing.">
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

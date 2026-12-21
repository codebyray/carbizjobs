<section class="em-card submission-panel" id="applicants" aria-labelledby="applicants-title">
    <header>
        <h2 id="applicants-title"><flux:icon.inbox class="size-5"/> Applications</h2>
        <span class="em-badge draft">{{ $submissions->total() }}</span>
    </header>
    @forelse ($submissions as $entry)
        @php($applicant = $entry->applicant)
        <details>
            <summary>
                <div class="em-main">
                    <strong>{{ $applicant['name'] }}</strong>
                    <p>Submitted {{ $entry->created_at->format('M j, Y') }}</p>
                </div>
                <span class="em-badge {{ $entry->reviewed_at ? 'active' : 'draft' }}">{{ $entry->reviewed_at ? 'Reviewed' : 'New' }}</span>
                <flux:icon.chevron-down class="size-4"/>
            </summary>
            <div class="submission-body">
                @include('candidate.application-content', ['fileRoute' => 'employer.applicants.resume', 'entry' => $entry])
                <div class="em-row">
                    <a class="em-link" href="mailto:{{ $applicant['email'] }}">{{ $applicant['email'] }}</a>
                    @can('applications.own.update')
                        @unless ($entry->reviewed_at)
                            <form method="POST" action="{{ route('employer.applicants.review', $entry) }}"
                                data-confirm="{{ $applicant['name'] }} will see that you reviewed this application.">
                                @csrf
                                @method('PATCH')
                                <button class="em-btn compact primary"><flux:icon.check class="size-4"/> Mark reviewed</button>
                            </form>
                        @endunless
                    @endcan
                </div>
            </div>
        </details>
    @empty
        <p class="submission-body">Applications will appear here when candidates apply. Only you can view them.</p>
    @endforelse
    @if ($submissions->hasPages())
        <div class="submission-body">{{ $submissions->links() }}</div>
    @endif
</section>
@include('support.preview', ['previewId' => 'application-preview', 'previewTitle' => 'Submitted resume'])

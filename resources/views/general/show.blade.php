<x-employer.layout title="General application">
    <div class="em-editor">
        <a class="em-link" href="{{ route($employer ? 'employer.general.index' : 'candidate.general.index') }}">← General applications</a>
        <div class="em-heading">
            <div class="min-w-0 wrap-anywhere">
                <h1>{{ $employer ? $entry->applicant['name'] : $entry->company_name }}</h1>
                <p>{{ $employer ? $entry->company_name.' · ' : '' }}{{ $entry->department }} · #{{ $entry->id }} · Sent {{ $entry->consented_at->format('M j, Y') }}</p>
            </div>
            <span class="em-badge">{{ $entry->statusLabel() }}</span>
        </div>
        @if ($entry->closed_at)
            <section class="em-card em-fields">
                <h2>{{ $entry->withdrawn ? 'You withdrew this application' : 'The employer closed this application' }}</h2>
                <p>{{ $entry->closed_at->format('M j, Y') }} · This application and any linked talent pool entries are no longer available to the employer.</p>
            </section>
        @else
            @php($applicant = $entry->applicant)
            <section class="em-card em-fields wrap-anywhere">
                <div class="em-row">
                    <h2>General application</h2>
                    @if ($employer && !$entry->reviewed_at)
                        @can('applications.own.update')
                            <form method="post" action="{{ route('employer.general.review', $entry) }}" data-confirm="Mark this general application as reviewed and notify the candidate?">
                                @csrf @method('PATCH')
                                <input type="hidden" name="action" value="review">
                                <button class="em-btn primary compact"><flux:icon.check class="size-4"/> Mark reviewed</button>
                            </form>
                        @endcan
                    @elseif ($entry->reviewed_at)
                        <small>Reviewed {{ $entry->reviewed_at->format('M j, Y') }}</small>
                    @endif
                </div>
                <div><strong>Contact</strong><p>{{ $applicant['name'] }} · {{ $applicant['email'] }}</p></div>
                <div class="em-pair">
                    <div><strong>Positions of interest</strong><p>{{ $applicant['positions'] }}</p></div>
                    <div><strong>Preferred location</strong><p>{{ $applicant['location'] }}</p></div>
                </div>
                <div><strong>Introduction</strong><p class="whitespace-pre-line">{{ $applicant['introduction'] }}</p></div>
                @if (isset($applicant['resume']))
                    <div class="em-row">
                        <strong>{{ $applicant['resume']['filename'] }}</strong>
                        @if ($resume = $entry->sharedResume())
                            @if ($employer)
                                @include('candidate.document-actions', ['document' => $resume, 'url' => route('employer.general.resume', $entry)])
                            @else
                                <span>Shared with owner</span>
                            @endif
                        @else
                            <span>No longer shared</span>
                        @endif
                    </div>
                @endif
            </section>
            <section class="em-card em-fields">
                <div class="em-row">
                    <h2>Talent community</h2>
                    <span class="em-badge {{ $entry->isMember() ? 'active' : '' }}">{{ $entry->isMember() ? 'Joined' : ($entry->left_at ? 'Left' : 'Application only') }}</span>
                </div>
                @if ($entry->isMember())
                    @if ($employer)
                        <p>This candidate agreed to future job contact and private talent pools for this company. Only you can view the entry.</p>
                        <x-employer.pool-button :general="$entry" :company-id="$entry->employer_id"/>
                    @else
                        <p>The company owner may contact you about future jobs and save this application in private talent pools.</p>
                        @can('applications.own.withdraw')
                            <form method="post" action="{{ route('candidate.general.withdraw', $entry) }}" data-confirm="Remove linked talent pool entries and end permission for future outreach? Your application will remain open.">
                                @csrf @method('PATCH')
                                <input type="hidden" name="action" value="leave">
                                <button class="em-btn"><flux:icon.user-minus class="size-4"/> Leave community</button>
                            </form>
                        @endcan
                    @endif
                @else
                    <p>{{ $employer ? 'Contact this candidate only about this application. They have not authorized future outreach or talent pools.' : 'Only this application is shared. You are outside this company’s talent community.' }}</p>
                @endif
            </section>
            @can($employer ? 'applications.own.update' : 'applications.own.withdraw')
                <form method="post" action="{{ route($employer ? 'employer.general.review' : 'candidate.general.withdraw', $entry) }}"
                      data-confirm="This permanently removes the shared details, resume access and linked talent pool entries. Previously downloaded copies may remain.">
                    @csrf @method('PATCH')
                    <input type="hidden" name="action" value="{{ $employer ? 'close' : 'withdraw' }}">
                    <button class="em-btn danger"><flux:icon.x-circle class="size-4"/> {{ $employer ? 'Close application' : 'Withdraw application' }}</button>
                </form>
            @endcan
        @endif
    </div>
    @if ($employer && isset($resume)) @include('support.preview', ['previewId' => 'application-preview', 'previewTitle' => 'Resume preview']) @endif
</x-employer.layout>

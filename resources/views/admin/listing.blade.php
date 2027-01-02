@php
    $status = $job->effectiveStatus()->value;
    $url = route('admin.listings.review', $job);
@endphp
<x-employer.layout title="Job review">
    <div class="portal-review">
        <a class="em-link" href="{{ route('admin.dashboard') }}">← Review queue</a>
        <div class="em-heading">
            <h1>Job review</h1>
            <span class="em-badge {{ $status }}">{{ $job->effectiveStatus()->label() }}</span>
        </div>
        <div class="portal-review-body">
            <div>
                <section class="em-card em-fields">
                    <div class="em-row">
                        <x-employer.logo :company="$company"/>
                        <div class="em-main">
                            <a href="{{ route('admin.companies.show', $company) }}" class="em-link">{{ $company->name }} →</a>
                            <p>{{ $company->user->email }}</p>
                        </div>
                        <span class="em-badge {{ $company->status->value }}">{{ ucfirst($company->status->value) }}</span>
                    </div>
                    <div>
                        <p>{{ $job->category->department->name }} · {{ $job->category->name }}</p>
                        @if ($job->employer_feed_id)
                            <p>Employer feed · {{ $job->feed_job_id }} · Closes by {{ $job->feed_deadline->format('M j, Y · H:i T') }}</p>
                            @can('settings.manage')
                                <a class="em-link" href="{{ route('admin.employer-feeds.show', $job->employer_feed_id) }}">View feed →</a>
                            @endcan
                        @endif
                        @if ($job->submitted_at)
                            <p>Submitted {{ $job->submitted_at->format('M j, Y · g:i A T') }}</p>
                        @endif
                        @if ($job->expires_at && $job->status->value === 'published')
                            <p>Term ends {{ $job->expires_at->format('M j, Y · g:i A T') }}</p>
                        @endif
                    </div>
                    <div>
                        @if ($job->acceptsOnSite())
                            <strong>Applications on Car Business Jobs</strong>
                            @include('employer.listings.questions', ['listing' => $job])
                        @else
                            <strong>{{ $job->link_type->value === 'apply' ? 'Application link' : 'Job details link' }}</strong>
                            <p>{{ $job->apply_url }}</p>
                            @foreach (\App\Services\RecruitmentSafety::application($job) as $warning)
                                <p class="font-semibold text-amber-800 dark:text-amber-200">{{ $warning }}</p>
                            @endforeach
                        @endif
                    </div>
                </section>
                <h2 class="mb-4">Candidate preview</h2>
                @if ($job->is_confidential)
                    <div class="message">Confidential listing. Check the text and destination for identifying details.</div>
                @endif
                <x-board.job :job="$job" :preview="true"/>
            </div>
            <aside>
                @if ($company->status->value !== 'active')
                    <div class="message">
                        <div>Jobs from this company can’t go live until the profile is approved.
                            <a class="em-link" href="{{ route('admin.companies.show', $company) }}">Review company →</a>
                        </div>
                    </div>
                @endif
                @if ($company->user_id !== auth()->id())
                    @if ($status === 'pending')
                        <section class="em-card em-fields">
                            <h2>Job decision</h2>
                            @if ($company->status->value === 'active')
                                @can('jobs.publish')
                                    <x-admin.decision :subject="$job->title" :url="$url" :version="$version" action="publish" :label="$job->employer_feed_id ? 'Publish feed job' : 'Publish free for '.\App\Models\JobListing::termDays().' days'"/>
                                    <hr>
                                @endcan
                            @endif
                            <x-admin.decision :subject="$job->title" :url="$url" :version="$version" action="reject" label="Request job changes" :feedback="true"/>
                        </section>
                    @elseif ($status === 'published')
                        <section class="em-card em-fields">
                            <h2>Remove from the board</h2>
                            <p>{{ $job->employer_feed_id ? 'Closing blocks future imports of this job ID.' : 'The employer can edit and resubmit the closed job for another review.' }}</p>
                            <x-admin.decision :subject="$job->title" :url="$url" :version="$version" action="close" label="Close listing" :feedback="true"/>
                        </section>
                    @endif
                @endif
            </aside>
        </div>
        <x-admin.history :reviews="$reviews"/>
        <a class="em-link" href="{{ route('admin.listings.index') }}">All jobs →</a>
    </div>
</x-employer.layout>

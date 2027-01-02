<x-employer.layout title="Reported jobs">
    <div class="em-heading">
        <div><h1>Reported jobs</h1><p>Use the listing or provider controls to change visibility. Resolving a report only closes the review.</p></div>
    </div>
    <nav class="em-tabs" aria-label="Report status">
        <a href="{{ route('admin.reports.index') }}" @if (!$reviewed && !request()->has('report')) aria-current="page" @endif>Open</a>
        <a href="{{ route('admin.reports.index',['reviewed'=>1]) }}" @if ($reviewed) aria-current="page" @endif>Reviewed</a>
    </nav>
    @forelse ($reports as $report)
        @php($job = $report->jobListing ?? $report->externalJob)
        <article class="em-card em-fields">
            <div class="em-row"><span class="em-badge">{{ App\Models\JobReport::REASONS[$report->reason] }}</span>
                <small>Report #{{ $report->id }} · {{ $report->created_at->diffForHumans() }}</small>
            </div>
            <h2>{{ $job?->title ?? 'Listing removed' }}</h2>
            @if ($job?->apply_url)
                @foreach (\App\Services\RecruitmentSafety::application($job) as $warning)
                    <p class="font-semibold text-amber-800 dark:text-amber-200">{{ $warning }}</p>
                @endforeach
            @endif
            @if ($report->details)<p class="whitespace-pre-line">{{ $report->details }}</p>@endif
            <div class="em-row">
                @if ($report->jobListing && $report->jobListing->status !== App\Enums\ListingStatus::Draft && auth()->user()->can(['jobs.view','employers.view']))
                    <a href="{{ route('admin.listings.show',$job) }}" class="em-link">Review listing →</a>
                @elseif ($report->externalJob)
                    <span>via {{ $job->source->name }}</span>
                    @if (auth()->user()->can('settings.manage') && isset(config('job-feeds')[$job->source->slug]))
                        <a class="em-link" href="{{ route('admin.feeds.show',[$job->source->slug,'search'=>$job->title]) }}#inventory">Review provider listing →</a>
                    @endif
                @endif
                @if ($job)<a class="em-link" href="{{ $job->publicUrl() }}">Public page →</a>@endif
            </div>
            @can('support.manage')
                @foreach ($report->tickets as $case)
                    <a class="em-link" href="{{ route('admin.support.show', $case) }}">Related case {{ $case->number() }} →</a>
                @endforeach
            @endcan
            @if ($report->reviewed_at)
                <p>{{ ucfirst($report->resolution) }} by {{ $report->reviewer?->name ?? 'Former reviewer' }} · {{ $report->reviewed_at->format('M j, Y') }}</p>
            @else
                <form data-confirm="Report #{{ $report->id }} · {{ $job?->title ?? 'Listing removed' }}" method="POST" action="{{ route('admin.reports.resolve',$report) }}" class="em-row">
                    @csrf @method('PATCH')
                    <button class="em-btn primary" name="resolution" value="resolved">Mark resolved</button>
                    <button class="em-btn" name="resolution" value="dismissed">Dismiss</button>
                    @if ($report->canConfirmViolation(auth()->user()))
                        <button class="em-btn danger" name="resolution" value="confirmed">Confirm employer violation</button>
                        <small>Confirm only if the posting company violated policy. This records a finding and leaves the listing unchanged.</small>
                    @endif
                </form>
            @endif
        </article>
    @empty
        <p class="em-card em-fields">No reports in this view.</p>
    @endforelse
    {{ $reports->links() }}
</x-employer.layout>

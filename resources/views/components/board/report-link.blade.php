@props(['job', 'kind'])
<a class="job-action job-report-action" rel="nofollow" href="{{ route('jobs.report', [$kind, $job->id]) }}"
   data-report-job="{{ $job->title }}" aria-haspopup="dialog" aria-controls="job-report">
    <flux:icon.flag class="size-4"/> Report this job
</a>

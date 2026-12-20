@props(['job', 'url', 'summary'])
{{ Str::squish($job->title) }} · {{ Str::squish($job->company) }}
{{ $summary }}
{{ $url }}

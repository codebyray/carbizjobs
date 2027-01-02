<h2>{{ $job->title }}</h2>
<p class="preview-byline">
    @if ($companyUrl)
        <a class="company-link" href="{{ $companyUrl }}">{{ $company }}</a>
        @if ($job->employer->is_business_verified ?? false)<x-business-badge/>@endif
    @else
        {{ $company }}
    @endif
    <span>· {{ $location }}</span>
</p>
<div class="job-meta">
    <span>{{ $job->employmentType->name }}</span>
    <span>{{ $workplace }}</span>
    @if($pay)<span class="job-pay">{{ $pay }}</span>@endif
</div>
@if ($fit ?? null)<x-job-match :fit="$fit" open/>@endif
@include('components.board.job-content')
@include('components.board.job-actions')

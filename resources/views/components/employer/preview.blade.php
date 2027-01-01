<article class="em-card em-preview">
    @isset($statusBadge)
        <header class="listing-identity">
    @endisset
    @if ($logo)
        <img src="{{ $logo }}" alt="" class="em-logo">
    @else
        <span class="em-logo" aria-hidden="true">{{ $initials }}</span>
    @endif
    @isset($statusBadge)
            <div>
                <h1>{{ $job->title }}</h1>
                <p>{{ $company }} · {{ $location }} {{ $job->zip_code }}</p>
            </div>
            {{ $statusBadge }}
        </header>
        <div class="job-meta">
            <span><flux:icon.briefcase class="size-4"/>{{ $job->employmentType->name }}</span>
            <span><flux:icon.building-office class="size-4"/>{{ $workplace }}</span>
            @if ($pay)<span class="job-pay">{{ $pay }}</span>@endif
        </div>
        @include('components.board.job-content')
        @include('components.board.job-actions')
    @else
        @include('components.board.details')
    @endisset
</article>

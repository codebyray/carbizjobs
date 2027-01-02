@props(['company', 'from', 'filters' => [], 'jobId' => null])
@guest
    <a class="follow-action follow-button" href="{{ route('candidate.following.profile', $company) }}"
       rel="nofollow" title="Sign in to follow {{ $company->name }}" aria-label="Sign in to follow {{ $company->name }}">
        <flux:icon.plus class="size-4"/><span class="follow-label">{{ $from === 'directory' ? 'Follow' : 'Follow employer' }}</span>
    </a>
@else
    @can('candidate-portal')
        @can('job-alerts.own.view')
            @php
                $following = $company->is_followed ?? auth()->user()->employerFollows()->where('employer_id', $company->id)->exists();
                $action = $following ? 'Unfollow' : 'Follow';
            @endphp
            @can($following ? 'job-alerts.own.delete' : 'job-alerts.own.create')
                <form class="follow-action" method="POST" action="{{ route($following ? 'candidate.following.destroy' : 'candidate.following.store', $company) }}">
                    @csrf @method($following ? 'DELETE' : 'PUT')
                    <input type="hidden" name="from" value="{{ $from }}">
                    @foreach ($filters as $key => $value)
                        @foreach (Arr::wrap($value) as $item)
                            <input type="hidden" name="{{ $key }}{{ is_array($value) ? '[]' : '' }}" value="{{ $item }}">
                        @endforeach
                    @endforeach
                    @if ($jobId)<input type="hidden" name="job" value="{{ $jobId }}">@endif
                    <button type="submit" class="follow-button" aria-pressed="{{ $following ? 'true' : 'false' }}"
                        aria-label="{{ $action }} {{ $company->name }}" title="{{ $action }} {{ $company->name }}">
                        @if ($following)
                            <flux:icon.check class="size-4"/><span class="follow-label">Following</span>
                        @else
                            <flux:icon.plus class="size-4"/><span class="follow-label">{{ $from === 'directory' ? 'Follow' : 'Follow employer' }}</span>
                        @endif
                    </button>
                </form>
            @endcan
        @endcan
    @endcan
@endguest

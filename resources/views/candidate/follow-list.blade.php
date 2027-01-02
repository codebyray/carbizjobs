@php($savedCompanies = $compact ? [] : \App\Models\SavedEmployer::savedIds(auth()->user(), $follows->pluck('employer_id')->all()))
<div class="em-card em-list">
    @forelse ($follows as $follow)
        @php($company = $follow->employer)
        <div class="listing-line">
            @if ($company)
                <x-employer.logo :company="$company"/>
            @else
                <span class="em-logo"><flux:icon.building-office class="size-5"/></span>
            @endif
            <div class="em-main">
                <strong>
                    @if ($company)
                        <a class="em-link" href="{{ $company->publicUrl() }}">{{ $company->name }}</a>
                    @else
                        {{ $follow->name }}
                    @endif
                </strong>
                <p>
                    {{ $company ? $company->public_openings_count.' open '.Str::plural('job', $company->public_openings_count) : 'No public openings' }}
                    · {{ $follow->is_enabled ? ucfirst($follow->frequency).' updates' : 'Updates paused' }}
                </p>
                @include('candidate.alert-next', ['alert' => $follow])
                @if (!$compact && $company)
                    <x-board.save-employer :company="$company" from="following" :filters="['page' => $follows->currentPage()]" :saved="in_array($company->id, $savedCompanies)" portal/>
                @endif
                @if (!$compact && auth()->user()->can('job-alerts.own.update'))
                    <details class="mt-2">
                        <summary class="em-link cursor-pointer">Change schedule</summary>
                        <form class="em-fields follow-schedule" method="POST" action="{{ route('candidate.following.update', $follow->employer_id) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="page" value="{{ $follows->currentPage() }}">
                            @include('candidate.alert-schedule', ['alert' => $follow, 'following' => true])
                            <div><button class="em-btn primary">Save schedule</button></div>
                        </form>
                    </details>
                @endif
            </div>
            @unless ($compact)
                <div class="em-row">
                    @can('job-alerts.own.delete')
                        <form method="POST" action="{{ route('candidate.following.destroy', $follow->employer_id) }}">
                            @csrf @method('DELETE')
                            <button class="em-btn danger" aria-label="Unfollow {{ $company?->name ?? $follow->name }}">Unfollow</button>
                        </form>
                    @endcan
                </div>
            @endunless
        </div>
    @empty
        <div class="em-empty">
            <flux:icon.building-office class="size-8"/>
            <h2>Follow your favorite employers</h2>
            <p>Get updates when a dealership or shop posts new jobs. Choose instant, daily or weekly updates for each employer.</p>
            <a class="em-link" href="{{ route('companies.index') }}">Browse companies →</a>
        </div>
    @endforelse
</div>

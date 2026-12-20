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
            </div>
            @unless ($compact)
                <div class="em-row">
                    @can('job-alerts.own.update')
                        <form class="em-row" method="POST" action="{{ route('candidate.following.update', $follow->employer_id) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="page" value="{{ $follows->currentPage() }}">
                            <select name="frequency" class="em-btn" aria-label="Updates for {{ $company?->name ?? $follow->name }}">
                                @foreach (['daily' => 'Daily', 'weekly' => 'Weekly', 'paused' => 'Paused'] as $value => $label)
                                    <option value="{{ $value }}" @selected(($follow->is_enabled ? $follow->frequency : 'paused') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <button class="em-btn">Save</button>
                        </form>
                    @endcan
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
            <p>Get updates when a dealership or shop posts new jobs. Choose daily or weekly updates for each employer.</p>
            <a class="em-link" href="{{ route('companies.index') }}">Browse companies →</a>
        </div>
    @endforelse
</div>

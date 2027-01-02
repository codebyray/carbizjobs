<div class="em-row match-actions">
    @if ($from === 'matches')
        <x-board.save-employer :company="$company" from="matches" :saved="false" portal/>
    @endif
    <x-board.company-compare-button :company="$company"/>
    @can('job-alerts.own.view')
        @if ($follow = $follows->get($company->id))
            <a class="em-link" href="{{ route('candidate.following.index') }}">
                Following · {{ $follow->is_enabled ? ucfirst($follow->frequency) : 'Paused' }}
            </a>
        @else
            @can('job-alerts.own.create')
                <form method="POST" action="{{ route('candidate.following.store', $company) }}">
                    @csrf @method('PUT')
                    <input type="hidden" name="from" value="{{ $from }}">
                    <button class="em-btn compact"><flux:icon.bell class="size-4"/> Follow for openings</button>
                </form>
            @endcan
        @endif
    @endcan
</div>

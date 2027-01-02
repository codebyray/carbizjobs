@can('job-alerts.own.view')
    <div class="match-delivery">
        <flux:icon.bell class="size-5 shrink-0"/>
        <div>
            <strong>Follow an employer for new openings</strong>
            <p>New follows start weekly. Saving an employer keeps it private and leaves your alerts unchanged.
                <a class="em-link" href="{{ route('candidate.following.index') }}">Manage follows</a>
            </p>
            @include('candidate.delivery', ['topic' => App\Enums\NoticeTopic::Following])
        </div>
    </div>
@endcan

<section class="em-card em-list">
    @forelse ($alerts as $alert)
        <div class="listing-line">
            <div class="em-main">
                <div class="em-row">
                    <strong>{{ $alert->name }}</strong>
                    <span class="em-badge {{ $alert->is_enabled ? 'active' : '' }}">{{ $alert->is_enabled ? ucfirst($alert->frequency) : 'Paused' }}</span>
                </div>
                <p>{{ App\Support\JobSearch::describe($alert->filters,$facets) }}</p>
                @include('candidate.alert-next')
                <p><a class="em-link" href="{{ App\Support\JobSearch::url($alert->filters) }}">View matches</a>
                    @if ($alert->last_sent_at) · Last sent {{ $alert->last_sent_at->format('M j, Y') }} @endif
                </p>
            </div>
            @unless ($compact)
                <div class="em-row">
                    @can('job-alerts.own.create')
                        <form method="POST" action="{{ route('candidate.alerts.test', $alert) }}"
                              data-confirm="Send a one-time preview of {{ $alert->name }} to {{ auth()->user()->email }}? This works even when delivery is off. Your schedule won’t change.">
                            @csrf
                            <button class="em-btn primary"><flux:icon.envelope class="size-4"/> Send test email</button>
                        </form>
                    @endcan
                    @can('job-alerts.own.update')
                        <a class="em-btn" href="{{ route('candidate.alerts.edit',$alert) }}">Edit</a>
                        <form method="POST" action="{{ route('candidate.alerts.status',$alert) }}">
                            @csrf @method('PATCH')
                            <button class="em-btn" name="enabled" value="{{ $alert->is_enabled ? 0 : 1 }}">{{ $alert->is_enabled ? 'Pause' : 'Resume' }}</button>
                        </form>
                    @endcan
                    @can('job-alerts.own.delete')
                        <form method="POST" action="{{ route('candidate.alerts.delete',$alert) }}" data-confirm="Delete {{ $alert->name }} and stop all future updates for this search?">
                            @csrf @method('DELETE')
                            <button class="em-btn danger">Delete</button>
                        </form>
                    @endcan
                </div>
            @endunless
        </div>
    @empty
        <div class="em-empty">
            <flux:icon.bell class="size-8"/>
            <h2>No job alerts yet</h2>
            <p>Choose a role, location and pay range. You’ll only get updates when new jobs match.</p>
            @can('job-alerts.own.create')
                <a class="em-link" href="{{ route('candidate.alerts.create') }}">Create your first alert →</a>
            @endcan
        </div>
    @endforelse
</section>

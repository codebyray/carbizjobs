<x-employer.layout title="Hiring ratings">
    <a class="em-link" href="{{ route('admin.companies.index') }}">← Companies</a>
    <div class="em-heading">
        <div>
            <h1>Hiring ratings</h1>
            <p>Review the public summary for each company. New summaries are ready after every {{ \App\Models\EmployerReputation::MINIMUM }} candidates opt in.</p>
        </div>
        @can('reports.view')
            <a class="em-btn" href="{{ route('admin.analytics.reputation') }}"><flux:icon.chart-bar class="size-4"/> Reputation analytics</a>
        @endcan
        @if (auth()->user()->can(['users.view', 'users.moderate']))
            <a class="em-btn" href="{{ route('admin.disputes.ratings.index', array_intersect_key($filters, ['company' => true])) }}"><flux:icon.flag class="size-4"/> Reports &amp; disputes</a>
        @endif
        @isset($filters['company'])
            <a class="em-btn" href="{{ route('admin.companies.reputations.index', ['status' => $status]) }}">Show all companies</a>
        @endisset
    </div>
    <nav class="em-tabs" aria-label="Hiring ratings">
        @foreach (['ready' => 'Awaiting review', 'responses' => 'Employer responses', 'public' => 'Published', 'hidden' => 'On hold'] as $key => $label)
            <a href="{{ route('admin.companies.reputations.index', ['status' => $key] + $filters) }}" @if ($status === $key) class="active" aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @forelse ($profiles as $profile)
        <section class="em-card p-4 sm:p-6">
            <div class="em-heading">
                <h2><a class="em-link" href="{{ route('admin.companies.show', $profile->employer_id) }}">{{ $profile->business_name }} ↗</a></h2>
                @if ($status === 'ready' && $profile->published)
                    <a class="em-link" href="{{ route('admin.companies.reputations.index', ['company' => $profile->employer_id, 'status' => 'public']) }}">See current public ratings →</a>
                @endif
            </div>
            @php
                $warnings = $status === 'ready' ? ($profile->pending['warnings'] ?? []) : [];
                $openCase = isset($concerns[$profile->employer_id]);
            @endphp
            @if ($warnings || $openCase)
                <aside class="hiring-reply">
                    <strong><flux:icon.shield-exclamation class="size-5"/> Review before publication</strong>
                    @foreach ($warnings as $warning)
                        <p>{{ $warning }}</p>
                    @endforeach
                    @if ($openCase)
                        <p>There is an open hiring ratings case for this company.</p>
                        @can('reports.view')
            <a class="em-btn" href="{{ route('admin.analytics.reputation') }}"><flux:icon.chart-bar class="size-4"/> Reputation analytics</a>
        @endcan
        @if (auth()->user()->can(['users.view', 'users.moderate']))
                            <a class="em-link" href="{{ route('admin.disputes.ratings.index', ['company' => $profile->employer_id]) }}">Review cases →</a>
                        @endif
                    @endif
                    <small>These are signals for investigation. Check for pressure or coordinated activity before taking action.</small>
                </aside>
            @endif
            <x-employer-reputation :summary="$status === 'ready' || ! $profile->published ? $profile->pending : $profile->summary()"/>
            @if ($status === 'responses')
                <div class="hiring-reply mt-4">
                    <strong>Proposed response · {{ $profile->response_draft['count'] }} ratings</strong>
                    <p>{{ $profile->response_draft['body'] }}</p>
                    <small>Check for identifying details, retaliation, contact requests and links. Approval replaces any public response.</small>
                </div>
                <form method="POST" class="em-row" data-confirm="{{ $profile->business_name }}" action="{{ route('admin.companies.reputations.decide', $profile->id) }}">
                    @csrf
                    <input type="hidden" name="version" value="{{ $profile->version }}">
                    @if ($openCase)
                        <x-rating-review-note/>
                    @endif
                    <button class="em-btn primary" name="action" value="approve-response">Publish response</button>
                </form>
                <details class="mt-4">
                    <summary class="em-link cursor-pointer">Request changes</summary>
                    <form method="POST" class="em-fields" data-confirm="{{ $profile->business_name }}" action="{{ route('admin.companies.reputations.decide', $profile->id) }}">
                        @csrf
                        <input type="hidden" name="version" value="{{ $profile->version }}">
                        <label>What should the owner change? (private, 10–300 characters)
                            <textarea name="reason" rows="3" minlength="10" maxlength="300" required></textarea>
                        </label>
                        <button class="em-btn" name="action" value="return-response">Return to owner</button>
                    </form>
                </details>
            @else
                <form method="POST" class="em-row mt-4" data-confirm="{{ $profile->business_name }}" action="{{ route('admin.companies.reputations.decide', $profile->id) }}">
                    @csrf
                    <input type="hidden" name="version" value="{{ $profile->version }}">
                    @if ($warnings || ($openCase && in_array($status, ['ready', 'hidden'])))
                        <x-rating-review-note/>
                    @endif
                    @if ($profile->on_hold)
                        <p>{{ $profile->published ? 'Lifting the hold restores the approved summary shown above.' : 'Lifting the hold returns this summary to review.' }}</p>
                        <button class="em-btn primary" name="action" value="restore">Lift hold</button>
                    @else
                        @if ($status === 'ready')
                            <button class="em-btn primary" name="action" value="publish">Publish ratings</button>
                        @endif
                        @if ($status === 'public' && $profile->published_response)
                            <button class="em-btn" name="action" value="remove-response">Remove public response</button>
                        @endif
                        <button class="em-btn danger" name="action" value="hide" formnovalidate>Hide all ratings for this company</button>
                    @endif
                </form>
            @endif
        </section>
    @empty
        <div class="em-card">No hiring ratings in this queue.</div>
    @endforelse
    {{ $profiles->links() }}
</x-employer.layout>

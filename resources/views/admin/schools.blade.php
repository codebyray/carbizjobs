<x-employer.layout title="Trade schools">
    <div class="em-heading">
        <div><h1>Trade school verification</h1><p>Check the official site and independently confirm the representative’s authority before verifying.</p></div>
        @if (request()->hasAny(['company','school']))
            <a class="em-btn" href="{{ route('admin.schools.index') }}">All schools</a>
        @endif
    </div>
    <div class="grid gap-5 wrap-anywhere">
        <form class="em-card em-fields" role="search" action="{{ route('admin.schools.index') }}">
            <div class="em-row">
                <label class="grow">School name<input type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Search schools"></label>
                <label class="grow">Review status
                    <select name="status">
                        <option value="">All statuses</option>
                        @foreach (['pending','verified','declined','suspended'] as $status)
                            <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst($status) }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="em-btn primary self-end">Filter</button>
                @if (array_filter($filters))<a class="em-link" href="{{ route('admin.schools.index') }}">Clear</a>@endif
            </div>
        </form>
        @forelse ($schools as $school)
            <article class="em-card em-fields">
                <div class="em-row justify-between">
                    <h2>{{ $school->name }}</h2>
                    <span class="em-badge {{ $school->status === 'verified' ? 'active' : $school->status }}">{{ ucfirst($school->status) }}</span>
                </div>
                <div class="em-pair">
                    <div>
                        <a class="em-link" href="{{ route('admin.companies.show',$school->company) }}">Organization · {{ $school->company->name }} →</a>
                        <p>{{ $school->company->user?->name }} · {{ $school->company->user?->email }}</p>
                        <p>{{ $school->city }}, {{ $school->state_code }} · <a class="em-link" target="_blank" rel="noopener noreferrer" href="{{ $school->website }}">{{ $school->website }}</a></p>
                        <p class="mt-3">{{ $school->summary }}</p>
                    </div>
                    <div class="rounded-xl bg-[var(--soft)] p-4">
                        <strong>Private verification details</strong>
                        <p>{{ $school->evidence }}</p>
                        @if ($school->feedback)<p class="mt-3">Last feedback · {{ $school->feedback }}</p>@endif
                    </div>
                </div>
                @can('employers.update')
                    @if ($school->status !== 'declined')
                        <form method="post" action="{{ route('admin.schools.review',$school) }}" class="grid gap-4" data-confirm="{{ $school->name }} · The representative will be notified.">
                            @csrf @method('PATCH')
                            <input type="hidden" name="revision" value="{{ $school->revision }}">
                            <label>Feedback for the representative (required to decline or suspend)
                                <textarea name="feedback" rows="2" maxlength="500"></textarea>
                            </label>
                            <div class="em-row">
                                @if ($school->status === 'verified')
                                    <button class="em-btn danger" name="decision" value="suspended">Suspend verification</button>
                                @else
                                    <button class="em-btn primary" name="decision" value="verified">Verify school</button>
                                    <button class="em-btn danger" name="decision" value="declined">Decline verification</button>
                                @endif
                            </div>
                        </form>
                    @endif
                @endcan
            </article>
        @empty
            <div class="em-card em-empty"><flux:icon.academic-cap/><h2>No school submissions</h2></div>
        @endforelse
        {{ $schools->links() }}
    </div>
</x-employer.layout>

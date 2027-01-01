<x-employer.layout title="General applications">
    <div class="em-heading">
        <div>
            <h1>General applications</h1>
            <p>{{ $employer ? 'Review interest in your companies. Only the owner can read these applications.' : 'Track applications sent from career pages and manage your talent communities.' }}</p>
        </div>
        @if ($employer)
            <a class="em-btn" href="{{ route('employer.pools.index') }}"><flux:icon.user-group class="size-4"/> Talent pools</a>
        @else
            <a class="em-btn primary" href="{{ route('companies.index') }}"><flux:icon.building-office class="size-4"/> Browse companies</a>
        @endif
    </div>
    @if ($employer)
        <form method="get" class="em-card em-fields">
            <div class="grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-[1fr_1fr_1fr_auto]">
                <label>Company
                    <select name="company">
                        <option value="">All companies</option>
                        @foreach ($companies as $company)
                            <option value="{{ $company->id }}" @selected(($filters['company'] ?? '') == $company->id)>{{ $company->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Department
                    <select name="department">
                        <option value="">All departments</option>
                        @foreach ($departments as $name)
                            <option @selected(($filters['department'] ?? '') === $name)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Show
                    <select name="status">
                        <option value="">All open applications</option>
                        @foreach (['new' => 'Awaiting review', 'reviewed' => 'Reviewed', 'community' => 'Talent community'] as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="em-row">
                    <button class="em-btn primary"><flux:icon.funnel class="size-4"/> Filter</button>
                    <a class="em-link" href="{{ route('employer.general.index') }}">Reset</a>
                </div>
            </div>
        </form>
    @endif
    <section class="em-card em-list">
        @forelse ($entries as $entry)
            <a class="listing-line wrap-anywhere" href="{{ route($employer ? 'employer.general.show' : 'candidate.general.show', $entry) }}">
                <div class="em-main">
                    <strong class="em-link">{{ $employer ? $entry->applicant['name'].' · '.$entry->company_name : $entry->company_name }}</strong>
                    <p>{{ $entry->department }} @if (!$entry->closed_at) · {{ $entry->applicant['positions'] }} · {{ $entry->applicant['location'] }} @endif</p>
                    <small>Sent {{ $entry->consented_at->format('M j, Y') }}</small>
                </div>
                <div class="em-row">
                    @if ($entry->isMember())<span class="em-badge active">Talent community</span>@endif
                    <span class="em-badge">{{ $entry->statusLabel() }}</span>
                    <flux:icon.chevron-right class="size-4"/>
                </div>
            </a>
        @empty
            <div class="em-empty">
                <flux:icon.inbox class="size-7"/>
                <h2>No general applications here</h2>
                @if ($employer)
                    <p>Enable general applications on an approved company’s career page or try different filters.</p>
                    @can('company.own.view')<a class="em-btn primary" href="{{ route('employer.companies.index') }}">Manage companies</a>@endcan
                @else
                    <p>Look for the General application button on participating employers’ career pages.</p>
                @endif
            </div>
        @endforelse
    </section>
    {{ $entries->links() }}
</x-employer.layout>

@php
    $statuses = ['pending' => 'Pending', 'eligible' => 'Eligible', 'active' => 'Enrolled', 'declined' => 'Declined', 'revoked' => 'Revoked'];
@endphp
<x-employer.layout title="Founding employers">
    <div class="em-heading">
        <div>
            <h1>Founding employers</h1>
            <p>Review applications or enroll an approved company directly.</p>
        </div>
        @can('settings.manage')
            <a class="em-btn" href="{{ route('admin.platform.edit') }}#founding-employers"><flux:icon.adjustments-horizontal class="size-4"/> Program settings</a>
        @endcan
    </div>

    <div class="portal-metrics">
        <x-portal.metric icon="clock" label="Awaiting review" tone="amber" :value="$pending" :href="route('admin.founding.index', ['status' => 'pending'])"/>
        <x-portal.metric icon="trophy" label="Enrolled" tone="green" :value="$program['enrolled']" :href="route('admin.founding.index', ['status' => 'active'])"/>
        <x-portal.metric icon="building-office" label="Places left" :value="$program['remaining']" :href="route('admin.founding.index', ['status' => 'eligible'])"/>
        <x-portal.metric icon="users" label="Company limit" tone="purple" :value="$program['limit']" :href="route('admin.founding.index')"/>
    </div>

    <section class="em-card em-fields">
        <div class="em-row">
            <x-founding-badge/>
            <strong>{{ $program['open'] ? 'Applications open' : 'Applications closed' }}</strong>
        </div>
        @if (! $program['pro'])
            <p>The Pro plan must be available before companies can join.</p>
        @elseif (! $program['remaining'])
            <p>All places have been filled. Increase the limit in platform settings to enroll more companies.</p>
        @else
            <p>Enrollment starts 90 days of complimentary Pro with monthly promotion credits. The badge and place remain after Pro ends. No automatic billing.</p>
        @endif
    </section>

    <section class="portal-section">
        <header class="portal-section-title">
            <h2><flux:icon.building-office class="size-5"/> Companies</h2>
            <span class="platform-context">{{ number_format($companies->total()) }} {{ Str::plural('result', $companies->total()) }}</span>
        </header>
        <form class="portal-filter" action="{{ route('admin.founding.index') }}" role="search">
            <label><flux:icon.magnifying-glass class="size-5"/>
                <input type="search" aria-label="Search by company" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Company name" maxlength="150">
            </label>
            <select name="status" aria-label="Membership status">
                <option value="">All companies</option>
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="em-btn primary">Filter</button>
            @if (array_filter($filters))
                <a class="em-link" href="{{ route('admin.founding.index') }}">Clear</a>
            @endif
        </form>

        @forelse ($companies as $company)
            @php
                $member = $company->foundingMembership;
                $grant = $member?->grant;
                $blocked = match (true) {
                    $company->status !== \App\Enums\EmployerStatus::Active => 'Company approval required',
                    ! $company->eligible_owner => 'Active, verified employer required',
                    $company->open_billing_exists => 'Existing checkout or subscription',
                    $company->has_grant => 'Existing complimentary access',
                    ! $program['pro'] => 'Pro unavailable',
                    ! $program['remaining'] => 'No places left',
                    default => null,
                };
                $actions = match ($member?->status) {
                    'active' => ['revoke' => 'Revoke'],
                    'pending' => ['approve' => 'Approve', 'decline' => 'Decline'],
                    'revoked' => [],
                    default => ['enroll' => 'Enroll company'],
                };
            @endphp
            <article class="flex flex-wrap items-center gap-4 border-t border-[var(--line)] p-5">
                <x-employer.logo :company="$company"/>
                <div class="min-w-0 flex-1 basis-48">
                    <a class="em-link" href="{{ route('admin.companies.show', $company) }}">{{ $company->name }}</a>
                    <p class="text-sm">#{{ $company->id }} · <a class="em-link" href="{{ route('admin.plans.company', $company) }}">Company plan →</a></p>
                </div>
                <div class="min-w-0 basis-64 text-sm">
                    @if ($member)
                        <span @class(['em-badge', 'active' => $member->status === 'active', 'pending' => $member->status === 'pending', 'rejected' => in_array($member->status, ['declined', 'revoked'])])>{{ $statuses[$member->status] }}</span>
                    @endif
                    @if ($member?->status === 'active')
                        <p class="mt-1">Joined {{ $member->enrolled_at->format('M j, Y') }}</p>
                        <p>{{ $grant?->ends_at?->isFuture() && ! $grant->revoked_at ? 'Pro ends '.$grant->ends_at->utc()->format('M j, Y · H:i').' UTC' : 'Founding Pro benefit ended' }}</p>
                    @elseif ($member?->status !== 'revoked')
                        @if ($member?->applied_at)<p>Applied {{ $member->applied_at->format('M j, Y') }}</p>@endif
                        <p>{{ $blocked ?? 'Eligible for enrollment' }}</p>
                    @endif
                </div>
                <div class="flex flex-wrap gap-2">
                    @foreach ($actions as $action => $label)
                        @php
                            $negative = in_array($action, ['decline', 'revoke']);
                            $confirm = match ($action) {
                                'decline' => 'Decline this application and notify the owner. Their plan will stay the same.',
                                'revoke' => 'Remove the badge, end any remaining founding grant and release the place. This company cannot enroll again.',
                                default => 'Grant the public badge and 90 days of Pro now. This uses one place and never starts automatic billing.',
                            };
                        @endphp
                        @continue(! $negative && $blocked)
                        <form id="founding-{{ $action }}-{{ $company->id }}" method="POST" action="{{ route('admin.founding.decide', [$company, $action]) }}"
                            data-confirm="{{ $company->name }} · {{ $confirm }}" @if ($negative) data-reason @endif>
                            @csrf
                            @method('PATCH')
                            <button @class(['em-btn compact', 'danger' => $negative, 'primary' => ! $negative])>{{ $label }}</button>
                        </form>
                    @endforeach
                </div>
            </article>
        @empty
            <div class="em-empty"><flux:icon.building-office/><h2>No matching companies</h2><a class="em-link" href="{{ route('admin.founding.index') }}">Show all companies →</a></div>
        @endforelse
    </section>
    <div class="mt-5">{{ $companies->links() }}</div>
</x-employer.layout>

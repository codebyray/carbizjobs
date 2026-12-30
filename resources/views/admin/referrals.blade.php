<x-employer.layout title="Referrals">
    @php
        $statuses = \App\Models\Referral::FILTERS;
        $scope = array_filter(['role' => $filters['role'] ?? null]);
    @endphp
    <div class="em-heading">
        <div>
            <h1>Referrals</h1>
            <p>Lifetime totals for the selected account type. Status filters apply to the history below.</p>
        </div>
        @can('settings.manage')
            <a class="em-btn" href="{{ route('admin.platform.edit') }}#referral-program"><flux:icon.adjustments-horizontal class="size-4"/> Referral settings</a>
        @endcan
    </div>
    <div class="portal-metrics">
        <x-portal.metric icon="link" label="Link visits" :value="$visits" :href="route('admin.referrals.index', $scope)"/>
        <x-portal.metric icon="users" label="Eligible signups" :value="$totals->signups" tone="green" :href="route('admin.referrals.index', $scope)"/>
        <x-portal.metric icon="ticket" label="Credits earned" :value="$totals->earned" tone="purple" :href="route('admin.referrals.index', $scope + ['status' => 'rewarded'])"/>
        <x-portal.metric icon="check-circle" label="Credits used" :value="$redeemed" :href="route('admin.referrals.index', $scope + ['status' => 'redeemed'])"/>
    </div>
    <section class="portal-section">
        <header class="portal-section-title">
            <h2>Referral history</h2>
            <span class="em-status">{{ number_format($rows->total()) }}</span>
        </header>
        <form class="em-fields grid gap-3 p-5 sm:grid-cols-[1fr_1fr_auto_auto]">
            <select name="role" aria-label="Account type">
                <option value="">All account types</option>
                @foreach (['candidate', 'employer'] as $role)
                    <option value="{{ $role }}" @selected(($filters['role'] ?? '') === $role)>{{ ucfirst($role) }}</option>
                @endforeach
            </select>
            <select name="status" aria-label="Referral status">
                <option value="">All statuses</option>
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="em-btn primary">Filter</button>
            @if (array_filter($filters))
                <a class="em-btn" href="{{ route('admin.referrals.index') }}">Clear</a>
            @endif
        </form>
        @forelse ($rows as $row)
            <article class="flex flex-wrap items-center justify-between gap-4 border-t border-[var(--line)] p-5">
                <div class="min-w-0 flex-1 basis-52">
                    <strong>{{ ucfirst($row->link->role) }} · Link #{{ $row->referral_link_id }}</strong>
                    @can('employers.view')
                        @if ($row->link->company)
                            <p class="text-sm">Referred by {{ $row->link->company->name }}</p>
                        @endif
                    @endcan
                    <p class="text-sm">Signed up {{ $row->created_at->format('M j, Y · H:i') }} UTC</p>
                </div>
                <div class="basis-56 text-sm">
                    <span @class(['em-status', 'active' => $row->status === 'rewarded', 'pending' => $row->status === 'pending'])>{{ $statuses[$row->status] }}</span>
                    @if ($row->reason)<p class="mt-1">{{ $row->reason }}</p>@endif
                </div>
                <div class="basis-52 text-sm">
                    @if ($row->reward_type)
                        <strong>{{ $row->reward_type->label() }} · {{ $row->order_exists ? 'Redeemed' : ($row->expires_at->lte(now()) ? 'Expired' : 'Available') }}</strong>
                        <p>Issued {{ $row->qualified_at->format('M j, Y') }}</p>
                    @endif
                </div>
            </article>
        @empty
            <p class="p-5">No referrals match this view.</p>
        @endforelse
        @if ($rows->hasPages())<div class="p-5">{{ $rows->links() }}</div>@endif
    </section>
</x-employer.layout>

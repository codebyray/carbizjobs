<x-employer.layout title="Company access">
    <a class="em-link" href="{{ route('admin.plans.index') }}">← Subscription plans</a>
    <div class="em-heading">
        <div>
            <h1>Company access</h1>
            <p>Review usage and manage complimentary subscriptions.</p>
        </div>
        <form method="get" action="{{ route('admin.plans.companies') }}" class="em-row">
            <input class="rounded-lg border border-[var(--line)] bg-[var(--surface)] px-3 py-2" type="search" aria-label="Company name" name="q" placeholder="Company name" maxlength="100" value="{{ $search }}">
            <button class="em-btn primary"><flux:icon.magnifying-glass class="size-4"/> Search</button>
        </form>
    </div>
    <section class="em-card overflow-hidden">
        @forelse ($companies as $company)
            <a class="plan-row" href="{{ route('admin.plans.company', $company) }}">
                <x-employer.logo :company="$company"/>
                <div class="grow">
                    <strong>{{ $company->name }}</strong>
                    <p class="text-sm">Company #{{ $company->id }} · {{ ucfirst($company->status->value) }}</p>
                </div>
                <span class="plan-pill">{{ $company->openBilling?->entitled() ? $company->openBilling->plan->name : ($company->planGrants->first()?->plan->name ?? 'Free') }}</span>
                <flux:icon.chevron-right class="size-4"/>
            </a>
        @empty
            <p class="plan-row">No companies found. <a class="em-link" href="{{ route('admin.plans.companies') }}">Clear search</a></p>
        @endforelse
    </section>
    {{ $companies->links() }}
</x-employer.layout>

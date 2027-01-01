<x-employer.layout title="Subscription plans">
    <div class="em-heading">
        <div>
            <h1>Subscription plans</h1>
            <p>Set prices and recruiting limits for each company plan.</p>
        </div>
        <div class="em-row">
            @can('reports.view')
                <a class="em-btn" href="{{ route('admin.analytics.subscriptions') }}"><flux:icon.chart-bar class="size-4"/> Subscription analytics</a>
            @endcan
            @can('employers.view')
                <a class="em-btn" href="{{ route('admin.plans.companies') }}"><flux:icon.building-office class="size-4"/> Company access</a>
            @endcan
            <a class="em-btn primary" href="{{ route('admin.plans.create') }}"><flux:icon.plus class="size-4"/> New plan</a>
        </div>
    </div>
    <div class="em-card plan-row">
        <flux:icon.adjustments-horizontal class="size-5"/>
        <strong>Plan limits {{ \App\Models\PlatformSetting::option('enforce_plans') ? 'on' : 'off' }}</strong>
        <p class="grow">Usage is tracked even when limits are off. Promotion credits always follow each plan’s monthly allowance.</p>
        @can('settings.manage')
            <a class="em-link" href="{{ route('admin.platform.edit') }}#subscription-plans">Platform settings →</a>
        @endcan
    </div>
    @include('plans.catalog', ['admin' => true])
</x-employer.layout>

<x-employer.layout :title="$plan->exists ? 'Edit plan' : 'New plan'">
    <a href="{{ route('admin.plans.index') }}" class="em-link">← Subscription plans</a>
    <div class="em-heading">
        <div>
            <h1>{{ $plan->exists ? 'Edit '.$plan->name : 'New plan' }}</h1>
            <p>Benefit changes take effect immediately. New prices apply to future checkouts. Existing subscriptions keep their agreed rate.</p>
        </div>
    </div>
    <form method="post" action="{{ $plan->exists ? route('admin.plans.update', $plan) : route('admin.plans.store') }}"
          data-confirm="{{ $plan->exists ? 'Apply these changes to all companies on this plan?' : 'Create this subscription plan?' }}">
        @csrf
        @if ($plan->exists)
            @method('PUT')
        @endif
        <input type="hidden" name="revision" value="{{ old('revision', $plan->revision ?? 0) }}">
        <div class="grid items-start gap-x-5 lg:grid-cols-2">
            <section class="em-card em-fields">
                <h2>Plan details</h2>
                <label>Plan name
                    <input name="name" maxlength="60" value="{{ old('name', $plan->name) }}" @readonly($plan->is_free) required>
                </label>
                <div class="em-pair">
                    @foreach (['monthly', 'annual'] as $period)
                        <label>{{ ucfirst($period) }} price (USD)
                            <input type="number" name="{{ $period }}" step="0.01" min="{{ $plan->is_free ? 0 : 0.5 }}" max="99999.99"
                                   value="{{ old($period, $plan->exists ? number_format($plan->{$period.'_cents'} / 100, 2, '.', '') : '') }}" @readonly($plan->is_free) required>
                        </label>
                    @endforeach
                </div>
                @if ($plan->is_free)
                    <input type="hidden" name="available" value="1">
                    <p>Free is the default for every company without an active subscription.</p>
                @else
                    <input type="hidden" name="available" value="0">
                    <label class="em-check"><input type="checkbox" name="available" value="1" @checked(old('available', $plan->available ?? true))> Show in catalog and allow new grants</label>
                    <p>Hiding a plan preserves existing grants.</p>
                @endif
                <hr>
                <h2>Advanced tools</h2>
                <p>Access follows the plan enforcement setting.</p>
                @foreach ($plan::FEATURES as $key => $label)
                    <input type="hidden" name="{{ $key }}" value="0">
                    <label class="em-check"><input type="checkbox" name="{{ $key }}" value="1" @checked(old($key, $plan->$key))> {{ $label }}</label>
                @endforeach
            </section>
            <section class="em-card em-fields">
                <h2>Company limits</h2>
                <p>Contacts reset on the first of each month in UTC. The owner is excluded from team seats. Open invitations reserve seats.</p>
                @foreach ($plan::LIMITS as $key => $label)
                    @if ($key === 'featured_credits')
                        <hr>
                        <h2>Monthly promotion credits</h2>
                        <p>Each credit covers one placement of its type. Credits reset on the first of every month at 00:00 UTC. Changing limits preserves this month’s usage.</p>
                    @endif
                    <label>{{ $label }}
                        <input type="number" name="{{ $key }}" value="{{ old($key, $plan->$key ?? 0) }}" required min="0" max="100000">
                    </label>
                @endforeach
            </section>
        </div>
        <div class="em-row justify-end">
            <a class="em-btn" href="{{ route('admin.plans.index') }}">Cancel</a>
            <button class="em-btn primary">Save plan</button>
        </div>
    </form>
</x-employer.layout>

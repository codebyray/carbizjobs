<x-employer.layout title="Company plan">
    <a class="em-link" href="{{ route('admin.plans.companies') }}">← Company access</a>
    <div class="em-heading">
        <h1>Company plan</h1>
        <a class="em-btn" href="{{ route('admin.founding.index', ['company' => $company->id]) }}"><flux:icon.trophy class="size-4"/> Founding program</a>
    </div>
    @include('plans.usage')
    <div class="grid items-start gap-x-5 lg:grid-cols-2">
        <div>
            @if ($access->billing)
                <section class="em-card em-fields">
                    <h2>Stripe billing</h2>
                    <p>{{ $access->billing->live ? 'Live' : 'Test' }} · {{ $access->billing->label() }}</p>
                    @if ($access->billing->paid_until)
                        <p>Paid through {{ $access->billing->paid_until->format('M j, Y · H:i T') }}</p>
                    @endif
                    <p>Only the company owner can manage this billing agreement. Complimentary access is unavailable while a checkout or subscription is open.</p>
                </section>
            @elseif ($company->status !== \App\Enums\EmployerStatus::Active)
                <p class="em-card plan-row">Only approved companies can receive a new grant.</p>
            @elseif ($plans->isEmpty())
                <p class="em-card plan-row">Make a paid plan available before granting access.</p>
            @else
                <form method="post" action="{{ route('admin.plans.assign', $company) }}" class="em-card em-fields"
                      data-confirm="Apply complimentary access to {{ $company->name }} now? This replaces any current grant.">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="action" value="grant">
                    <input type="hidden" name="current" value="{{ $access->subscription?->id ?? 0 }}">
                    <h2>{{ $access->subscription ? 'Replace complimentary access' : 'Grant complimentary access' }}</h2>
                    <p>Access starts immediately. The company returns to Free when the grant ends.</p>
                    <label>Plan
                        <select name="plan" required>
                            <option value="">Select a plan</option>
                            @foreach ($plans as $plan)
                                <option value="{{ $plan->id }}" @selected(old('plan') == $plan->id)>{{ $plan->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Last day of access (UTC)
                        <input type="date" name="through" min="{{ now('UTC')->toDateString() }}" max="2099-12-31" value="{{ old('through') }}">
                        <small>Leave blank for no expiration.</small>
                    </label>
                    <label>Internal reason
                        <textarea name="reason" rows="2" maxlength="500" required>{{ old('action') === 'grant' ? old('reason') : '' }}</textarea>
                    </label>
                    <button class="em-btn primary">{{ $access->subscription ? 'Replace grant' : 'Grant access' }}</button>
                </form>
            @endif
            @if ($access->subscription)
                <form method="post" action="{{ route('admin.plans.assign', $company) }}" class="em-card em-fields"
                      data-confirm="End complimentary access and return {{ $company->name }} to Free immediately?">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="action" value="revoke">
                    <input type="hidden" name="current" value="{{ $access->subscription->id }}">
                    <h2>End complimentary access</h2>
                    <label>Internal reason
                        <textarea name="reason" rows="2" maxlength="500" required>{{ old('action') === 'revoke' ? old('reason') : '' }}</textarea>
                    </label>
                    <button class="em-btn danger">Return to Free</button>
                </form>
            @endif
        </div>
        <section class="em-card">
            <h2 class="plan-row">Grant history</h2>
            @forelse ($history as $grant)
                <div class="plan-row">
                    <div class="grow">
                        <strong>{{ $grant->plan->name }}</strong>
                        <p class="text-sm">{{ $grant->starts_at->format('M j, Y') }} · {{ $grant->revoked_at ? 'Ended '.$grant->revoked_at->format('M j, Y') : ($grant->ends_at ? 'Through '.$grant->lastAccessDay() : 'No expiration') }}</p>
                    </div>
                    <span class="plan-pill">{{ $grant->is($access->subscription) ? 'Active' : ($grant->revoked_at ? 'Ended' : 'Expired') }}</span>
                </div>
            @empty
                <p class="plan-row">No complimentary grants yet.</p>
            @endforelse
            @if ($history->hasPages())
                <div class="p-5">{{ $history->links() }}</div>
            @endif
        </section>
    </div>
</x-employer.layout>

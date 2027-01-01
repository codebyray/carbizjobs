<x-employer.layout title="Platform settings">
    <div class="em-heading">
        <div>
            <h1>Platform settings</h1>
            <p>Changes apply to future activity. Current listings and existing orders keep their original terms.</p>
        </div>
        <a class="em-btn" href="{{ route('admin.platform.social') }}"><flux:icon.key class="size-4"/> Social sign-in providers</a>
    </div>
    <form method="POST" action="{{ route('admin.platform.update') }}" data-confirm="Apply these platform settings across Car Business Jobs now?" class="grid gap-5">
        @csrf
        @method('PUT')
        <input type="hidden" name="revision" value="{{ old('revision', $revision) }}">
        <div class="grid items-start gap-5 xl:grid-cols-2">
            <section class="em-card em-fields">
                <h2>Listings and upgrades</h2>
                <label>Free listing duration (days)
                    <input type="number" min="2" max="365" name="listing_days" value="{{ old('listing_days', $options['listing_days']) }}" required>
                </label>
                <p>Placements must be shorter than the free listing period. A bump moves a job up once.</p>
                @foreach (\App\Enums\PromotionType::cases() as $type)
                    @php($key = $type->value)
                    <div class="em-pair">
                        <label>{{ $type->label() }} (USD)
                            <input type="number" step="0.01" min="0.50" max="9999.99" name="{{ $key }}_price" value="{{ old($key.'_price', number_format($options[$key.'_cents']/100, 2, '.', '')) }}" required>
                        </label>
                        @if ($type !== \App\Enums\PromotionType::Bump)
                            <label>{{ $type->label() }} duration (days)
                                <input type="number" min="1" max="364" name="{{ $key }}_days" value="{{ old($key.'_days', $options[$key.'_days']) }}" required>
                            </label>
                        @endif
                    </div>
                @endforeach
            </section>
            <section class="em-card em-fields">
                <h2>Registration and posting</h2>
                <p>Keep registration enabled to accept invitations. Requiring an invitation opens that role’s waitlist. Pausing registration also pauses invitation use.</p>
                @if (auth()->user()->can(['users.view', 'users.update']))
                    <a class="em-link" href="{{ route('admin.early-access.index') }}">Manage early access →</a>
                @endif
                @foreach (\App\Models\PlatformSetting::SWITCHES as $key => $label)
                    @if ($key === 'review_jobs')
                        <h2>Moderation</h2>
                        <p>Turning off review allows approved companies to publish immediately. Other companies still need approval.</p>
                    @elseif ($key === 'paid_upgrades')
                        <h2>Features</h2>
                    @endif
                    @if ($key === 'referrals')
                        <h2 id="referral-program">Referral program</h2>
                        <label>Employer reward
                            <select name="referral_type" required>
                                @foreach (\App\Enums\PromotionType::cases() as $reward)
                                    <option value="{{ $reward->value }}" @selected(old('referral_type', $options['referral_type']) === $reward->value)>1 {{ $reward->label() }} credit</option>
                                @endforeach
                            </select>
                        </label>
                        <div class="em-pair">
                            <label>Monthly limit per company<input type="number" min="1" max="100" name="referral_limit" required value="{{ old('referral_limit', $options['referral_limit']) }}"></label>
                            <label>Credit validity (days)<input type="number" min="1" max="365" name="referral_days" required value="{{ old('referral_days', $options['referral_days']) }}"></label>
                        </div>
                        <p>Terms apply at first publication. Pausing stops new referrals. Existing signups can still qualify and earned credits keep their expiry.</p>
                    @endif
                    @if ($key === 'founding_applications')
                        <h2 id="founding-employers">Founding employers</h2>
                        <label>Maximum enrolled companies
                            <input type="number" min="1" max="10000" name="founding_limit" required value="{{ old('founding_limit', $options['founding_limit']) }}">
                        </label>
                        <p>Pausing applications hides the public offer. Administrators can still review requests and enroll companies up to the limit.</p>
                        @if (auth()->user()->can(['subscriptions.manage', 'employers.view']))
                            <a class="em-link" href="{{ route('admin.founding.index') }}">Manage founding employers →</a>
                        @endif
                    @endif
                    @if ($key === 'enforce_plans')
                        <h2>Subscription plans</h2>
                        <p>Controls advanced candidate search, bulk shortlist actions and advanced analytics. Limits apply to new contacts and seats. Existing members keep access.</p>
                        @can('subscriptions.manage')
                            <a class="em-link" href="{{ route('admin.plans.index') }}">Review plan limits →</a>
                        @endcan
                    @endif
                    <input type="hidden" name="{{ $key }}" value="0">
                    <label class="em-check"><input type="checkbox" name="{{ $key }}" value="1" @checked(old($key, $options[$key]))> {{ $label }}</label>
                @endforeach
            </section>
        </div>
        <section class="em-card em-fields">
            <h2>Public contact information</h2>
            <p>These details appear on the Contact us page. Leave both blank to use the support form alone.</p>
            <div class="em-pair">
                <label>Email address<input type="email" name="contact_email" value="{{ old('contact_email', $options['contact_email']) }}"></label>
                <label>Phone number<input type="tel" name="contact_phone" value="{{ old('contact_phone', $options['contact_phone']) }}"></label>
            </div>
        </section>
        <div class="flex justify-end"><button class="em-btn primary">Save platform settings</button></div>
    </form>
</x-employer.layout>

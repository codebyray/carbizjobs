@php
    use App\Enums\PromotionType;
    $sections = [
        'listings' => ['briefcase', 'Listings & upgrades', 'Set how long jobs run and what employers pay for extra visibility.'],
        'registration' => ['user-plus', 'Registration & access', 'Invite-only registration opens a waitlist. Pausing registration also pauses invitations.'],
        'moderation' => ['shield-check', 'Posting & review', 'Only approved companies can publish jobs. Turn off a review step to allow immediate publication.'],
        'subscription-plans' => ['credit-card', 'Subscription plans', 'Choose whether recruiting tools and usage limits follow each company’s subscription.'],
        'referral-program' => ['gift', 'Referral program', 'Set the reward an employer earns when a referred company publishes its first job.'],
        'founding-employers' => ['trophy', 'Founding employers', 'Manage applications and the number of places in the founding program.'],
        'contact' => ['envelope', 'Public contact', 'These details appear on the Contact us page. Leave both blank to use the support form alone.'],
    ];
@endphp
<x-employer.layout title="Platform settings">
    <div class="em-heading">
        <div>
            <h1>Platform settings</h1>
            <p>Changes apply to future activity. Existing listings and orders keep their original terms.</p>
        </div>
        <a class="em-btn" href="{{ route('admin.platform.social') }}"><flux:icon.key class="size-4"/> Social sign-in providers</a>
    </div>
    @error('revision')
        <div class="message error" role="alert">{{ $message }} <a class="em-link" href="{{ route('admin.platform.edit') }}">Reload settings</a></div>
    @enderror
    <form method="POST" action="{{ route('admin.platform.update') }}" class="platform-settings"
        data-confirm="Apply these changes across Car Business Jobs?" data-settings
        x-data="platformSettings" @input="track()" @change="track()" @hashchange.window="selectSection()"
        @invalid.capture="showInvalid($event)">
        @csrf
        @method('PUT')
        <input type="hidden" name="revision" value="{{ old('revision', $revision) }}">
        <label class="settings-picker">Settings section
            <select :value="section" @change="selectSection($event.target.value)">
                @foreach ($sections as $id => [$icon, $title])
                    <option value="{{ $id }}">{{ $title }}</option>
                @endforeach
            </select>
        </label>
        <nav class="em-card settings-nav" aria-label="Settings sections">
            @foreach ($sections as $id => [$icon, $title])
                <a href="#{{ $id }}" :aria-current="section === '{{ $id }}' ? 'location' : null"
                    @click.prevent="selectSection('{{ $id }}')">
                    <flux:icon :icon="$icon" class="size-5"/>
                    {{ $title }}
                    <span x-cloak x-show="changed.includes('{{ $id }}')" class="settings-dot" aria-label="Unsaved changes"></span>
                </a>
            @endforeach
        </nav>
        <div class="em-card settings-content">
            @foreach ($sections as $id => [$icon, $title, $description])
                <section data-panel="{{ $id }}" x-show="section === '{{ $id }}'" aria-labelledby="heading-{{ $id }}" x-cloak>
                    <header class="settings-heading">
                        <span class="em-logo"><flux:icon :icon="$icon" class="size-6"/></span>
                        <div><h2 id="heading-{{ $id }}">{{ $title }}</h2><p>{{ $description }}</p></div>
                    </header>
                    <div class="em-fields">
                        @switch($id)
                            @case('listings')
                                <div class="settings-lifetime">
                                    <div><strong>Free listing duration</strong><p>Each new listing runs for this many days.</p></div>
                                    <x-admin.setting-field name="listing_days" label="Free listing duration" unit="days" min="2" max="365" :options="$options" compact/>
                                </div>
                                <x-admin.setting-switch name="paid_upgrades" :options="$options"/>
                                <div class="settings-prices">
                                    <div class="settings-price-head"><span>Upgrade</span><span>Price (USD)</span><span>Duration</span></div>
                                    @foreach (PromotionType::cases() as $type)
                                        <div class="settings-price-row">
                                            <strong>{{ $type->label() }}</strong>
                                            <x-admin.setting-field :name="$type->value.'_price'" :label="$type->label().' price'" unit="USD" min="0.50" max="9999.99" step="0.01" :options="$options" compact/>
                                            @if ($type !== PromotionType::Bump)
                                                <x-admin.setting-field :name="$type->value.'_days'" :label="$type->label().' duration'" unit="days" min="1" max="364" :options="$options" compact/>
                                            @else
                                                <p>Once per bump</p>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                                <p>Highlighted and featured placements must end before the free listing expires.</p>
                                @break
                            @case('registration')
                                @foreach (['candidate', 'employer'] as $role)
                                    <div class="settings-group">
                                        <h3>{{ ucfirst($role) }} registration</h3>
                                        <x-admin.setting-switch :name="$role.'_registration'" :options="$options"/>
                                        <x-admin.setting-switch :name="$role.'_invite_only'" :options="$options"/>
                                    </div>
                                @endforeach
                                <x-admin.setting-switch name="candidate_directory" :options="$options"/>
                                @if (auth()->user()->can(['users.view', 'users.update']))
                                    <a class="em-link" href="{{ route('admin.early-access.index') }}">Manage early access →</a>
                                @endif
                                @break
                            @case('moderation')
                                <x-admin.setting-switch name="posting" :options="$options"/>
                                <div class="settings-group">
                                    <h3>Moderation</h3>
                                    <x-admin.setting-switch name="review_jobs" :options="$options"/>
                                    <x-admin.setting-switch name="review_renewals" :options="$options"/>
                                </div>
                                @break
                            @case('subscription-plans')
                                <x-admin.setting-switch name="enforce_plans" :options="$options"/>
                                <p>Enforcement covers advanced candidate search, bulk shortlist actions and advanced analytics. Contact and seat limits apply to new activity. Existing team members keep access.</p>
                                <p>Usage is tracked either way. Monthly promotion credits always follow the plan allowance.</p>
                                @can('subscriptions.manage')
                                    <a class="em-link" href="{{ route('admin.plans.index') }}">Review plan limits →</a>
                                @endcan
                                @break
                            @case('referral-program')
                                <x-admin.setting-switch name="referrals" :options="$options"/>
                                <label>Employer reward
                                    <select name="referral_type" required data-label="Employer reward" data-saved="{{ $options['referral_type'] }}">
                                        @foreach (PromotionType::cases() as $reward)
                                            <option value="{{ $reward->value }}" @selected(old('referral_type', $options['referral_type']) === $reward->value)>1 {{ $reward->label() }} credit</option>
                                        @endforeach
                                    </select>
                                    @error('referral_type')<span class="settings-error">{{ $message }}</span>@enderror
                                </label>
                                <div class="em-pair">
                                    <x-admin.setting-field name="referral_limit" label="Monthly limit per company" min="1" max="100" :options="$options"/>
                                    <x-admin.setting-field name="referral_days" label="Credit validity" unit="days" min="1" max="365" :options="$options"/>
                                </div>
                                <p>Terms apply at first publication. Pausing stops new referrals. Existing signups can still qualify and earned credits keep their expiry.</p>
                                @break
                            @case('founding-employers')
                                <x-admin.setting-switch name="founding_applications" :options="$options"/>
                                <x-admin.setting-field name="founding_limit" label="Maximum enrolled companies" min="1" max="10000" :options="$options"/>
                                <p>Pausing applications hides the public offer. Administrators can still review requests and enroll companies up to the limit.</p>
                                @if (auth()->user()->can(['subscriptions.manage', 'employers.view']))
                                    <a class="em-link" href="{{ route('admin.founding.index') }}">Manage founding employers →</a>
                                @endif
                                @break
                            @case('contact')
                                <div class="em-pair">
                                    <x-admin.setting-field name="contact_email" type="email" label="Email address" maxlength="254" :options="$options"/>
                                    <x-admin.setting-field name="contact_phone" type="tel" label="Phone number" maxlength="30" :options="$options"/>
                                </div>
                                @break
                        @endswitch
                    </div>
                </section>
            @endforeach
            <div class="settings-save">
                <p role="status" x-text="status"></p>
                <button type="submit" class="em-btn primary" :disabled="!changed.length || {{ $errors->has('revision') ? 'true' : 'false' }}">
                    <flux:icon.check class="size-4"/> Save changes
                </button>
            </div>
        </div>
    </form>
</x-employer.layout>

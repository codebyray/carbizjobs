@php
    $title = $listing->exists ? 'Edit job' : 'Post a job';
    $quality = App\Support\EmployerQuality::listing($listing);
    $selectedCompany = old('employer_id', $listing->employer_id ?? request()->integer('company'));
    $selectedStates = (array) old('eligible_states', session()->hasOldInput() ? [] : $listing->eligible_states);
@endphp
<x-employer.layout :title="$title">
    <div class="em-editor" @if ($guided) x-data="postingGuide(@js($errors->any()), @js(['Job details', 'Location', 'Pay', 'Applications']))" @invalid.capture="revealInvalid($event)" @submit="submitStep($event)" @hashchange.window="followAnchor()" @endif>
        <a class="em-link" href="{{ route('dashboard') }}">← Job listings</a>
        <div class="em-heading">
            <div>
                <h1>{{ $title }}</h1>
                <p>Free for {{ \App\Models\JobListing::termDays() }} days from publication. You’ll preview your listing before submitting it.</p>
                @if ($templateName !== null)
                    <p><strong>From {{ $templateName }}</strong> · Review the details before saving. Changes only apply to this job.</p>
                @endif
            </div>
            @unless ($listing->exists)
                <a class="em-btn" href="{{ route('employer.templates.index', ['company' => $selectedCompany ?: null]) }}">
                    <flux:icon.document-text class="size-4"/> Browse templates
                </a>
            @endunless
        </div>
        @if ($guided)
            <x-employer.setup-guide :step="2"/>
        @else
            <nav class="em-tabs posting-steps" aria-label="Jump to a section">
                <a href="#details">Job details</a>
                <a href="#location">Location</a>
                <a href="#pay">Pay</a>
                <a href="#destination">Applications</a>
            </nav>
        @endif
        <form x-data="qualityMeter(@js($quality->checks))" @input.debounce.100ms="updateQuality()" @change="updateQuality()"
              action="{{ $listing->exists ? route('employer.listings.update', $listing) : route('employer.listings.store') }}" method="POST">
            @csrf
            @if ($listing->exists) @method('PUT') @endif
            <x-employer.quality :quality="$quality" title="Listing quality" live/>
            <section id="details" class="em-card em-fields">
                <h2>Job details</h2>
                @if ($guided)
                    <p class="setup-tip">Use a familiar title like “Diesel Technician”. Describe the shift, daily work and qualifications.</p>
                @endif
                @if ($listing->exists)
                    <input type="hidden" name="employer_id" value="{{ $listing->employer_id }}">
                    <div class="em-row"><x-employer.logo :company="$listing->employer"/>{{ $listing->employer->name }}</div>
                @else
                    <label>Company
                        <select name="employer_id" required>
                            @foreach ($companies as $company)
                                <option value="{{ $company->id }}" @selected($selectedCompany == $company->id)>{{ $company->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <a class="em-link" href="{{ route('employer.companies.create', ['posting' => 1, 'template' => $templateKey]) }}">+ Add another company</a>
                @endif
                @include('employer.listings.role-fields')
            </section>
            <section id="location" class="em-card em-fields" x-data="{ workplace: @js(old('workplace', $listing->workplace->value)) }">
                <h2>Location</h2>
                @if ($guided)
                    <p class="setup-tip">Enter the ZIP code where the employee will work so nearby candidates can find the job. For remote work, choose where you can hire.</p>
                @endif
                <label>Workplace
                    <select name="workplace" x-model="workplace" required>
                        <option value="onsite">On-site</option>
                        <option value="hybrid">Hybrid</option>
                        <option value="remote">Remote</option>
                    </select>
                </label>
                <fieldset class="grid gap-4" x-show="workplace !== 'remote'" :disabled="workplace === 'remote'">
                    <x-employer.zip :model="$listing" required/>
                    @unless ($listing->exists)
                        <x-employer.additional-locations/>
                    @endunless
                </fieldset>
                @if ($listing->location_group_id)
                    <p class="text-sm">Changes only affect this listing. <span x-cloak x-show="workplace === 'remote'">Saving it as remote will remove it from the location group.</span></p>
                @endif
                <fieldset x-cloak x-show="workplace === 'remote'" :disabled="workplace !== 'remote'">
                    <legend class="em-label">Eligible states</legend>
                    <p>Leave all unchecked for nationwide remote jobs.</p>
                    <div class="em-states">
                        @foreach ($states as $state)
                            <label class="em-check"><input type="checkbox" name="eligible_states[]" value="{{ $state->code }}" @checked(in_array($state->code, $selectedStates, true))>{{ $state->name }}</label>
                        @endforeach
                    </div>
                </fieldset>
            </section>
            <section id="pay" class="em-card em-fields">
                <h2>Pay (optional)</h2>
                @if ($guided)
                    <p class="setup-tip">A pay range helps candidates find the job using pay filters. Choose the pay basis before entering dollar amounts. You can skip this step.</p>
                @endif
                <label>Pay basis
                    <select name="pay_basis">
                        <option value="">Select a pay basis</option>
                        @foreach (\App\Enums\PayBasis::cases() as $basis)
                            <option value="{{ $basis->value }}" @selected(old('pay_basis', $listing->pay_basis?->value) === $basis->value)>{{ ucfirst(str_replace('_', ' ', $basis->value)) }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="em-pair">
                    @foreach (['minimum' => $listing->pay_min_cents, 'maximum' => $listing->pay_max_cents] as $name => $cents)
                        <label>{{ ucfirst($name) }} ($)<input type="number" min="0" step="0.01" max="9999999.99" name="{{ $name }}" value="{{ old($name, $cents === null ? '' : $cents / 100) }}"></label>
                    @endforeach
                </div>
                <label>Pay notes<input name="pay_notes" maxlength="255" placeholder="Bonuses, commissions or incentives" value="{{ old('pay_notes', $listing->pay_notes) }}"></label>
            </section>
            <section id="destination" class="em-card em-fields" x-data="{ method: @js(old('link_type', $listing->link_type->value)) }">
                <h2>How should candidates apply?</h2>
                @if ($guided)
                    <p class="setup-tip">Choose Quick Apply to receive applications in your dashboard, or send candidates to the exact posting on your careers site. Saving a draft won’t publish the job.</p>
                @endif
                <label>Application method
                    <select name="link_type" required x-model="method">
                        <option value="apply">External application form</option>
                        <option value="details" @selected(old('link_type', $listing->link_type->value) === 'details')>External job details page</option>
                        <option value="onsite" @selected(old('link_type', $listing->link_type->value) === 'onsite')>Accept applications on Car Business Jobs (Quick Apply)</option>
                    </select>
                </label>
                <fieldset x-cloak x-show="method === 'onsite'" :disabled="method !== 'onsite'" class="apply-prompts">
                    <legend class="em-label">Quick Apply questions (optional)</legend>
                    <p>Candidates can send a resume or experience summary and a cover letter. Add up to {{ \App\Models\JobListing::MAX_QUESTIONS }} questions. Each question you enter requires an answer.</p>
                    <small>Ask about job skills, certifications or availability. Leave out sensitive personal information.</small>
                    @for ($i = 0; $i < \App\Models\JobListing::MAX_QUESTIONS; $i++)
                        <label>Question {{ $i + 1 }}
                            <input name="application_questions[]" maxlength="200"
                                   placeholder="{{ ['Which certifications do you hold?', 'What shop equipment have you used?', 'When can you start?'][$i] ?? '' }}"
                                   value="{{ is_string($prompt = old('application_questions.'.$i, $listing->application_questions[$i] ?? null)) ? $prompt : '' }}">
                        </label>
                    @endfor
                </fieldset>
                <label x-show="method !== 'onsite'">Web address<input type="url" name="apply_url" :disabled="method === 'onsite'" :required="method !== 'onsite'" maxlength="4096" placeholder="https://example.com/careers/technician" value="{{ old('apply_url', $listing->apply_url) }}">
                    <small>Use a public link to this specific job. It opens in a new tab.</small>
                </label>
            </section>
            <div class="em-row setup-controls">
                @if ($guided)
                    <x-employer.setup-controls/>
                @endif
                <button @if ($guided) :hidden="!all && !last" @endif class="em-btn primary" type="submit">
                    <span x-text="draftCount > 1 ? 'Save ' + draftCount + ' drafts &amp; preview' : 'Save draft &amp; preview'">Save draft &amp; preview</span>
                    <flux:icon.arrow-right class="size-4"/>
                </button>
                <a class="em-link" href="{{ route('dashboard') }}">Cancel</a>
                <a class="quality-back" href="#quality" @click="$refs.quality.open = true">Listing quality <b x-text="score + '%'">{{ $quality->score }}%</b> ↑</a>
            </div>
        </form>
    </div>
</x-employer.layout>

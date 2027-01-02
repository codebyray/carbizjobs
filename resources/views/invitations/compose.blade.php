@php
    $choices = $jobs->mapWithKeys(fn ($job) => [$job->id => [
        'job' => $job->title, 'company' => $job->employer->name, 'companyId' => $job->employer_id,
        'method' => $job->acceptsOnSite() ? 'Quick Apply' : 'External application',
        'deadline' => now()->addDays(\App\Models\JobInvitation::VALID_DAYS)->min($job->expires_at)->format('M j, Y'),
    ]]);
    $first = Str::before(trim($candidate->display_name), ' ');
    $messages = $templates->pluck('message', 'id')->put(0, \App\Models\JobInvitationTemplate::DEFAULT_MESSAGE);
    if ($candidate->career_stage) {
        $messages->put('training', \App\Models\JobInvitationTemplate::EARLY_CAREER_MESSAGE);
    }
    $draft = old('message', $messages[$candidate->career_stage ? 'training' : 0]);
@endphp
<x-employer.layout title="Invite to apply">
    <div class="em-heading">
        <div>
            <h1>Invite {{ $candidate->display_name }} to apply</h1>
            <p>{{ $candidate->headline }} · Each invitation uses one company contact.</p>
        </div>
        <a class="em-btn" href="{{ route('employer.invitations.templates') }}"><flux:icon.document-duplicate class="size-4"/> Invitation templates</a>
    </div>
    @if ($jobs->isEmpty())
        <section class="em-card em-empty">
            <h2>No eligible jobs</h2>
            <p>Choose a live, non-confidential listing. Jobs with an application or a previous invitation for this candidate are excluded.</p>
            <a class="em-link" href="{{ route('employer.invitations.index') }}">View sent invitations →</a>
        </section>
    @else
        <form method="post" action="{{ route('employer.invitations.store', $candidate) }}"
            x-data="{
                choices: @js($choices), selected: @js((string) $selected?->id), messages: @js($messages), draft: @js($draft),
                get opening() { return this.choices[this.selected] },
                get preview() {
                    const fields = { first_name: @js($first), job: this.opening?.job, company: this.opening?.company }
                    return this.draft.replace(/\{(first_name|job|company)\}/g, (_, key) => fields[key] ?? _)
                }
            }"
            :data-confirm="'Invite ' + @js($candidate->display_name) + ' to apply for ' + opening?.job + ' at ' + opening?.company + '? This uses one contact.'"
            class="grid items-start gap-5 lg:grid-cols-2">
            @csrf
            <input type="hidden" name="origin" value="{{ request()->query('origin') }}">
            <input type="hidden" name="employer_id" :value="opening?.companyId">
            <section class="em-card em-fields min-w-0">
                @if (request('job') && !$selected)
                    <p>The original job is unavailable for a new invitation. Choose another opening.</p>
                @endif
                <label>Job listing
                    <select name="job_listing_id" x-model="selected" required>
                        <option value="">Choose an opening</option>
                        @foreach ($jobs as $job)
                            <option value="{{ $job->id }}" @selected($job->is($selected))>{{ $job->title }} · {{ $job->employer->name }} · {{ $job->city ? $job->city.', '.$job->state_code : 'Remote' }} · #{{ $job->id }}</option>
                        @endforeach
                    </select>
                </label>
                @foreach ($jobs->pluck('employer')->unique('id') as $business)
                    @if ($business->authorizedRecruiters->isNotEmpty())
                        <label x-cloak x-show="opening?.companyId === {{ $business->id }}">Recruiting contact (optional)
                            <select name="recruiter_profile_id" :disabled="opening?.companyId !== {{ $business->id }}">
                                <option value="">Company owner only</option>
                                @foreach ($business->authorizedRecruiters as $person)
                                    <option value="{{ $person->id }}" @selected(old('recruiter_profile_id') == $person->id)>{{ $person->name }} · {{ $person->title }}</option>
                                @endforeach
                            </select>
                            <small>The candidate sees this recruiter’s profile. You remain the sender.</small>
                        </label>
                    @endif
                @endforeach
                @if ($candidate->career_stage)
                    <x-early-career-summary :profile="$candidate"/>
                @endif
                @if ($templates->isNotEmpty() || $candidate->career_stage)
                    <label>Start from a template
                        <select aria-label="Invitation template" @change="if ($event.target.value) draft = messages[$event.target.value]">
                            <option value="">Choose a template to replace the draft</option>
                            <option value="0">Standard invitation</option>
                            @if ($candidate->career_stage)<option value="training">Early career invitation</option>@endif
                            @foreach ($templates as $template)
                                <option value="{{ $template->id }}">{{ $template->name }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <label>Personal message
                    <textarea name="message" rows="6" required minlength="20" maxlength="1500" x-model="draft">{{ $draft }}</textarea>
                    @include('invitations.hint')
                </label>
                <label><span class="em-check flex items-center gap-2"><input type="checkbox" name="pipeline" value="1" @checked(old('pipeline'))> Add to recruiting pipeline</span>
                    <small>New cards are visible to your hiring team and advance from Contacted to Interested on acceptance or Quick Apply. Existing cards keep their automation settings.</small>
                </label>
            </section>
            <section class="em-card em-preview min-w-0 wrap-anywhere">
                <h2>Invitation preview</h2>
                <p x-show="!opening">Choose a job to preview your invitation.</p>
                <div x-show="opening" x-cloak class="space-y-3">
                    <div>
                        <h3 x-text="opening?.job"></h3>
                        <p x-text="opening?.company"></p>
                    </div>
                    <p class="whitespace-pre-line rounded-xl bg-[var(--subtle)] p-4" x-text="preview"></p>
                    <p class="text-sm"><span x-text="opening?.method"></span> · Respond by <span x-text="opening?.deadline"></span> or before the job closes.</p>
                    <p x-show="preview.length > 1500" role="alert">Shorten your personalized message to 1,500 characters.</p>
                </div>
                <div class="em-row">
                    <button class="em-btn primary" :disabled="!opening || preview.length > 1500"><flux:icon.paper-airplane class="size-4"/> Send invitation</button>
                    <a class="em-link" href="{{ route('employer.invitations.index') }}">Cancel</a>
                </div>
            </section>
        </form>
    @endif
</x-employer.layout>

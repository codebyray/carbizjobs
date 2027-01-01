@php
    use App\Models\CandidateProfile;
    $history = collect(old('experience', $profile->experience ?? []))->filter(fn ($job) => is_array($job))->values()->map(function ($job) {
        $job['visible'] = (bool) ($job['visible'] ?? false);
        $job['show_company'] = (bool) ($job['show_company'] ?? false);
        return $job;
    });
@endphp
<x-employer.layout title="Professional profile">
    <div class="em-heading">
        <div>
            <h1>Professional profile</h1>
            <p>{{ $profile->exists ? 'Preview your saved profile and choose who can see it.' : 'Start with a private draft. You decide when to share it.' }}</p>
        </div>
        <div class="em-row">
            <a class="em-btn" href="{{ route('candidate.portfolio.index') }}"><flux:icon.photo class="size-4"/> Project portfolio</a>
            <a class="em-btn" href="{{ route('candidate.certifications.index') }}"><flux:icon.academic-cap class="size-4"/> Certifications</a>
            <a class="em-btn" href="{{ route('candidate.resumes.index') }}"><flux:icon.document-text class="size-4"/> My resumes</a>
            @if ($profile->exists)
                <a class="em-btn" href="{{ route('candidate.profile.preview') }}"><flux:icon.eye class="size-4"/> Preview profile</a>
            @endif
        </div>
    </div>
    @can('profile.own.update')
        <x-portal.profile-progress :progress="new \App\Support\CandidateOnboarding($profile)" editing/>
    @endcan
    <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(310px,1fr)]">
        <aside class="em-card em-fields min-w-0 xl:col-start-2 xl:row-start-1">
            <div class="em-row justify-between">
                <h2>Visibility</h2>
                <span class="em-badge">{{ CandidateProfile::VISIBILITY[$profile->visibility] }}</span>
            </div>
            @if ($profile->exists)
                <p class="wrap-anywhere text-sm">{{ $profile->url() }}</p>
                @if ($profile->visibility !== 'private')
                    <p>Saved edits are visible immediately to your audience.</p>
                @endif
                @can('profile.own.update')
                    <form method="POST" action="{{ route('candidate.profile.visibility') }}" class="grid gap-4"
                        data-confirm="Update your profile visibility and contact preferences? Turning contact off closes pending requests. Going private pauses messaging for both sides and permanently removes Quick Apply project links. Unsaved edits will be lost. Projects shared with your profile audience follow this change. Shared copies may remain elsewhere."
                        x-data="{ audience: @js($profile->visibility) }">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="revision" value="{{ $profile->revision }}">
                        <label>Who can see my profile?
                            <select name="visibility" x-model="audience" @change="$refs.discovery.checked = false; $refs.indexing.checked = false; $refs.contact.checked = false">
                                @foreach (CandidateProfile::VISIBILITY as $value => $label)
                                    <option value="{{ $value }}" @selected($profile->visibility === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <p x-show="audience === 'private'">Only you can preview your profile.</p>
                        <p x-show="audience === 'employers'" x-cloak>Only signed-in employers with an approved company can access your link.</p>
                        <p x-show="audience === 'public'" x-cloak>Anyone with the link can view and share your profile.</p>
                        <small x-show="audience !== 'private'" x-cloak>Shared portfolio projects, certification names and badges follow this audience. Employer-only entries stay restricted to approved employers.</small>
                        <label class="em-check" x-show="audience !== 'private'" x-cloak>
                            <input type="checkbox" name="discoverable" x-ref="discovery" value="1" @checked($profile->discoverable) :disabled="audience === 'private'">
                            List me in the candidate directory for this audience
                        </label>
                        <div x-show="audience !== 'private'" x-cloak>
                            <label class="em-check">
                                <input type="checkbox" name="accepts_contact" x-ref="contact" value="1" @checked($profile->accepts_contact) :disabled="audience === 'private'">
                                Allow contact requests from approved employers
                            </label>
                            <small>Directory members can also receive invitations to apply. Turning contact off closes pending requests and invitations. Accepted conversations stay open. Making your profile private revokes shared reference access.</small>
                        </div>
                        @unless (\App\Models\PlatformSetting::option('candidate_directory'))
                            <p>The directory is paused. Your preference applies when it reopens.</p>
                        @endunless
                        <label class="em-check" x-show="audience === 'public'" x-cloak>
                            <input type="checkbox" name="indexable" x-ref="indexing" value="1" @checked($profile->indexable) :disabled="audience !== 'public'">
                            Allow search engines to index my public profile
                        </label>
                        <button class="em-btn">Update visibility</button>
                    </form>
                @endcan
            @else
                <p>Save your profile to unlock preview and sharing. Add a headline and introduction before making it visible.</p>
            @endif
            <p>Keep your street address, personal contact details and private work information out of visible fields.</p>
        </aside>
        @can('profile.own.update')
            <form method="POST" action="{{ route('candidate.profile.save') }}" enctype="multipart/form-data" class="grid min-w-0 gap-5 xl:col-start-1 xl:row-start-1"
                @if ($profile->visibility !== 'private') data-confirm="Save these edits to your visible profile now?" @endif>
                @csrf
                @method('PUT')
                <input type="hidden" name="revision" value="{{ old('revision', $profile->exists ? $profile->revision : 0) }}">
                <section class="em-card em-fields">
                    <h2 id="setup-identity">About you</h2>
                    @unless ($profile->exists)
                        <label>Permanent profile handle
                            <input name="handle" value="{{ old('handle') }}" placeholder="alex-rivera" maxlength="33" required>
                        </label>
                        <p>Your link will look like /candidates/&#64;alex-rivera. Choose 3–32 letters, numbers or hyphens. You can’t change this later.</p>
                    @endunless
                    <label>Display name<input name="display_name" value="{{ old('display_name', $profile->display_name ?? auth()->user()->name) }}" maxlength="80" required></label>
                    <label id="setup-headline">Professional headline<input name="headline" value="{{ old('headline', $profile->headline) }}" maxlength="120" placeholder="ASE-certified technician specializing in diagnostics"></label>
                    <div class="em-pair">
                        <label>City<input name="city" maxlength="80" value="{{ old('city', $profile->city) }}"></label>
                        <label>State
                            <select name="state_code">
                                <option value="">No state shown</option>
                                @foreach ($states as $code => $name)
                                    <option value="{{ $code }}" @selected(old('state_code', $profile->state_code) === $code)>{{ $name }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <label id="setup-intro">Introduction<textarea name="intro" rows="4" maxlength="2000" placeholder="What do you enjoy working on? What would you like to do next?">{{ old('intro', $profile->intro) }}</textarea></label>
                    <label>Portfolio or professional website<input name="website" type="url" maxlength="500" placeholder="https://" value="{{ old('website', $profile->website) }}"></label>
                    @if ($profile->photo)
                        <div class="em-row">
                            <img class="size-16 rounded-full" src="{{ route('candidate.profile.photo') }}" alt="Current profile photo">
                            <label class="em-check"><input type="checkbox" name="remove_photo" value="1"> Remove photo</label>
                        </div>
                    @endif
                    <label>Profile photo<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
                    <p>JPG, PNG or WebP up to 5 MB. Use a photo between 100 and 4,096 pixels per side. We crop it to a square.</p>
                </section>
                @include('candidate.profile.early-career-fields')
                <section class="em-card em-fields">
                    <h2>Skills and career goals</h2>
                    <div class="em-pair">
                        @foreach (['availability' => ['Availability', CandidateProfile::AVAILABILITY], 'workplace' => ['Work preference', CandidateProfile::WORKPLACES]] as $key => [$label,$options])
                            <label>{{ $label }}
                                <select name="{{ $key }}">
                                    <option value="">No preference shown</option>
                                    @foreach ($options as $value => $text)
                                        <option value="{{ $value }}" @selected(old($key, $profile->$key) === $value)>{{ $text }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endforeach
                    </div>
                    <p>Separate skills and specialties with commas. Removing or renaming a skill ends its endorsement requests and removes its endorsements.</p>
                    <div class="em-row">
                        <a class="em-link" href="{{ route('candidate.endorsements.index') }}">Manage skill endorsements →</a>
                        <a class="em-link" href="{{ route('candidate.references.index') }}">Professional references →</a>
                    </div>
                    @foreach (CandidateProfile::SECTIONS as $key => $label)
                        @if ($key === 'credentials')
                            <p class="text-sm">Your shared certifications appear automatically. Use this field for other licenses. Text entered here follows profile visibility and stays visible until you edit it.</p>
                        @endif
                        <label id="setup-{{ $key }}">{{ $label }}<textarea name="{{ $key }}" maxlength="1000" rows="2">{{ old($key, $profile->$key) }}</textarea></label>
                    @endforeach
                </section>
                <section class="em-card em-fields" x-data="{ jobs: @js($history) }">
                    <h2>Work history</h2>
                    <p>Roles are hidden until you choose to display them. Company names have a separate control.</p>
                    <template x-for="(job, i) in jobs" :key="i">
                        <fieldset class="grid min-w-0 gap-4 border-t border-slate-400/30 pt-5">
                            <label>Job title<input :name="'experience['+i+'][title]'" x-model="job.title" maxlength="100" required></label>
                            <div class="em-pair">
                                <label>Company<input :name="'experience['+i+'][company]'" x-model="job.company" maxlength="120"></label>
                                <label>Dates<input :name="'experience['+i+'][period]'" x-model="job.period" maxlength="50" placeholder="2022 – Present"></label>
                            </div>
                            <label>Highlights<textarea :name="'experience['+i+'][description]'" x-model="job.description" rows="3" maxlength="800"></textarea></label>
                            <label class="em-check"><input type="checkbox" :name="'experience['+i+'][visible]'" value="1" x-model="job.visible"> Show this role</label>
                            <label class="em-check" x-show="job.visible"><input type="checkbox" :name="'experience['+i+'][show_company]'" value="1" :disabled="!job.visible" x-model="job.show_company"> Show company name</label>
                            <button type="button" class="em-btn compact danger justify-self-start" @click="jobs.splice(i,1)">Remove role</button>
                        </fieldset>
                    </template>
                    <button type="button" class="em-btn" x-show="jobs.length < 12" @click="jobs.push({title:'',company:'',period:'',description:'',visible:false,show_company:false})">
                        <flux:icon.plus class="size-4"/> Add role
                    </button>
                </section>
                <div class="flex justify-end">
                    <button type="submit" class="em-btn primary" disabled x-data :disabled="false">{{ $profile->exists ? 'Save profile' : 'Save private draft' }}</button>
                    <noscript>Enable JavaScript to edit work history and save your profile.</noscript>
                </div>
            </form>
        @else
            <p>Editing is unavailable for this account.</p>
        @endcan
    </div>
</x-employer.layout>

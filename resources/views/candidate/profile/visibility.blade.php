@php
    use App\Models\CandidateProfile;
    $privacy = request()->routeIs('candidate.privacy.index');
@endphp
<form method="POST" action="{{ route($privacy ? 'candidate.privacy.visibility' : 'candidate.profile.visibility') }}" class="grid gap-4"
    data-confirm="Update your profile visibility and contact preferences? Turning contact off closes pending requests. Going private pauses messaging for both sides and permanently removes Quick Apply project links and shared reference access. Unsaved edits will be lost. Projects shared with your profile audience follow this change. Shared copies may remain elsewhere."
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
    <p x-show="audience === 'employers'" x-cloak>Approved employers and authorized teammates with an existing recruiting record can view your profile.</p>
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
    <button class="em-btn primary">Update visibility</button>
</form>

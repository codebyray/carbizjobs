@php
    use App\Models\CandidateCertification;
    $field = static function ($key, $initial = '') use ($retry) {
        $value = $retry ? old($key) : $initial;
        return is_string($value) ? $value : '';
    };
    $reviewPending = $current?->latestReview?->status === 'pending';
    $kind = $field('kind', $current?->kind ?? 'ase');
    $name = $field('name', $current?->name);
    $visibility = $field('visibility', $current?->visibility ?? 'private');
@endphp
<form action="{{ $current ? route('candidate.certifications.update', $current) : route('candidate.certifications.store') }}"
    method="POST" enctype="multipart/form-data" class="em-fields resume-form"
    x-data="{ kind: @js($kind), entry: @js($name), visibility: @js($visibility), selected: '' }"
    :data-confirm="entry + ' — ' + (visibility === 'private' ? 'Only you can see this certification.' : visibility === 'employers' ? 'Approved employers with profile access can see this name while current.' : 'Everyone with profile access can see this name while current.') + ' Any matching job preference will move here. {{ $reviewPending ? 'Changing the code, type, dates or document closes your pending review.' : 'Your document stays private unless you request a review.' }}'">
    @csrf
    @if ($current)
        @method('PUT')
        <input type="hidden" name="editing" value="{{ $current->id }}">
        <input type="hidden" name="revision" value="{{ $current->revision }}">
    @elseif ($suggestions)
        <div>
            <strong class="text-sm">From job preferences</strong>
            <small>Choose an entry to fill the form. Saving moves it here for future updates.</small>
            <div class="em-row mt-2">
                @foreach ($suggestions as $suggestion)
                    <button type="button" class="em-btn compact" @click="kind = @js($suggestion['kind']); entry = @js($suggestion['name']); $refs.entry.focus()">
                        {{ $suggestion['name'] }}
                    </button>
                @endforeach
            </div>
        </div>
    @endif
    @if ($current?->latestReview?->reviewed_at && ! $current->latestReview->superseded_at)
        <p class="text-sm">Changing the credential or its document means the previous decision will no longer apply. Save your changes, then submit a new request with fresh consent. @if ($current->latestReview->badge_visible) Changing the audience hides your badge until you choose to show it again. @endif</p>
    @elseif ($reviewPending)
        <p class="text-sm">Changing the code, type, dates or document closes your pending request. You can change visibility or job matching without interrupting the review.</p>
    @endif
    <label>Certification type
        <select name="kind" required x-model="kind">
            @foreach (CandidateCertification::KINDS as $key => $label)
                <option value="{{ $key }}" @selected($kind === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label><span x-text="kind === 'ase' ? 'ASE code' : 'Manufacturer certification name'">Code or name</span>
        <input name="name" required maxlength="80" x-ref="entry" x-model="entry" autocomplete="off"
            :placeholder="kind === 'ase' ? 'e.g. A5' : 'e.g. Ford Senior Master'" value="{{ $name }}">
        <small>Use one code or the full manufacturer credential. Leave personal ID numbers out.</small>
    </label>
    <div class="em-pair">
        <label>Issued
            <input type="date" name="issued_on" max="{{ today()->toDateString() }}" value="{{ $field('issued_on', $current?->issued_on?->toDateString()) }}">
        </label>
        <label>Expires
            <input type="date" name="expires_on" value="{{ $field('expires_on', $current?->expires_on?->toDateString()) }}">
        </label>
    </div>
    <label>Show on profile
        <select name="visibility" required x-model="visibility">
            @foreach (CandidateCertification::VISIBILITY as $key => $label)
                <option value="{{ $key }}" @selected($visibility === $key)>{{ $label }}</option>
            @endforeach
        </select>
        <small x-show="visibility === 'profile'">Anyone who can see your profile can see this entry, including search engines if indexing is enabled.</small>
        <small x-cloak x-show="visibility === 'employers'">Only approved employers who can access your profile can see this entry.</small>
    </label>
    <label class="em-check">
        <input type="checkbox" name="use_for_matching" value="1" @checked($retry ? old('use_for_matching') : ($current?->use_for_matching ?? true))>
        Use for private job matching
    </label>
    <div>
        <label class="resume-drop">
            <flux:icon.document-arrow-up class="size-6"/>
            <span x-show="!selected">{{ $current?->path ? 'Replace private document' : 'Add private document (optional)' }}</span>
            <span x-cloak x-show="selected" x-text="selected"></span>
            <input type="file" name="file" accept=".pdf,.png,.jpg,.jpeg" x-ref="upload" aria-label="Certification document"
                @change="selected = $event.target.files[0]?.name ?? ''">
        </label>
        <small>PDF, PNG or JPEG · Up to {{ CandidateCertification::MAX_MB }} MB</small>
        <button class="em-btn compact mt-2" type="button" x-cloak x-show="selected" @click="$refs.upload.value = ''; selected = ''">Clear file</button>
        @if ($current?->path)
            <label class="em-check mt-3" x-show="!selected">
                <input type="checkbox" name="remove_file" value="1" :disabled="!!selected"> Remove current document
            </label>
        @endif
    </div>
    <div class="em-row">
        <button class="em-btn primary" type="submit"><flux:icon.check class="size-4"/> {{ $current ? 'Save changes' : 'Save certification' }}</button>
        @if ($current)
            <button class="em-btn" type="button" @click="$el.form.reset(); kind = @js($kind); entry = @js($name); visibility = @js($visibility); selected = ''; editing = false">Cancel</button>
        @endif
    </div>
</form>

@php
    $retry = $errors->any() && is_string(old('label')) && old('editing') === ($current ? (string) $current->id : null);
@endphp
<form class="em-fields resume-form" method="POST" enctype="multipart/form-data"
      action="{{ $current ? route('candidate.resumes.update', $current) : route('candidate.resumes.store') }}"
      x-data="{ selected: '' }"
      @if ($current) data-confirm="Update {{ $current->label }}? A replacement file will permanently replace the original.{{ $current->resume_draft_id ? ' Replacing it will also disconnect this file from the editable version.' : '' }}" @endif>
    @csrf
    @if ($current)
        @method('PUT')
        <input type="hidden" name="editing" value="{{ $current->id }}">
    @endif
    <label>Resume name
        <input name="label" maxlength="80" required x-ref="label" autocomplete="off" placeholder="e.g. Service advisor"
               value="{{ $retry ? old('label') : $current?->label }}">
    </label>
    <div>
        <label class="resume-drop">
            <flux:icon.document-arrow-up class="size-7"/>
            <span x-show="!selected">{{ $current ? 'Choose a replacement file (optional)' : 'Choose a file or drop it here' }}</span>
            <span x-cloak x-show="selected" x-text="selected"></span>
            <input type="file" name="file" accept=".pdf,.doc,.docx" @required(! $current) x-ref="upload"
                   aria-label="{{ $current ? 'Replace resume file' : 'Choose resume file' }}"
                   @change="selected = $event.target.files[0]?.name ?? '';
                       if (!$refs.label.value.trim()) $refs.label.value = selected.replace(/\.[^.]+$/, '').slice(0, 80)">
        </label>
        <small>PDF, DOC or DOCX · Up to {{ \App\Models\CandidateResume::MAX_MB }} MB</small>
        <button class="em-btn compact mt-2" type="button" x-cloak x-show="selected"
                @click="$refs.upload.value = ''; selected = ''">Clear file</button>
    </div>
    @if (! $current && $resumes->isNotEmpty())
        <label class="em-row em-check">
            <input name="default" type="checkbox" value="1" @checked($retry && old('default'))> Make this my default resume
        </label>
    @endif
    <div class="em-row">
        <button type="submit" class="em-btn primary">
            @if ($current)
                <flux:icon.check class="size-4"/> Save changes
            @else
                <flux:icon.cloud-arrow-up class="size-4"/> Upload resume
            @endif
        </button>
        @if ($current)
            <button class="em-btn" type="button" @click="$el.form.reset(); selected = ''; editing = false">Cancel</button>
        @endif
    </div>
</form>

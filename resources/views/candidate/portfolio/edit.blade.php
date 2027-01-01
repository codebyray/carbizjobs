@php
    use App\Models\PortfolioProject;
    $details = $project->details ?? [];
    $held = $profileHeld || ($project->exists && $project->moderation?->hidden_at);
    $shared = !$held && $project->visibility !== 'private';
    $heading = $project->exists ? 'Edit project' : 'Add project';
@endphp
<x-employer.layout :title="$heading">
    <a class="em-link" href="{{ route('candidate.portfolio.index') }}">← Project portfolio</a>
    <div class="em-heading">
        <div>
            <h1>{{ $heading }}</h1>
            <p>{{ $held ? 'Editing this project won’t lift a moderation hold.' : ($shared ? 'Anyone with access to this project will see your changes.' : 'Only you can see this project until you choose to share it.') }}</p>
        </div>
        <span class="em-badge">{{ PortfolioProject::AUDIENCES[$project->visibility] }}</span>
    </div>
    <x-content-correction :item="$project" editing/>
    <form method="POST" enctype="multipart/form-data" id="portfolio-editor"
        action="{{ $project->exists ? route('candidate.portfolio.update', $project) : route('candidate.portfolio.store') }}"
        @if ($shared) data-confirm="Update this project and its photos for your selected audience?" @endif>
        @csrf
        @if ($project->exists) @method('PUT') @endif
        <input type="hidden" name="revision" value="{{ old('revision', $project->exists ? $project->revision : 0) }}">
        <div class="grid items-start gap-x-5 lg:grid-cols-[1.15fr_1fr]">
            <section class="em-card em-fields">
                <h2>Project details</h2>
                <label>Project title
                    <input required name="title" maxlength="100" value="{{ old('title', $project->title) }}" placeholder="Diagnosing a rough idle">
                </label>
                <label>What did you do?
                    <textarea required name="description" rows="5" maxlength="2000" placeholder="Describe the problem, your role and the steps you took.">{{ old('description', $details['description'] ?? '') }}</textarea>
                </label>
                <label>Result
                    <textarea name="result" rows="3" maxlength="600" placeholder="How did you check the repair? What changed?">{{ old('result', $details['result'] ?? '') }}</textarea>
                </label>
                <label>Completed
                    <input type="month" name="completed" min="1900-01" max="{{ today()->format('Y-m') }}" value="{{ old('completed', $details['completed'] ?? '') }}">
                </label>
                <label>Skills used
                    <input name="skills" maxlength="400" placeholder="Diagnostics, electrical testing" value="{{ old('skills', implode(', ', $details['skills'] ?? [])) }}">
                </label>
                <label>Tools and equipment
                    <input name="tools" maxlength="400" placeholder="Scan tool, multimeter" value="{{ old('tools', implode(', ', $details['tools'] ?? [])) }}">
                    <small>Separate items with commas. Up to 12 skills and 12 tools.</small>
                </label>
            </section>
            <section class="em-card em-fields">
                <h2>Before and after</h2>
                <p class="text-sm">Add either or both photos. Use JPG, PNG or WebP, up to 4 MB each and 100–4096 pixels per side.</p>
                @foreach (PortfolioProject::PHOTOS as $field => $label)
                    <div class="portfolio-upload" x-data="{ preview: '', destroy() { if (this.preview) URL.revokeObjectURL(this.preview) } }">
                        <label>
                            <strong>{{ $label }} photo</strong>
                            <span>
                                @if ($project->$field)
                                    <img x-show="!preview" src="{{ route('candidate.portfolio.photo', [$project, $project->$field]) }}" alt="Saved {{ strtolower($label) }} photo">
                                @else
                                    <flux:icon.photo x-show="!preview" class="size-9"/>
                                @endif
                                <img x-cloak x-show="preview" :src="preview || null" alt="New {{ strtolower($label) }} photo">
                            </span>
                            <input type="file" accept="image/jpeg,image/png,image/webp" name="{{ $field }}" x-ref="file"
                                @change="destroy(); preview = $el.files.length ? URL.createObjectURL($el.files[0]) : ''">
                        </label>
                        <button type="button" class="em-link" x-cloak x-show="preview"
                            @click="destroy(); preview = ''; $refs.file.value = ''">Clear selection</button>
                        @if ($project->$field)
                            <label class="em-check" x-show="!preview">
                                <input type="checkbox" name="remove_{{ $field }}" :disabled="!!preview" value="1"> Remove saved {{ strtolower($label) }} photo
                            </label>
                        @endif
                    </div>
                @endforeach
                <p class="text-sm">Use photos you have permission to share. Cover license plates, VINs, faces and customer details before uploading.</p>
            </section>
        </div>
        <div class="em-row justify-end">
            <a class="em-btn" href="{{ route('candidate.portfolio.index') }}">Cancel</a>
            <button class="em-btn primary" type="submit"><flux:icon.check class="size-4"/> {{ $project->exists ? 'Save changes' : 'Save private project' }}</button>
        </div>
    </form>
</x-employer.layout>

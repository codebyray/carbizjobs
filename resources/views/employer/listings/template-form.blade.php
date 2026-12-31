@php($title = $template->exists ? 'Edit job template' : 'Create job template')
<x-employer.layout :title="$title">
    <div class="em-editor">
        <a class="em-link" href="{{ route('employer.templates.index') }}">← Job templates</a>
        <div class="em-heading">
            <div>
                <h1>{{ $title }}</h1>
                <p>Save the details you reuse. Choose a company, location, pay range and application method for each new job.</p>
            </div>
        </div>
        <form method="POST" action="{{ $template->exists ? route('employer.templates.update', $template) : route('employer.templates.store') }}">
            @csrf
            @if ($template->exists) @method('PUT') @endif
            <section class="em-card em-fields">
                <label>Template name
                    <input name="name" required maxlength="100" value="{{ old('name', $template->name) }}" placeholder="e.g. Service advisor – weekend shift">
                    <small>Only you can see this name. It won’t appear on the job board.</small>
                    @error('name') <span class="text-sm text-[var(--danger)]">{{ $message }}</span> @enderror
                </label>
                <h2 class="border-t border-[var(--line)] pt-5">Job details</h2>
                @include('employer.listings.role-fields', ['listing' => $template])
            </section>
            <div class="em-row justify-end">
                <a class="em-btn" href="{{ route('employer.templates.index') }}">Cancel</a>
                <button class="em-btn primary"><flux:icon.bookmark class="size-4"/> Save template</button>
            </div>
        </form>
    </div>
</x-employer.layout>

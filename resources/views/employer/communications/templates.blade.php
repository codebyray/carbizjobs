<x-employer.layout title="Response templates">
    <div class="em-editor">
        <a class="em-link" href="{{ route('employer.applicants.index') }}">← Applicants</a>
        <div class="em-heading">
            <div>
                <h1>Response templates</h1>
                <p>Only you can use these templates. Changes leave sent messages intact.</p>
            </div>
        </div>
        @foreach (collect([null])->concat($templates) as $template)
            <details class="em-card application-template" @if (!$template && $templates->isEmpty()) open @endif>
                <summary>{{ $template ? $template->name.' · '.$template->kind->label() : '+ New response template' }}</summary>
                <form class="em-fields" method="POST" action="{{ $template ? route('employer.applicants.templates.update', $template) : route('employer.applicants.templates.store') }}">
                    @csrf
                    @if ($template) @method('PUT') @endif
                    <label>Template name
                        <input name="name" required maxlength="80" value="{{ $template?->name }}" placeholder="Service technician follow-up">
                    </label>
                    <label>Update type
                        <select name="kind" required>
                            @foreach (\App\Enums\ApplicationTemplate::cases() as $type)
                                <option value="{{ $type->value }}" @selected($template?->kind === $type)>{{ $type->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Message
                        <textarea name="communication_body" rows="5" required minlength="10" maxlength="2000">{{ $template?->body }}</textarea>
                        @include('employer.communications.hint')
                    </label>
                    <button class="em-btn primary"><flux:icon.check class="size-4"/> Save template</button>
                </form>
                @if ($template)
                    <form class="px-6 pb-5" method="POST" action="{{ route('employer.applicants.templates.delete', $template) }}"
                        data-confirm="Delete this response template? Sent messages will stay on their applications.">
                        @csrf
                        @method('DELETE')
                        <button class="em-btn danger compact"><flux:icon.trash class="size-4"/> Delete template</button>
                    </form>
                @endif
            </details>
        @endforeach
    </div>
</x-employer.layout>

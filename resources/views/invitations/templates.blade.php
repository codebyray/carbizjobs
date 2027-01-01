<x-employer.layout title="Invitation templates">
    <div class="em-editor">
        <a class="em-link" href="{{ route('employer.invitations.index') }}">← Job invitations</a>
        <div class="em-heading">
            <div>
                <h1>Invitation templates</h1>
                <p>Only you can use these templates. Editing a template leaves sent invitations unchanged.</p>
            </div>
        </div>
        @foreach (collect([null])->concat($templates->items()) as $template)
            @php($retry = $errors->any() && (int) old('editing') === (int) $template?->id)
            <details class="em-card application-template" @if ($retry || (!$template && $templates->isEmpty())) open @endif>
                <summary>{{ $template?->name ?? '+ New invitation template' }}</summary>
                <form class="em-fields" method="post" action="{{ $template ? route('employer.invitations.templates.update', $template) : route('employer.invitations.templates.store') }}">
                    @csrf
                    @if ($template) @method('PUT') @endif
                    <input type="hidden" name="editing" value="{{ $template?->id }}">
                    <label>Template name
                        <input name="name" required maxlength="60" value="{{ $retry ? old('name') : $template?->name }}" placeholder="Service department introduction">
                    </label>
                    <label>Message
                        <textarea name="message" rows="5" required minlength="20" maxlength="1500">{{ $retry ? old('message') : $template?->message }}</textarea>
                        @include('invitations.hint')
                    </label>
                    <button class="em-btn primary"><flux:icon.check class="size-4"/> Save template</button>
                </form>
                @if ($template)
                    <form class="px-6 pb-5" method="post" action="{{ route('employer.invitations.templates.delete', $template) }}"
                        data-confirm="Delete this invitation template? Sent invitations will stay in your history.">
                        @csrf @method('DELETE')
                        <button class="em-btn danger compact"><flux:icon.trash class="size-4"/> Delete template</button>
                    </form>
                @endif
            </details>
        @endforeach
        {{ $templates->links() }}
    </div>
</x-employer.layout>

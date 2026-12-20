@php
    $editor = (string) ($reply?->id ?? 'new');
    $restore = old('editor') === $editor;
@endphp
<form method="POST" action="{{ $reply ? route('admin.support.replies.update', $reply) : route('admin.support.replies.store') }}"
    class="em-fields" data-confirm="Save these changes to the shared reply library?">
    @csrf
    <input type="hidden" name="editor" value="{{ $editor }}">
    @if ($reply)
        @method('PUT')
        <input type="hidden" name="revision" value="{{ $restore ? old('revision') : $reply->revision }}">
    @endif
    <div class="em-pair">
        <label>Title
            <input id="{{ $editor }}-title" name="title" required maxlength="100" value="{{ $restore ? old('title') : $reply?->title }}">
        </label>
        <label>Category
            <select name="category">
                <option value="">All categories</option>
                @foreach (\App\Models\SupportTicket::CATEGORIES as $key => $label)
                    <option value="{{ $key }}" @selected(($restore ? old('category') : $reply?->category) === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
    </div>
    <label>Reply text
        <textarea name="body" required rows="5" maxlength="6000">{{ $restore ? old('body') : $reply?->body }}</textarea>
        <small>Use <strong>[first_name]</strong> for the requester’s first name and <strong>[ticket_number]</strong> for the request number.</small>
    </label>
    <button class="em-btn primary" type="submit"><flux:icon.check class="size-4"/> {{ $reply ? 'Save changes' : 'Create reply' }}</button>
</form>

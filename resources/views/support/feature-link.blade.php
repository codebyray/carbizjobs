<section class="em-card em-fields">
    <h2>Feature request</h2>
    @if ($ticket->featureIdea)
        <strong>{{ $ticket->featureIdea->title }}</strong>
        <a class="em-link" href="{{ route('admin.support.features', ['q' => $ticket->featureIdea->title]) }}">Manage board entry →</a>
        <form method="POST" action="{{ route('admin.support.features.connect', $ticket) }}" data-confirm="The board entry and votes will stay intact.">
            @csrf @method('PATCH')
            <input type="hidden" name="revision" value="{{ $ticket->revision }}">
            <input type="hidden" name="mode" value="unlink">
            <button type="submit" class="em-btn compact">Unlink request</button>
        </form>
    @else
        <p>Group similar suggestions under one board entry. The ticket and screenshots stay private.</p>
        @if ($ideas->isNotEmpty())
            <form method="POST" class="grid gap-3" action="{{ route('admin.support.features.connect', $ticket) }}" data-confirm="The requester can see the linked entry when it is public.">
                @csrf @method('PATCH')
                <input type="hidden" name="revision" value="{{ $ticket->revision }}">
                <input type="hidden" name="mode" value="link">
                <label>Existing request
                    <select name="idea_id" required>
                        <option value="">Choose a board entry</option>
                        @foreach ($ideas as $option)
                            <option value="{{ $option->id }}">{{ $option->title }}{{ $option->published ? '' : ' (hidden)' }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="submit" class="em-btn compact">Link request</button>
            </form>
        @endif
        <details @if (old('editor') === 'new') open @endif>
            <summary class="em-btn compact"><flux:icon.plus class="size-4"/> New board entry</summary>
            <form method="POST" class="grid gap-4 mt-4" action="{{ route('admin.support.features.connect', $ticket) }}"
                  data-confirm="Check the visibility. Public entries show the title, summary, stage and vote count to everyone.">
                @csrf @method('PATCH')
                <input type="hidden" name="revision" value="{{ $ticket->revision }}">
                <input type="hidden" name="mode" value="create">
                @include('support.feature-fields', ['idea' => null])
            </form>
        </details>
    @endif
</section>

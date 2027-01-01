@props(['item', 'editing' => false])
@if ($item->exists && ($case = $item->moderation))
    <section class="em-card em-fields my-4 wrap-anywhere" aria-label="Requested corrections">
        <div class="em-row">
            <flux:icon.shield-check class="size-5"/>
            <h2>{{ $case->hidden_at ? 'Temporarily hidden' : 'Changes requested' }}</h2>
            @if ($case->submitted_at)<span class="em-badge pending">Awaiting review</span>@endif
        </div>
        <p class="whitespace-pre-line">{{ $case->instructions->message }}</p>
        @if ($case->hidden_at)
            <p>Only you and the review team can see this {{ $case->portfolio_project_id ? 'project' : 'profile' }} while it is on hold. Changing the audience won’t lift the hold.</p>
        @endif
        @unless ($case->submitted_at)
            @can('profile.own.update')
                @if ($editing)
                    <p>Save your changes, then send them for review from your project portfolio.</p>
                @else
                    <form method="POST" class="grid gap-3" action="{{ route('candidate.corrections.submit', $case) }}"
                        data-confirm="Send the saved version and your response to the review team? Save any unsaved edits first.">
                        @csrf
                        <input type="hidden" name="version" value="{{ $case->version }}">
                        <input type="hidden" name="revision" value="{{ $item->revision }}">
                        <label>Response to the review team
                            <textarea name="message" rows="2" maxlength="1000" @required($item->revision === $case->instructions->revision)
                                placeholder="Explain what you changed. Leave out personal documents."></textarea>
                        </label>
                        <p>Save edits before submitting. A response is required if the saved version is unchanged.</p>
                        <button class="em-btn primary justify-self-start"><flux:icon.paper-airplane class="size-4"/> Send for review</button>
                    </form>
                @endif
            @endcan
        @endunless
        @can('profile.own.update')
            <x-open-dispute :action="route('disputes.appeal', $case)" :version="$case->version"
                :existing="$case->disputes()->where('target', 'appeal:'.$case->instructions->id)->value('id')"/>
        @endcan
    </section>
@endif

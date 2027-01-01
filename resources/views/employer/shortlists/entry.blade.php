<article class="shortlist-entry" x-data>
    @if ($profile->photo)
        <img class="size-14 rounded-full" src="{{ route('candidates.photo', $profile->handle) }}" alt="" loading="lazy">
    @else
        <span class="shortlist-initials">{{ $profile->initials() }}</span>
    @endif
    <div class="min-w-0">
        @if ($bulk)
            <input type="hidden" name="versions[{{ $entry->id }}]" value="{{ $entry->revision }}" form="bulk-shortlist">
            <label class="talent-select">
                <input type="checkbox" form="bulk-shortlist" name="picked[]" value="{{ $entry->id }}" x-model="picked">
                Select<span class="sr-only">{{ $profile->display_name }}</span>
            </label>
        @endif
        <h3><a class="em-link" href="{{ $profile->url() }}">{{ $profile->display_name }} <flux:icon.arrow-up-right class="inline size-4"/></a></h3>
        <strong>{{ $profile->headline }}</strong>
        <x-employer.portfolio-link :count="$profile->portfolio_projects_count" :url="route('employer.shortlists.record', $entry)"/>
        <x-credential-badges :certificates="$profile->certifications"/>
        <p class="text-sm">{{ implode(' · ', array_filter([$profile->location(), \App\Models\CandidateProfile::AVAILABILITY[$profile->availability] ?? null, \App\Models\CandidateProfile::WORKPLACES[$profile->workplace] ?? null])) }}</p>
        @if ($profile->skills)<p class="mt-2 text-sm">{{ Str::limit($profile->skills,130) }}</p>@endif
        @if ($entry->shortlists->isNotEmpty())
            <div class="shortlist-tags">
                @foreach ($entry->shortlists as $list)
                    <a href="{{ route('employer.shortlists.index', ['list'=>$list->id,'company'=>$tools->company?->id]) }}">{{ $list->name }}</a>
                @endforeach
            </div>
        @endif
        @if (filled($entry->note))
            <div class="shortlist-note">
                <flux:icon.lock-closed class="size-4 shrink-0" aria-label="Private note"/>
                <p class="line-clamp-2 whitespace-pre-line">{{ $entry->note }}</p>
            </div>
        @endif
    </div>
    <div class="shortlist-actions">
        @if (auth()->user()->can(['jobs.own.view', 'applications.own.view']))
            <x-employer.record-link source="shortlists" :record="$entry"/>
        @endif
        @if ($directory && $profile->discoverable)
            <x-employer.pool-button :profile="$profile"/>
        @endif
        <x-employer.invite-button :profile="$profile" :targets="$inviteTargets"/>
        @include('contacts.trigger')
        @if (auth()->user()->can(['jobs.own.view', 'applications.own.view', 'applications.own.update']))
            <a class="em-btn" href="{{ route('employer.pipeline.index', ['candidate' => $profile->id]) }}"><flux:icon.view-columns class="size-4"/> Add to pipeline</a>
        @endif
        <small>Saved {{ $entry->created_at->format('M j, Y') }}</small>
        <div class="flex gap-2">
            <button class="em-btn" @click="$refs.edit.showModal()" aria-label="Edit lists and note for {{ $profile->display_name }}">
                <flux:icon.pencil-square class="size-4"/> Lists &amp; note
            </button>
            <form method="POST" action="{{ route('employer.shortlists.remove', [$entry] + $return) }}"
                  data-confirm="Remove {{ $profile->display_name }} from all lists and delete your private note?">
                @csrf @method('DELETE')
                <input type="hidden" name="revision" value="{{ $entry->revision }}">
                <button class="em-btn danger" title="Remove candidate" aria-label="Remove {{ $profile->display_name }}"><flux:icon.bookmark-slash class="size-4"/><span class="sr-only">Remove candidate</span></button>
            </form>
        </div>
    </div>
    <dialog class="account-dialog" x-ref="edit" aria-labelledby="edit-{{ $entry->id }}" @close="$el.querySelector('form').reset()">
        <form method="POST" action="{{ route('employer.shortlists.update', [$entry] + $return) }}">
            @csrf @method('PATCH')
            <input type="hidden" name="revision" value="{{ $entry->revision }}">
            <header>
                <h2 id="edit-{{ $entry->id }}">{{ $profile->display_name }}</h2>
                <button type="button" aria-label="Close" @click="$refs.edit.close()"><flux:icon.x-mark class="size-5"/></button>
            </header>
            <div class="dialog-content em-fields">
                @if ($lists->isNotEmpty())
                    <fieldset>
                        <legend class="mb-2 font-semibold">Add to lists</legend>
                        <div class="grid max-h-44 gap-2 overflow-y-auto p-1">
                            @foreach ($lists as $list)
                                <label class="em-check"><input type="checkbox" name="lists[]" value="{{ $list->id }}" @checked($entry->shortlists->contains($list->id))>{{ $list->name }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif
                <label>New list (optional)<input type="text" name="new_list" maxlength="60" placeholder="e.g. Service team"></label>
                <label>Private note<textarea name="note" rows="5" maxlength="3000" placeholder="Add a job-related note">{{ $entry->note }}</textarea></label>
                <p class="dialog-help">Only you can see this note. It stays with the candidate across all your lists.</p>
            </div>
            <footer>
                <button type="button" class="em-btn" @click="$refs.edit.close()">Cancel</button>
                <button class="em-btn primary">Save changes</button>
            </footer>
        </form>
    </dialog>
</article>

<x-employer.layout title="Saved employers">
    @include('candidate.employer-heading', [
        'title' => 'Saved employers',
        'subtitle' => 'Only you can see your shortlists and notes. Employers are never notified when you save them.',
    ])
    <section class="em-card em-fields match-lists">
        <div class="em-row justify-between">
            <h2>Private shortlists</h2>
            @can('jobs.saved.create')
                <form class="em-row" method="POST" action="{{ route('candidate.employers.lists.create') }}">
                    @csrf
                    <label><span class="sr-only">Shortlist name</span><input placeholder="Shortlist name" name="name" required maxlength="60"></label>
                    <button class="em-btn compact primary"><flux:icon.plus class="size-4"/> Create shortlist</button>
                </form>
            @endcan
        </div>
        <nav class="em-row" aria-label="Private shortlists">
            <a class="employer-list-link" href="{{ route('candidate.employers.saved') }}" @if (!$list && !request()->filled('company')) aria-current="page" @endif>All saved employers</a>
            @foreach ($lists as $item)
                <a class="employer-list-link" href="{{ route('candidate.employers.saved', ['list' => $item->id]) }}" @if ($list?->is($item)) aria-current="page" @endif>{{ $item->name }} ({{ $item->entries_count }})</a>
            @endforeach
        </nav>
        @if ($list)
            <div class="em-row justify-between">
                @can('jobs.saved.create')
                    <form class="em-row" method="POST" action="{{ route('candidate.employers.lists.rename', $list) }}">
                        @csrf @method('PATCH')
                        <label><span class="sr-only">Change shortlist name</span><input name="name" value="{{ $list->name }}" required maxlength="60"></label>
                        <button class="em-btn compact">Rename shortlist</button>
                    </form>
                @endcan
                @can('jobs.saved.delete')
                    <form method="POST" action="{{ route('candidate.employers.lists.delete', $list) }}" data-confirm="Delete this shortlist? Your saved employers and notes will be kept.">
                        @csrf @method('DELETE')
                        <button class="em-btn compact danger">Delete shortlist</button>
                    </form>
                @endcan
            </div>
        @endif
    </section>
    <div class="match-grid">
        @forelse ($entries as $entry)
            @php
                $company = $entry->employer;
                $editing = request()->filled('company') || (string) old('editing') === (string) $entry->employer_id;
            @endphp
            <article class="em-card match-card">
                @if ($company)
                    @include('candidate.employer-summary')
                @else
                    <h2>Employer no longer available</h2>
                @endif
                @if ($entry->shortlists->isNotEmpty())
                    <p>{{ $entry->shortlists->pluck('name')->join(' · ') }}</p>
                @endif
                @if (filled($entry->note))
                    <div class="match-highlight">
                        <div class="em-kicker">Private note</div>
                        <div class="whitespace-pre-wrap">{{ $entry->note }}</div>
                    </div>
                @endif
                @can('jobs.saved.create')
                    <details class="match-options" @if ($editing) open @endif>
                        <summary>Edit note and shortlists</summary>
                        <form class="em-fields" method="POST" action="{{ route('candidate.employers.update', $entry->employer_id) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="editing" value="{{ $entry->employer_id }}">
                            <label>Private note
                                <textarea name="note" rows="4" maxlength="2000" placeholder="What stood out? What would you ask in an interview?">{{ $editing && is_string(old('note')) ? old('note') : $entry->note }}</textarea>
                            </label>
                            @if ($lists->isNotEmpty())
                                <fieldset>
                                    <legend class="em-label">Shortlists</legend>
                                    <div class="match-checks">
                                        @foreach ($lists as $item)
                                            <label class="em-check"><input type="checkbox" name="lists[]" value="{{ $item->id }}" @checked($entry->shortlists->contains($item))> {{ $item->name }}</label>
                                        @endforeach
                                    </div>
                                </fieldset>
                            @endif
                            <label>New shortlist (optional)<input name="new_list" maxlength="60" placeholder="For example, Top choices"></label>
                            <button class="em-btn compact primary">Save changes</button>
                        </form>
                    </details>
                @endcan
                @if ($company)
                    @include('candidate.employer-actions', ['from' => 'shortlist'])
                @endif
                @can('jobs.saved.delete')
                    <form method="POST" action="{{ route('candidate.employers.remove', $entry->employer_id) }}" data-confirm="Remove this employer from all shortlists and delete your private note? Following and alerts will stay unchanged.">
                        @csrf @method('DELETE')
                        <button class="em-link text-sm">Remove saved employer</button>
                    </form>
                @endcan
            </article>
        @empty
            <div class="em-card em-fields">
                <h2>{{ $list ? 'This shortlist is empty' : 'No saved employers here' }}</h2>
                <p>Save a company from Employer matches or the directory, then choose “Edit note and shortlists” to organize it.</p>
                <a class="em-btn" href="{{ route('candidate.employers.index') }}">Find employers</a>
            </div>
        @endforelse
    </div>
    {{ $entries->links() }}
    @include('candidate.employer-delivery')
</x-employer.layout>

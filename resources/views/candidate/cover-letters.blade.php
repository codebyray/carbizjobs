@php
    $canEdit = auth()->user()->can('profile.own.update');
    $room = $letters->count() < \App\Models\CoverLetter::LIMIT;
@endphp
<x-employer.layout title="Cover letters">
    <div class="em-heading">
        <div>
            <h1>Cover letters</h1>
            <p>Write a letter for each role, reuse paragraphs and download a PDF.</p>
        </div>
        <div class="em-row">
            <a class="em-btn" href="{{ route('candidate.resumes.index') }}">My resumes</a>
            @if ($canEdit && $room)
                <a class="em-btn primary" href="{{ route('candidate.letters.create') }}"><flux:icon.plus class="size-4"/> New cover letter</a>
            @endif
        </div>
    </div>
    <div class="resume-layout">
        <section class="em-card resume-library version-list">
            <header class="portal-section-title">
                <h2><flux:icon.document-text class="size-5"/> Private drafts</h2>
                <span class="em-badge draft">{{ $letters->count() }} of {{ \App\Models\CoverLetter::LIMIT }}</span>
            </header>
            @unless ($room)<p class="p-5">Delete an unused draft to make room for another letter.</p>@endunless
            @forelse ($letters as $letter)
                @php($details = $letter->content)
                <article class="resume-item version-row">
                    <div class="em-main">
                        <h3>{{ $letter->label }}</h3>
                        <p>{{ implode(' · ', array_filter([$details['title'] ?? '', $details['company'] ?? ''])) ?: 'General letter' }}</p>
                        <small>Edited {{ $letter->updated_at->diffForHumans() }}</small>
                    </div>
                    @if ($canEdit)
                        <div class="resume-actions">
                            <a class="em-btn compact primary" href="{{ route('candidate.letters.edit', $letter) }}">Edit letter</a>
                            @if ($room)
                                <a class="em-btn compact" href="{{ route('candidate.letters.create', ['copy' => $letter->id]) }}">Make a copy</a>
                            @endif
                            <form method="POST" action="{{ route('candidate.letters.destroy', $letter) }}"
                                  data-confirm="Delete {{ $letter->label }} permanently? Submitted applications will keep the text you sent.">
                                @csrf
                                @method('DELETE')
                                <input type="hidden" name="revision" value="{{ $letter->revision }}">
                                <button class="em-btn compact danger"><flux:icon.trash class="size-4"/> Delete</button>
                            </form>
                        </div>
                    @else
                        <details><summary>Read letter</summary>
                            @foreach (['recipient', 'opening', 'body', 'closing', 'signoff', 'name'] as $field)
                                <p class="whitespace-pre-line">{{ $details[$field] ?? '' }}</p>
                            @endforeach
                        </details>
                    @endif
                </article>
            @empty
                <div class="em-empty">
                    <flux:icon.pencil-square class="size-8"/>
                    <h2>No cover letters yet</h2>
                    <p>Start with a template for your field or choose Write cover letter on a job listing.</p>
                    @can('jobs.view')<a class="em-link" href="{{ route('jobs.index') }}">Find a job →</a>@endcan
                </div>
            @endforelse
        </section>
        <aside class="em-card resume-privacy">
            @if ($canEdit && auth()->user()->can(['jobs.saved.view', 'jobs.view']))
                <h2><flux:icon.bookmark class="size-5"/> Start with a saved job</h2>
                <p>Choose Write cover letter on a saved listing to fill in the job title and public company name.</p>
                <a class="em-link block mb-6 mt-3" href="{{ route('candidate.saved') }}">Browse saved jobs →</a>
            @endif
            <h2><flux:icon.lock-closed class="size-5"/> Only you</h2>
            <p>Saving a draft keeps it private. In Quick Apply, choose a saved letter, review the text and edit it before submitting.</p>
            <p>Changing or deleting a draft leaves submitted applications unchanged.</p>
        </aside>
    </div>
</x-employer.layout>

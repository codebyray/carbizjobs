@php
    use App\Models\CandidateResume;
    use App\Models\ResumeDraft;
    $canCreate = $versions->count() < ResumeDraft::VERSIONS;
    $canEdit = auth()->user()->can('profile.own.update');
    $room = $resumes->count() < CandidateResume::LIMIT;
@endphp
<x-employer.layout title="My resumes">
    <div class="em-heading">
        <div>
            <h1>My resumes</h1>
            <p>Keep a version for each role and choose your default.</p>
        </div>
        @can('jobs.view')
            <a class="em-btn" href="{{ route('candidate.resumes.match') }}"><flux:icon.briefcase class="size-4"/> Match a job</a>
        @endcan
        @if ($canEdit)
            <a class="em-btn primary" href="{{ route('candidate.resumes.builder') }}"><flux:icon.pencil-square class="size-4"/> Resume builder</a>
        @endif
        @if ($canEdit && $room && $resumes->isNotEmpty())
            <a class="em-btn compact resume-jump" href="#resume-upload"><flux:icon.cloud-arrow-up class="size-4"/> Upload a resume</a>
        @endif
        <span class="resume-private"><flux:icon.lock-closed class="size-4"/> Only you</span>
    </div>
    <div class="resume-layout">
        <div>
            @if ($canEdit && $versions->isNotEmpty())
                <section class="em-card resume-library version-list" aria-labelledby="versions-title">
                    <header class="portal-section-title">
                        <h2 id="versions-title"><flux:icon.pencil-square class="size-5"/> Editable versions</h2>
                        <span class="em-badge draft">{{ $versions->count() }} of {{ ResumeDraft::VERSIONS }}</span>
                        @if ($canCreate)
                            <a class="em-btn compact primary" href="{{ route('candidate.resumes.builder', ['version' => 'new']) }}"><flux:icon.plus class="size-4"/> New version</a>
                        @endif
                    </header>
                    @foreach ($versions as $version)
                        @php($linked = $resumes->firstWhere('resume_draft_id', $version->id))
                        <article class="resume-item version-row">
                            <div class="em-main">
                                <div class="resume-title">
                                    <h3>{{ $version->versionName() }}</h3>
                                    @if ($linked?->is_default)
                                        <span class="em-badge active">Default PDF</span>
                                    @endif
                                </div>
                                <small>Edited {{ $version->updated_at->diffForHumans() }} ·
                                    @if (! $linked)
                                        Draft only
                                    @elseif ($linked->draft_revision === $version->revision)
                                        PDF in library
                                    @else
                                        PDF needs updating
                                    @endif
                                </small>
                            </div>
                            <div class="resume-actions">
                                <a class="em-btn compact primary" href="{{ route('candidate.resumes.builder', ['version' => $version->id]) }}">Edit version</a>
                                @can('jobs.view')
                                    <a class="em-btn compact" href="{{ route('candidate.resumes.match', ['resume' => 'version-'.$version->id]) }}">Match a job</a>
                                @endcan
                                @if ($canCreate)
                                    <form method="POST" action="{{ route('candidate.resumes.duplicate') }}">
                                        @csrf
                                        <input type="hidden" name="revision" value="{{ $version->revision }}">
                                        <button class="em-btn compact">Duplicate</button>
                                    </form>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </section>
            @endif
            <section class="em-card resume-library" aria-labelledby="library-title">
                <header class="portal-section-title">
                    <h2 id="library-title"><flux:icon.folder-open class="size-5"/> Saved resumes</h2>
                    <span class="em-badge draft">{{ $resumes->count() }} of {{ CandidateResume::LIMIT }}</span>
                </header>
                @forelse ($resumes as $resume)
                    @php($url = route('candidate.resumes.file', $resume))
                    <article class="resume-item" x-data="{ editing: @js($errors->any() && old('editing') === (string) $resume->id) }">
                        <div class="resume-info">
                            <span @class(['resume-format', 'pdf' => $resume->format === 'pdf'])>{{ strtoupper($resume->format) }}</span>
                            <div class="em-main">
                                <div class="resume-title">
                                    <h3>{{ $resume->label }}</h3>
                                    @if ($resume->is_default)
                                        <span class="em-badge active">Default</span>
                                    @endif
                                </div>
                                <p>{{ $resume->filename }}</p>
                                @if ($canEdit && $resume->resume_draft_id)
                                    <a class="em-link block" href="{{ route('candidate.resumes.builder', ['version' => $resume->resume_draft_id]) }}">Open in builder →</a>
                                @endif
                                <small>{{ Number::fileSize($resume->size) }} · Saved {{ $resume->uploaded_at->format('M j, Y') }}</small>
                            </div>
                        </div>
                        <div class="resume-actions">
                            @can('jobs.view')
                                <a class="em-btn compact" href="{{ route('candidate.resumes.match', ['resume' => 'file-'.$resume->id]) }}">Match a job</a>
                            @endcan
                            @include('candidate.document-actions', ['document' => $resume, 'dialogId' => 'resume-preview'])
                            @if ($canEdit)
                                @unless ($resume->is_default)
                                    <form method="POST" action="{{ route('candidate.resumes.default', $resume) }}"
                                          data-confirm="Use {{ $resume->label }} as your default resume?">
                                        @csrf
                                        @method('PATCH')
                                        <button class="em-btn compact"><flux:icon.star class="size-4"/> Make default</button>
                                    </form>
                                @endunless
                                <button type="button" class="em-btn compact" @click="editing = !editing" :aria-expanded="editing"
                                        aria-controls="edit-resume-{{ $resume->id }}">
                                    <flux:icon.pencil-square class="size-4"/> Edit
                                </button>
                                <form method="POST" action="{{ route('candidate.resumes.destroy', $resume) }}"
                                      data-confirm="Delete {{ $resume->label }} permanently?{{ $resume->is_default && $resumes->count() > 1 ? ' Your most recent remaining resume will become the default.' : '' }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="em-btn compact danger"><flux:icon.trash class="size-4"/> Delete</button>
                                </form>
                            @endif
                        </div>
                        @if ($canEdit)
                            <div id="edit-resume-{{ $resume->id }}" x-cloak x-show="editing">
                                @include('candidate.resume-form', ['current' => $resume])
                            </div>
                        @endif
                    </article>
                @empty
                    <div class="em-empty">
                        <flux:icon.document-plus class="size-9"/>
                        <h2>No resumes yet</h2>
                        <p>Your first upload or builder PDF becomes your default resume.</p>
                    </div>
                @endforelse
            </section>
        </div>
        <aside>
            @if ($canEdit && $room)
                <section id="resume-upload" class="em-card">
                    <header class="portal-section-title">
                        <h2><flux:icon.cloud-arrow-up class="size-5"/> Upload a resume</h2>
                    </header>
                    @include('candidate.resume-form', ['current' => null])
                </section>
            @elseif ($canEdit)
                <div class="em-card em-fields">
                    <h2>Library full</h2>
                    <p>Choose Edit to replace a file or delete a resume to free a spot.</p>
                </div>
            @endif
            <section class="em-card resume-privacy">
                <h2><flux:icon.shield-check class="size-5"/> Your privacy</h2>
                <p>Your library stays private. Quick Apply keeps the copy you sent. Replacing or deleting a resume ends access through general applications. Previously downloaded copies may remain.</p>
                <p>Use a PDF to preview your exact layout. DOCX previews show text only. Download older DOC files to view them.</p>
            </section>
        </aside>
    </div>
    @include('support.preview', ['previewId' => 'resume-preview', 'previewTitle' => 'Resume preview'])
</x-employer.layout>

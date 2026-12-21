@php
    use App\Models\CandidateResume;
    $canEdit = auth()->user()->can('profile.own.update');
    $room = $resumes->count() < CandidateResume::LIMIT;
@endphp
<x-employer.layout title="My resumes">
    <div class="em-heading">
        <div>
            <h1>My resumes</h1>
            <p>Keep a version for each role and choose your default.</p>
        </div>
        @if ($canEdit && $room && $resumes->isNotEmpty())
            <a class="em-btn compact primary resume-jump" href="#resume-upload"><flux:icon.cloud-arrow-up class="size-4"/> Upload a resume</a>
        @endif
        <span class="resume-private"><flux:icon.lock-closed class="size-4"/> Only you</span>
    </div>
    <div class="resume-layout">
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
                            <small>{{ Number::fileSize($resume->size) }} · Uploaded {{ $resume->uploaded_at->format('M j, Y') }}</small>
                        </div>
                    </div>
                    <div class="resume-actions">
                        @if ($resume->format !== 'doc')
                            <button type="button" class="em-btn compact primary" aria-haspopup="dialog" aria-controls="resume-preview"
                                    data-preview="{{ $url }}?preview=1" data-download="{{ $url }}" data-name="{{ $resume->filename }}"
                                    data-mime="{{ $resume->format === 'pdf' ? 'application/pdf' : 'text/plain' }}"
                                    data-size="{{ Number::fileSize($resume->size) }}">
                                <flux:icon.eye class="size-4"/> Preview
                            </button>
                        @endif
                        <a @class(['em-btn compact', 'primary' => $resume->format === 'doc']) href="{{ $url }}" download><flux:icon.arrow-down-tray class="size-4"/> Download</a>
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
                    <p>Your first upload becomes your default resume.</p>
                </div>
            @endforelse
        </section>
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
                <p>Resumes stay private, even if your profile is public. Uploading a resume won’t attach it to an application or send it to an employer.</p>
                <p>Use a PDF to preview your exact layout. DOCX previews show text only. Download older DOC files to view them.</p>
            </section>
        </aside>
    </div>
    @include('support.preview', ['previewId' => 'resume-preview', 'previewTitle' => 'Resume preview'])
</x-employer.layout>

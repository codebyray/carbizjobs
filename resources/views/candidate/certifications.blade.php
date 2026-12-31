@php
    use App\Models\CandidateCertification;
    $canEdit = auth()->user()->can('profile.own.update');
    $room = $certifications->count() < CandidateCertification::LIMIT;
    $soon = $certifications->filter(fn ($item) => ! $item->expired() && $item->expires_on?->lte(today()->addDays(30)))->count();
@endphp
<x-employer.layout title="Certifications">
    <div class="em-heading">
        <div>
            <h1>Certifications</h1>
            <p>Track renewals, keep your documents private and choose what to share.</p>
        </div>
        <div class="em-row">
            <a class="em-btn compact" href="{{ route('candidate.development.index') }}"><flux:icon.flag class="size-4"/> Career development</a>
            @can('jobs.view')
                <a class="em-btn compact" href="{{ route('candidate.skills-gap') }}"><flux:icon.arrow-trending-up class="size-4"/> Skills gap</a>
            @endcan
            <a class="em-btn compact" href="{{ route('candidate.profile.edit') }}"><flux:icon.identification class="size-4"/> Professional profile</a>
            @if ($canEdit && $room)
                <a class="em-btn primary compact resume-jump" href="#certification-add"><flux:icon.plus class="size-4"/> Add certification</a>
            @endif
        </div>
    </div>
    <div class="resume-layout certification-layout">
        <div class="min-w-0">
            <section class="em-card resume-library" aria-labelledby="cert-library">
                <header class="portal-section-title">
                    <h2 id="cert-library"><flux:icon.academic-cap class="size-5"/> My certifications</h2>
                    <span class="em-badge {{ $soon ? 'pending' : 'draft' }}">{{ $soon ? $soon.' expiring soon' : $certifications->count().' of '.CandidateCertification::LIMIT }}</span>
                </header>
                @forelse ($certifications as $item)
                    @php
                        $expired = $item->expired();
                        $due = ! $expired && $item->expires_on?->lte(today()->addDays(30));
                        $editing = $errors->any() && ! $errors->has('revision') && old('editing') === (string) $item->id
                            && old('revision') === (string) $item->revision;
                    @endphp
                    <article class="resume-item" x-data="{ editing: @js($editing) }">
                        <div class="resume-info">
                            <span class="resume-format"><flux:icon.academic-cap class="size-6"/></span>
                            <div class="em-main">
                                <div class="resume-title">
                                    <h3>{{ $item->label() }}</h3>
                                    <span class="em-badge {{ $expired ? 'rejected' : ($due ? 'pending' : 'active') }}">
                                        {{ $expired ? 'Expired' : ($due ? 'Expiring soon' : 'Current') }}
                                    </span>
                                </div>
                                <p>{{ CandidateCertification::KINDS[$item->kind] }}
                                    @if ($item->issued_on) · Issued {{ $item->issued_on->format('M j, Y') }} @endif
                                    · {{ $item->expires_on ? ($expired ? 'Expired ' : 'Expires ').$item->expires_on->format('M j, Y') : 'No expiration set' }}
                                </p>
                                @if ($expired)
                                    <small>Hidden from profiles and matching. Update your dates after renewal.</small>
                                @else
                                    <small>{{ CandidateCertification::VISIBILITY[$item->visibility] }} · Job matching {{ $item->use_for_matching ? 'on' : 'off' }}</small>
                                @endif
                                @if ($item->path)
                                    <p class="mt-2 text-sm"><flux:icon.lock-closed class="inline size-4"/> {{ $item->filename }}</p>
                                @endif
                            </div>
                        </div>
                        <div class="resume-actions">
                            @if ($item->path)
                                @php($url = route('candidate.certifications.file', $item))
                                <button type="button" class="em-btn compact" aria-haspopup="dialog" aria-controls="certificate-preview"
                                    data-preview="{{ $url }}?preview=1" data-download="{{ $url }}" data-name="{{ $item->filename }}"
                                    data-mime="{{ $item->mime }}" data-size="{{ Number::fileSize($item->size) }}">
                                    <flux:icon.eye class="size-4"/> Preview
                                </button>
                                <a class="em-btn compact" href="{{ $url }}" download><flux:icon.arrow-down-tray class="size-4"/> Download</a>
                            @endif
                            @if ($canEdit)
                                <button type="button" class="em-btn compact primary" @click="editing = !editing"
                                    :aria-expanded="editing" aria-controls="edit-certification-{{ $item->id }}">
                                    <flux:icon.pencil-square class="size-4"/> {{ $expired || $due ? 'Edit or renew' : 'Edit' }}
                                </button>
                                <form method="POST" action="{{ route('candidate.certifications.destroy', $item) }}"
                                    data-confirm="Permanently delete {{ $item->label() }} and its private document?">
                                    @csrf @method('DELETE')
                                    <input type="hidden" name="revision" value="{{ $item->revision }}">
                                    <button class="em-btn compact danger"><flux:icon.trash class="size-4"/> Delete</button>
                                </form>
                            @endif
                        </div>
                        @if ($canEdit)
                            <div x-cloak x-show="editing" id="edit-certification-{{ $item->id }}">
                                @include('candidate.certification-form', ['current' => $item, 'retry' => $editing])
                            </div>
                        @endif
                    </article>
                @empty
                    <div class="em-empty">
                        <flux:icon.academic-cap class="size-9"/>
                        <h2>No certifications yet</h2>
                        <p>Add your ASE codes or manufacturer credentials. You can add proof later.</p>
                    </div>
                @endforelse
            </section>
            <section class="em-card resume-privacy">
                <h2><flux:icon.bell class="size-5"/> Renewal reminders</h2>
                <p>Add an expiration date for reminders 30 days, 7 days and 1 day before it expires. Choose email or inbox in <a class="em-link" href="{{ route('notifications.preferences') }}">notification preferences</a>.</p>
                <p>Certifications stay current through the expiration date. Renew by editing the same entry. Check the visibility and document before saving.</p>
            </section>
        </div>
        <aside>
            @if ($canEdit && $room)
                <section id="certification-add" class="em-card scroll-mt-24">
                    <header class="portal-section-title"><h2><flux:icon.plus class="size-5"/> Add certification</h2></header>
                    @include('candidate.certification-form', ['current' => null, 'retry' => $errors->any() && ! old('editing')])
                </section>
            @elseif ($canEdit)
                <p class="em-card em-fields">Your library is full. Edit or remove a certification to make room.</p>
            @endif
            <section class="em-card resume-privacy">
                <h2><flux:icon.lock-closed class="size-5"/> What others can see</h2>
                <p>Only the certification name can appear on a shared profile. Documents and dates stay private. Certifications are self-reported.</p>
                <p>Profile visibility still applies. Any text you typed separately on your professional profile stays there until you edit it.</p>
            </section>
        </aside>
    </div>
    @include('support.preview', ['previewId' => 'certificate-preview', 'previewTitle' => 'Private certification document'])
</x-employer.layout>

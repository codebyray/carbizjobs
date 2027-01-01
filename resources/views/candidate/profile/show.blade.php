@php
    $inviteTargets = \App\Models\JobInvitation::targets(auth()->user(), $preview ? [] : [$profile->id]);
    use App\Models\CandidateProfile;
    $photo = $profile->photo ? ($preview ? route('candidate.profile.photo') : route('candidates.photo', $profile->handle)) : null;
    $history = collect($profile->experience)->filter(fn ($job) => $job['visible'] ?? false);
    $contactOptions = $preview ? [] : \App\Support\ContactOptions::forProfiles(auth()->user(), [$profile->id]);
    $public = ! $preview && $profile->visibility === 'public';
@endphp
<x-board.layout>
    <x-slot:head>
        <x-board.meta :title="$profile->display_name.' · '.($profile->headline ?: 'Professional profile')"
            :description="Str::limit($profile->intro ?: 'Automotive professional', 155)"
            :canonical="$profile->url()" :indexable="!$preview && $profile->canIndex()" :image="$public ? $photo : null"/>
    </x-slot:head>
    <main class="company-directory">
        @if ($audience)
            @include('candidate.profile.preview-bar')
        @elseif ($preview)
            <div class="board-wrap flex flex-wrap items-center justify-between gap-3 py-4">
                <strong>Profile preview · {{ CandidateProfile::VISIBILITY[$profile->visibility] }}</strong>
                <a class="board-button" href="{{ route('candidate.profile.edit') }}">Back to editor</a>
            </div>
        @endif
        <section class="board-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
            <div class="board-wrap flex flex-wrap items-center gap-6">
                @if ($photo)
                    <img class="size-28 rounded-full border-4 border-white object-cover" alt="" src="{{ $photo }}">
                @else
                    <span class="grid size-24 place-items-center rounded-full bg-blue-600 text-3xl font-bold text-white">{{ $profile->initials() }}</span>
                @endif
                <div class="min-w-0 flex-1 basis-64 wrap-anywhere">
                    <div class="mb-2 font-semibold text-sky-200">{{ '@'.$profile->handle }}</div>
                    <h1>{{ $profile->display_name }}</h1>
                    <div class="mt-2 text-xl">{{ $profile->headline }}</div>
                    @if ($profile->location())
                        <div class="mt-2 flex items-center gap-2 text-slate-200"><flux:icon.map-pin class="size-4"/>{{ $profile->location() }}</div>
                    @endif
                </div>
                @unless ($preview)
                    <div class="flex flex-wrap gap-3">
                        <x-employer.invite-button :profile="$profile" :targets="$inviteTargets" public/>
                        @include('contacts.trigger')
                        <x-board.save-candidate :profile="$profile"/>
                        @if ($public)
                            <a href="{{ $profile->url() }}" data-copy-profile data-candidate class="board-button"><flux:icon.link class="size-4"/> Copy profile link</a>
                        @endif
                        <x-profile-report-button :profile="$profile"/>
                    </div>
                @endunless
            </div>
        </section>
        <div class="board-wrap company-results grid items-start gap-6 wrap-anywhere lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
            <article class="grid gap-5">
                <section class="rounded-2xl border border-slate-200 bg-white p-6 md:p-8">
                    <h2 class="text-2xl font-bold">About me</h2>
                    <p class="mt-3 leading-7 whitespace-pre-line text-slate-600">{{ $profile->intro ?: 'Add an introduction before sharing this profile.' }}</p>
                    @foreach (['skills', 'specialties'] as $field)
                        @if ($profile->tags($field))
                            <h2 class="mt-6 text-lg font-bold">{{ CandidateProfile::SECTIONS[$field] }}</h2>
                            <div class="mt-3 flex flex-wrap gap-2">
                                @foreach ($profile->tags($field) as $tag)
                                    <span class="rounded-lg bg-sky-50 px-3 py-1 text-sm font-semibold text-sky-800">{{ $tag }}</span>
                                @endforeach
                            </div>
                        @endif
                    @endforeach
                </section>
                @if ($profile->career_stage)
                    @include('candidate.profile.early-career')
                @endif
                @if ($endorsements->isNotEmpty())
                    <section id="endorsements" class="grid min-w-0 gap-4 rounded-2xl border border-slate-200 bg-white p-5 md:p-8">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <h2 class="text-2xl font-bold">Skill endorsements</h2>
                            @if ($preview && !$audience)
                                <a class="board-button" href="{{ route('candidate.endorsements.index') }}">Manage endorsements</a>
                            @endif
                        </div>
                        <p class="text-sm text-slate-600">Employers describe skills they’ve seen firsthand. These endorsements do not verify employment or certification.</p>
                        @foreach ($endorsements as $skill => $group)
                            <div class="grid gap-2 border-t border-slate-200 pt-4">
                                <h3 class="flex items-center gap-2 font-bold"><flux:icon.hand-thumb-up class="size-5 shrink-0 text-sky-700"/> {{ $skill }}
                                    <span class="rounded-full bg-sky-50 px-2 text-sm text-sky-800">{{ $group->count() }}</span>
                                </h3>
                                @foreach ($group as $row)
                                    <p class="text-sm text-slate-600"><strong>{{ $row->contact->company->name }}</strong> · {{ \App\Models\SkillEndorsement::BASES[$row->basis] }} · {{ $row->responded_at->format('M Y') }}
                                        @if ($preview && !$audience) · {{ \App\Models\SkillEndorsement::AUDIENCES[$row->visibility] }} @endif
                                    </p>
                                @endforeach
                            </div>
                        @endforeach
                    </section>
                @endif
                @if ($projects->isNotEmpty())
                    <section id="portfolio" class="grid min-w-0 gap-4 rounded-2xl border border-slate-200 bg-white p-5 md:p-8">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <h2 class="text-2xl font-bold">Project portfolio</h2>
                            @if ($preview && !$audience)
                                <a class="board-button" href="{{ route('candidate.portfolio.index') }}">Manage projects</a>
                            @endif
                        </div>
                        @foreach ($projects as $project)
                            <article id="portfolio-project-{{ $project->id }}" class="min-w-0 scroll-mt-28 border-t border-slate-200 pt-5">
                                @include('candidate.portfolio.project', ['owner' => $preview])
                            </article>
                        @endforeach
                    </section>
                @endif
                @if ($history->isNotEmpty())
                    <section class="rounded-2xl border border-slate-200 bg-white p-6 md:p-8">
                        <h2 class="text-2xl font-bold">Experience</h2>
                        @foreach ($history as $job)
                            <div class="mt-5 border-t border-slate-200 pt-5">
                                <h3 class="text-lg font-bold">{{ $job['title'] }}</h3>
                                @if ($job['show_company'] ?? false)<p class="font-semibold text-sky-700">{{ $job['company'] ?? '' }}</p>@endif
                                <p class="text-sm text-slate-500">{{ $job['period'] ?? '' }}</p>
                                <p class="mt-2 leading-7 whitespace-pre-line text-slate-600">{{ $job['description'] ?? '' }}</p>
                            </div>
                        @endforeach
                    </section>
                @endif
                @foreach (['project','interests'] as $field)
                    @if ($profile->$field)
                        <section class="rounded-2xl border border-slate-200 bg-white p-6 md:p-8">
                            <h2 class="text-xl font-bold">{{ CandidateProfile::SECTIONS[$field] }}</h2>
                            <p class="mt-3 leading-7 whitespace-pre-line text-slate-600">{{ $profile->$field }}</p>
                        </section>
                    @endif
                @endforeach
            </article>
            <aside class="grid min-w-0 gap-5">
                @if ($profile->availability || $profile->workplace || $profile->target_roles || $profile->dream_job || $profile->website)
                    <section class="grid gap-4 rounded-2xl border border-slate-200 bg-white p-6">
                        <h2 class="text-xl font-bold">Career goals</h2>
                        @if ($profile->availability)<strong class="text-emerald-700">{{ CandidateProfile::AVAILABILITY[$profile->availability] }}</strong>@endif
                        @if ($profile->workplace)<p>Work preference · {{ CandidateProfile::WORKPLACES[$profile->workplace] }}</p>@endif
                        @foreach (['target_roles','dream_job'] as $field)
                            @if ($profile->$field)
                                <div><h3 class="mb-1 font-semibold">{{ CandidateProfile::SECTIONS[$field] }}</h3><p class="text-slate-600">{{ $profile->$field }}</p></div>
                            @endif
                        @endforeach
                        @if ($profile->website)<a class="board-button" href="{{ $profile->website }}" rel="ugc nofollow noreferrer">Visit website <flux:icon.arrow-up-right class="size-4"/></a>@endif
                    </section>
                @endif
                @if ($certifications->isNotEmpty())
                    <section class="rounded-2xl border border-slate-200 bg-white p-6">
                        <h2 class="text-lg font-bold">Certifications</h2>
                        @if ($certifications->contains('document_reviewed', true))
                            <p class="mt-1 text-sm text-slate-600">Car Business Jobs staff compared marked entries with a submitted document. We do not check directly with ASE.</p>
                        @endif
                        <ul class="mt-3 divide-y divide-slate-100">
                            @foreach ($certifications as $certificate)
                                <li class="flex gap-2 py-2 wrap-anywhere">
                                    <flux:icon.academic-cap class="mt-0.5 size-5 shrink-0 text-blue-700"/>
                                    <span>
                                        @if ($certificate->document_reviewed)
                                            <x-credential-badge :label="$certificate->shared_label"/>
                                        @else
                                            {{ $certificate->shared_label }} <small class="text-slate-500">· Self-reported</small>
                                        @endif
                                        @if ($preview && !$audience && $certificate->visibility === 'employers')
                                            <small class="block text-slate-500">Approved employers only</small>
                                        @endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
                @foreach (['credentials','training'] as $field)
                    @if ($profile->$field)
                        <section class="rounded-2xl border border-slate-200 bg-white p-6">
                            <h2 class="mb-2 text-lg font-bold">{{ CandidateProfile::SECTIONS[$field] }}</h2>
                            <p class="whitespace-pre-line text-slate-600">{{ $profile->$field }}</p>
                        </section>
                    @endif
                @endforeach
                @if (!$preview && \App\Models\PlatformSetting::option('candidate_directory'))
                    <a class="font-semibold text-blue-700" href="{{ route('candidates.index') }}">Browse candidates →</a>
                @endif
            </aside>
        </div>
    </main>
    @if (!$preview && auth()->id() !== $profile->user_id)
        <x-profile-report-dialog/>
    @endif
    @include('contacts.composer')
</x-board.layout>

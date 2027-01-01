@php
    use App\Models\CandidateProfile;
    use App\Models\PlatformSetting;
    $canEdit = auth()->user()->can('profile.own.update');
    $canUnlink = auth()->user()->can(['applications.own.view', 'applications.own.withdraw']);
    $held = $profile?->moderation?->hidden_at;
    $public = $shared && $profile->visibility === 'public';
    $audience = fn ($record) => $record->visibility === 'employers' || $profile?->visibility === 'employers' ? 'Approved employers' : ($public ? 'Public' : 'Profile audience');
@endphp
<x-employer.layout title="Privacy center">
    <div class="em-heading">
        <div>
            <h1>Privacy center</h1>
            <p>Choose who can find you and review the access you’ve shared.</p>
        </div>
        <a class="em-btn" href="{{ route('candidate.profile.edit') }}"><flux:icon.user class="size-4"/> {{ $profile ? 'Edit profile' : 'Create profile' }}</a>
    </div>
    @if ($profile)
        <div class="grid items-start gap-5 lg:grid-cols-2">
            <section class="em-card em-fields min-w-0">
                <div class="em-row justify-between">
                    <h2><flux:icon.lock-closed/> Profile visibility</h2>
                    <span class="em-badge {{ $held ? 'pending' : 'draft' }}">{{ $held ? 'On hold' : CandidateProfile::VISIBILITY[$profile->visibility] }}</span>
                </div>
                @if ($held)
                    <p>Your profile is temporarily hidden. <a class="em-link" href="{{ route('candidate.profile.edit') }}">Review corrections →</a></p>
                @endif
                @if ($canEdit)
                    @include('candidate.profile.visibility')
                @else
                    <p>You have read-only access to your profile settings.</p>
                @endif
            </section>
            <section class="em-card em-fields min-w-0">
                <h2><flux:icon.eye/> What others see</h2>
                <p>Preview your saved profile as each audience. Unsaved changes won’t appear.</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach (['visitor' => 'Public visitor', 'employer' => 'Approved employer'] as $key => $role)
                        <div class="grid gap-3 rounded-xl bg-[var(--soft)] p-4">
                            <strong>{{ $role }}</strong>
                            <small>{{ ($key === 'visitor' ? $public : $shared) ? 'Profile visible' : 'Profile hidden' }}</small>
                            <a class="em-btn compact primary" href="{{ route('candidate.profile.preview', ['audience' => $key]) }}">View as {{ $key }}</a>
                        </div>
                    @endforeach
                </div>
                <dl class="grid gap-3 border-t border-[var(--line)] pt-4 text-sm">
                    @foreach ([
                        'Directory listing' => !PlatformSetting::option('candidate_directory') ? 'Paused' : ($shared && $profile->discoverable ? 'Listed' : 'Unlisted'),
                        'Employer contact requests' => $shared && $profile->accepts_contact ? 'Allowed' : 'Off',
                        'Search engine indexing' => $public && $profile->indexable ? (config('app.public_indexing') ? 'Allowed' : 'Paused') : 'Off',
                    ] as $label => $value)
                        <div class="flex items-center justify-between gap-3"><dt>{{ $label }}</dt><dd class="font-bold">{{ $value }}</dd></div>
                    @endforeach
                </dl>
                <a class="em-link" href="{{ route('candidate.profile.edit') }}#work-history">Choose which jobs and company names to show →</a>
                <small>References stay private to the employers you choose. They never appear in profile previews.</small>
            </section>
        </div>
    @else
        <section class="em-card em-fields">
            <h2><flux:icon.lock-closed/> No profile shared</h2>
            <p>A new profile starts private. Save a draft to preview it and choose your audience.</p>
        </section>
    @endif

    <div class="em-heading">
        <div>
            <h2>Manage sharing</h2>
            <p>Select one or more permissions on this page, then review your choices before revoking access.</p>
        </div>
    </div>
    <form method="POST" class="grid min-w-0 gap-5" action="{{ route('candidate.privacy.revoke') }}" x-data="{ selected: [] }"
        data-privacy data-confirm="Revoke the selected permissions now? Making a project private removes it from every application. Removing a single link leaves other sharing unchanged. Saved copies may remain with recipients.">
        @csrf @method('DELETE')
        <section class="em-card em-fields min-w-0">
            <div class="em-row justify-between">
                <h2><flux:icon.photo/> Portfolio projects</h2>
                <a class="em-link" href="{{ route('candidate.portfolio.index') }}">Manage portfolio →</a>
            </div>
            <p>Making a project private hides it from your profile and removes all its Quick Apply links.</p>
            <div>
                @forelse ($projects as $project)
                    <x-privacy-grant :title="$project->title" :description="'Audience · '.$audience($project)"
                        :paused="!$shared || $project->held" :access="!$shared || $project->held ? 'Paused' : 'Visible'"
                        :allowed="$canEdit" :value="'project:'.$project->id.':'.$project->revision"
                        :summary="'Make private and remove all application links · '.$project->title"/>
                @empty
                    <small>No portfolio projects shared.</small>
                @endforelse
            </div>
        </section>
        @if ($applications)
            <section id="applications" class="em-card em-fields min-w-0 scroll-mt-28">
                <div class="em-row justify-between">
                    <h2><flux:icon.briefcase/> Quick Apply links</h2>
                    <a class="em-link" href="{{ route('candidate.submissions.index') }}">View applications →</a>
                </div>
                <p>Remove a work sample from one application. Your application, resume and profile audience stay unchanged.</p>
                <div>
                    @forelse ($applications as $entry)
                        @foreach ($entry->portfolioProjects as $link)
                            @php $sample = $projects[$link->id]; @endphp
                            <x-privacy-grant :title="$sample->title" :description="$entry->job_title.' · '.$entry->company_name.' · '.$entry->created_at->format('M j, Y')"
                                :paused="!$shared || $sample->held" :access="!$shared || $sample->held ? 'Paused' : 'Linked'"
                                :allowed="$canUnlink" :value="'application:'.$entry->id.':'.$link->id"
                                :summary="'Unlink '.$sample->title.' · '.$entry->company_name.' · '.$entry->job_title"/>
                        @endforeach
                    @empty
                        <small>No linked work samples.</small>
                    @endforelse
                </div>
                {{ $applications->links() }}
            </section>
        @endif
        <section id="references" class="em-card em-fields min-w-0 scroll-mt-28">
            <div class="em-row justify-between">
                <h2><flux:icon.users/> Professional references</h2>
                <a class="em-link" href="{{ route('candidate.references.index') }}">Manage references →</a>
            </div>
            <p>Revoke a specific employer’s access. Your reference stays in your account.</p>
            <div>
                @forelse ($grants as $grant)
                    @php
                        $name = $grant->reference->statement['name'] ?? 'Professional reference';
                        $company = $grant->contact->company?->name ?? 'Former company';
                    @endphp
                    <x-privacy-grant :title="$name" :description="$company.' · Expires '.$grant->expires_at->format('M j, Y')"
                        :access="$grant->connected ? 'Active' : 'Paused'" :paused="!$grant->connected" :allowed="$canEdit"
                        :value="'reference:'.$grant->id" :summary="'Revoke reference access · '.$name.' · '.$company"/>
                @empty
                    <small>No current reference shares.</small>
                @endforelse
            </div>
            {{ $grants->links() }}
        </section>
        <div class="grid gap-5 lg:grid-cols-2">
            <section class="em-card em-fields min-w-0 content-start">
                <h2><flux:icon.academic-cap/> Certifications</h2>
                <a class="em-link" href="{{ route('candidate.certifications.index') }}">Manage certifications →</a>
                <div>
                    @forelse ($certificates as $cert)
                        <x-privacy-grant :title="$cert->shared_label" :description="$audience($cert)"
                            :access="$cert->expired() ? 'Expired' : ($shared ? 'Visible' : 'Paused')" :paused="!$shared || $cert->expired()"
                            :allowed="$canEdit" :value="'certificate:'.$cert->id.':'.$cert->revision"
                            :summary="'Hide certification and badge · '.$cert->shared_label"/>
                    @empty
                        <small>No certifications shared.</small>
                    @endforelse
                </div>
            </section>
            <section id="endorsements" class="em-card em-fields min-w-0 content-start scroll-mt-28">
                <h2><flux:icon.hand-thumb-up/> Skill endorsements</h2>
                <a class="em-link" href="{{ route('candidate.endorsements.index') }}">Manage endorsements →</a>
                <div>
                    @forelse ($endorsements ?? [] as $record)
                        @php
                            $skill = $skills[$record->skill_key] ?? 'Skill endorsement';
                            $company = $record->contact->company?->name ?? 'Former company';
                        @endphp
                        <x-privacy-grant :title="$skill" :description="$company.' · '.$audience($record)"
                            :access="$shared && $record->connected ? 'Visible' : 'Paused'" :paused="!$shared || !$record->connected" :allowed="$canEdit"
                            :value="'endorsement:'.$record->id.':'.$record->visibility" :summary="'Hide endorsement · '.$skill.' · '.$company"/>
                    @empty
                        <small>No endorsements shared.</small>
                    @endforelse
                </div>
                {{ $endorsements?->links() }}
            </section>
        </div>
        <div class="em-card em-row sticky bottom-3 z-10 justify-between p-4 shadow-lg" x-show="selected.length" x-cloak>
            <strong role="status" x-text="selected.length + ' selected'"></strong>
            <div class="em-row">
                <button type="button" class="em-link" @click="selected = []">Clear</button>
                <button class="em-btn danger" :disabled="!selected.length"><flux:icon.lock-closed class="size-4"/> Revoke selected</button>
            </div>
        </div>
    </form>
</x-employer.layout>

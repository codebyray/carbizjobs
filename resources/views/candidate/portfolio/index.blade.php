@php
    use App\Models\CandidateProfile;
    use App\Models\PortfolioProject;
    $profileHeld = $profile?->moderation?->hidden_at;
@endphp
<x-employer.layout title="Project portfolio">
    <div class="em-heading">
        <div>
            <h1>Project portfolio</h1>
            <p>Show how you solved a problem, what you used and how the job turned out.</p>
        </div>
        <div class="em-row">
            <a class="em-btn" href="{{ route('candidate.portfolio.analytics') }}"><flux:icon.chart-bar class="size-4"/> Portfolio insights</a>
            @if ($profile)
                <a class="em-btn" href="{{ route('candidate.profile.preview') }}#portfolio"><flux:icon.eye class="size-4"/> Preview profile</a>
            @endif
            @can('profile.own.update')
                @if ($projects->count() < PortfolioProject::LIMIT)
                    <a class="em-btn primary" href="{{ route('candidate.portfolio.create') }}"><flux:icon.plus class="size-4"/> Add project</a>
                @endif
            @endcan
        </div>
    </div>

    <section class="em-card portfolio-privacy">
        <flux:icon.lock-closed class="size-5 shrink-0"/>
        <div class="min-w-0 flex-1">
            <strong>{{ $profile ? 'Profile · '.CandidateProfile::VISIBILITY[$profile->visibility] : 'Your projects are private' }}</strong>
            <p class="mt-1 text-sm">
                @if ($profileHeld)
                    Your profile is on hold. Employers and visitors can’t view your projects. Check Profile settings for instructions.
                @elseif (!$profile)
                    You can start now. Create a professional profile when you’re ready to share your work.
                @elseif ($profile->visibility === 'private')
                    Only you can see these projects. Share your profile and choose a project audience to use work samples in Quick Apply.
                @else
                    New projects start private. You can link shared projects in Quick Apply. Edits appear on linked applications. Making a project or your profile private permanently removes the affected application links.
                @endif
            </p>
        </div>
        <a class="em-link" href="{{ route('candidate.profile.edit') }}">{{ $profile ? 'Profile settings' : 'Create profile' }} →</a>
    </section>

    <div class="em-heading">
        <h2>My projects</h2>
        <span class="em-badge">{{ $projects->count() }} of {{ PortfolioProject::LIMIT }}</span>
    </div>
    @forelse ($projects as $project)
        <article id="project-{{ $project->id }}" class="em-card scroll-mt-28 overflow-hidden">
            <div class="p-5 sm:p-6">
                @include('candidate.portfolio.project', ['owner' => true])
                <x-content-correction :item="$project"/>
            </div>
            @if (auth()->user()->can('profile.own.update') || auth()->user()->can(['use-interviews', 'applications.own.update']))
                <div class="portfolio-actions">
                    @if ($profile && auth()->user()->can('profile.own.update'))
                        <form method="POST" action="{{ route('candidate.portfolio.visibility', $project) }}"
                            x-data="{ audience: @js($project->visibility) }"
                            data-confirm="Update who can see this project and its photos?"
                            :data-confirm="{
                                private: 'Hide this project and its photos and remove all its Quick Apply links. You will still see it in your portfolio.',
                                employers: 'Choose approved employers with profile access. Any moderation holds will still apply.',
                                profile: 'Share with everyone who can view your profile, including visitors if your profile is public. Any moderation holds will still apply.'
                            }[audience]">
                            @csrf @method('PATCH')
                            <input type="hidden" name="revision" value="{{ $project->revision }}">
                            <label>Project audience
                                <select name="visibility" x-model="audience" aria-label="Audience for {{ $project->title }}">
                                    @foreach (PortfolioProject::AUDIENCES as $value => $label)
                                        <option value="{{ $value }}" @selected($project->visibility === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <button class="em-btn primary" :disabled="audience === @js($project->visibility)">Update visibility</button>
                        </form>
                    @endif
                    <div class="em-row">
                        @if (auth()->user()->can(['use-interviews', 'applications.own.update']))
                            <a class="em-btn compact" href="{{ route('interviews.answers.create', ['project' => $project->id]) }}">Add accomplishment</a>
                        @endif
                        @can('profile.own.update')
                            <a class="em-btn" href="{{ route('candidate.portfolio.edit', $project) }}"><flux:icon.pencil-square class="size-4"/> Edit</a>
                            <form method="POST" action="{{ route('candidate.portfolio.destroy', $project) }}"
                                data-confirm="Permanently delete “{{ $project->title }}” and its photos?">
                                @csrf @method('DELETE')
                                <input type="hidden" name="revision" value="{{ $project->revision }}">
                                <button class="em-btn danger"><flux:icon.trash class="size-4"/> Delete project</button>
                            </form>
                        @endcan
                    </div>
                </div>
            @endif
        </article>
    @empty
        <section class="em-card em-empty">
            <flux:icon.photo class="size-8"/>
            <h2>Show your first project</h2>
            <p>Try a brake repair, a paint restoration or a class assignment. Photos are optional.</p>
            @can('profile.own.update')
                <a class="em-btn primary" href="{{ route('candidate.portfolio.create') }}">Create my first project <flux:icon.arrow-right class="size-4"/></a>
            @endcan
        </section>
    @endforelse
</x-employer.layout>

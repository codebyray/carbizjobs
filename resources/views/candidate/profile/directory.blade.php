@php
    $inviteTargets = \App\Models\JobInvitation::targets(auth()->user(), $profiles->pluck('id')->all());
    use App\Models\CandidateProfile;
    $contactOptions = \App\Support\ContactOptions::forProfiles(auth()->user(), $profiles->pluck('id')->all());
@endphp
<x-board.layout>
    <x-slot:head>
        <x-board.meta title="Automotive candidates" description="Search professionals who have chosen to share their skills and career goals."
            :canonical="route('candidates.index')" :indexable="false"/>
    </x-slot:head>
    <main class="company-directory">
        <section class="board-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
            <div class="board-wrap">
                <h1>Find automotive talent</h1>
                <p>Explore candidates by skills, location and the work they want to do next.</p>
                <form method="GET" action="{{ route('candidates.index') }}" role="search" id="candidate-search" class="company-search">
                    <label>
                        <flux:icon.magnifying-glass class="size-5"/>
                        <input type="search" aria-label="Name, skill or role" placeholder="Name, skill or role" name="q" maxlength="100" value="{{ $filters['search'] }}">
                    </label>
                    <label>
                        <flux:icon.map-pin class="size-5"/>
                        <input type="search" aria-label="City" placeholder="City" name="city" maxlength="80" value="{{ $filters['city'] }}">
                    </label>
                    <label>
                        <select name="state" aria-label="State">
                            <option value="">All states</option>
                            @foreach ($states as $code => $name)
                                <option value="{{ $code }}" @selected($filters['state'] === $code)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        <select name="availability" aria-label="Availability">
                            <option value="">Any availability</option>
                            @foreach (CandidateProfile::AVAILABILITY as $key => $text)
                                <option value="{{ $key }}" @selected($filters['availability'] === $key)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="board-button">Search</button>
                </form>
            </div>
        </section>
        <section class="board-wrap company-results">
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-2xl font-bold">{{ number_format($profiles->total()) }} {{ Str::plural('candidate', $profiles->total()) }}</h2>
                <div class="flex flex-wrap items-center gap-3">
                    @if (array_filter($filters))<a class="font-semibold text-blue-700" href="{{ route('candidates.index') }}">Clear filters</a>@endif
                    @if ($approved)
                        <label class="flex items-center gap-2 text-sm font-semibold">
                            <input type="checkbox" form="candidate-search" name="reviewed" value="1"
                                @checked($filters['reviewed']) onchange="this.form.requestSubmit()"> Has a reviewed ASE document
                        </label>
                    @endif
                    <select name="workplace" form="candidate-search" aria-label="Work preference" onchange="this.form.requestSubmit()">
                        <option value="">Any work preference</option>
                        @foreach (CandidateProfile::WORKPLACES as $key => $text)
                            <option value="{{ $key }}" @selected($filters['workplace'] === $key)>{{ $text }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="company-grid">
                @forelse ($profiles as $profile)
                    <article class="flex min-w-0 flex-col gap-4 rounded-2xl border border-slate-200 bg-white p-5 wrap-anywhere">
                        <header class="flex items-center gap-3">
                            @if ($profile->photo)
                                <img src="{{ route('candidates.photo', $profile->handle) }}" loading="lazy" class="size-14 rounded-full" alt="">
                            @else
                                <span class="grid size-14 shrink-0 place-items-center rounded-full bg-sky-50 font-bold text-blue-700">{{ $profile->initials() }}</span>
                            @endif
                            <div>
                                <h3 class="text-lg font-bold"><a href="{{ $profile->url() }}">{{ $profile->display_name }}</a></h3>
                                <p class="text-sm text-slate-600">{{ $profile->location() }}</p>
                            </div>
                        </header>
                        <p class="font-semibold">{{ $profile->headline }}</p>
                        <x-early-career-summary :profile="$profile"/>
                        <x-credential-badges :certificates="$profile->certifications"/>
                        <div class="flex flex-wrap gap-2">
                            @foreach (array_slice(array_unique([...$profile->tags('practical_skills'), ...$profile->tags('skills')]), 0, 4) as $skill)
                                <span class="rounded-md bg-sky-50 px-2 py-1 text-sm text-sky-800">{{ Str::limit($skill,40) }}</span>
                            @endforeach
                        </div>
                        <footer class="mt-auto flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 pt-4 text-sm font-semibold">
                            <span class="text-emerald-700">{{ CandidateProfile::AVAILABILITY[$profile->availability] ?? '' }}</span>
                            <div class="flex flex-wrap items-center gap-3">
                                <x-employer.invite-button :profile="$profile" :targets="$inviteTargets" public/>
                        @include('contacts.trigger')
                                <x-board.save-candidate :profile="$profile" compact/>
                                <a class="text-blue-700" href="{{ $profile->url() }}">View profile →</a>
                            </div>
                        </footer>
                    </article>
                @empty
                    <div class="col-span-full rounded-2xl border border-slate-200 bg-white p-10 text-center">
                        <h3 class="mb-2 text-xl font-bold">{{ array_filter($filters) ? 'No matching candidates' : 'No candidates listed yet' }}</h3>
                        <p class="text-slate-600">{{ array_filter($filters) ? 'Try a broader role or location.' : 'Profiles appear here when candidates choose to be found.' }}</p>
                        @can('candidate-portal')
                            <a class="board-button mt-5" href="{{ route('candidate.profile.edit') }}">Build my profile</a>
                        @endcan
                    </div>
                @endforelse
            </div>
            {{ $profiles->links() }}
        </section>
    </main>
    @include('contacts.composer')
</x-board.layout>

@php
    $company = fn ($listing) => $listing instanceof \App\Models\JobListing ? $listing->publicCompanyName() : $listing->company_name;
    $place = fn ($listing) => $listing->workplace === \App\Enums\Workplace::Remote ? 'Remote' : implode(', ', array_filter([$listing->city, $listing->state_code]));
    $matchUrl = route('candidate.resumes.match');
@endphp
<x-employer.layout title="Resume match">
    <div class="resume-match">
        <div class="em-heading">
            <div>
                <h1>Resume match</h1>
                <p>See how your resume describes the skills this job calls for. Only you can see this comparison.</p>
            </div>
            <a class="em-btn" href="{{ route('candidate.resumes.index') }}"><flux:icon.folder-open class="size-4"/> My resumes</a>
        </div>
        <form method="GET" action="{{ $matchUrl }}" id="match-picker" class="em-card em-fields">
            @if ($job)
                <input type="hidden" name="job" value="{{ $key }}">
                <div class="em-row justify-between">
                    <div>
                        <h2>{{ $job->title }}</h2>
                        <p>{{ $company($job) }} · {{ $place($job) }}</p>
                    </div>
                    <div class="em-row">
                        <a class="em-link" href="{{ $job->publicUrl() }}">View listing →</a>
                        @can('profile.own.update')
                            <a class="em-btn compact" href="{{ route('candidate.letters.create', ['job' => $key]) }}">Write cover letter</a>
                        @endcan
                        <a class="em-btn compact" href="{{ route('candidate.resumes.match', ['resume' => $choice]) }}">Change job</a>
                    </div>
                </div>
            @endif
            <div class="match-controls">
                <label>Resume to compare
                    <select name="resume">
                        @if ($versions->isNotEmpty())
                            <optgroup label="Editable versions">
                                @foreach ($versions as $version)
                                    <option value="version-{{ $version->id }}" @selected($choice === 'version-'.$version->id)>{{ $version->versionName() }} · Version</option>
                                @endforeach
                            </optgroup>
                        @endif
                        @if ($files->isNotEmpty())
                            <optgroup label="Saved files">
                                @foreach ($files as $item)
                                    <option value="file-{{ $item->id }}" @selected($choice === 'file-'.$item->id)>{{ $item->label }} · {{ strtoupper($item->format) }}{{ $item->is_default ? ' · Default' : '' }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                        <option value="text" @selected($choice === 'text')>Paste resume text</option>
                    </select>
                </label>
                @if ($job)
                    <button class="em-btn primary">Compare resume</button>
                @else
                    <label>Find an opening
                        <input name="q" type="search" maxlength="100" placeholder="Job title, company or city" value="{{ $q }}">
                    </label>
                    <label>Job source
                        <select name="kind">
                            <option value="direct">Direct listings</option>
                            <option value="partner" @selected($kind === 'partner')>Partner listings</option>
                        </select>
                    </label>
                    @can('jobs.saved.view')
                        <label class="em-check"><input type="checkbox" name="saved" value="1" @checked($saved)> Saved only</label>
                    @endcan
                    <button class="em-btn primary">Search jobs</button>
                @endif
            </div>
        </form>
        @if (! $job)
            <section class="em-card">
                <header class="portal-section-title"><h2>Choose a job</h2></header>
                @forelse ($jobs as $listing)
                    <div class="match-row em-row justify-between">
                        <div>
                            <a class="em-link" href="{{ $listing->publicUrl() }}">{{ $listing->title }}</a>
                            <p>{{ $company($listing) }} · {{ $place($listing) }}</p>
                        </div>
                        <button form="match-picker" class="em-btn compact" name="job" value="{{ $kind }}-{{ $listing->id }}">
                            Compare <span class="sr-only">with {{ $listing->title }}</span><flux:icon.arrow-right class="size-4"/>
                        </button>
                    </div>
                @empty
                    <p class="match-row">No open jobs match these filters. Try another search or change the job source.</p>
                @endforelse
            </section>
            {{ $jobs->links() }}
        @elseif (! $report)
            <form class="em-card em-fields" method="POST" action="{{ route('candidate.resumes.match', ['job' => $key, 'resume' => $choice]) }}" autocomplete="off">
                @csrf
                <h2>{{ $file ? $file->label : 'Paste resume text' }}</h2>
                @if ($file)
                    <p>There’s no readable preview for this file. Paste its contents below or choose an editable version above.</p>
                @endif
                <label>Resume text
                    <textarea name="text" required maxlength="50000" rows="9" spellcheck="false" aria-describedby="paste-info"></textarea>
                </label>
                <p id="paste-info">Leave out contact details. We use this text once for the comparison and don’t save it to your account.</p>
                @if ($error)<p class="message error" role="alert">{{ $error }}</p>@endif
                <button class="em-btn primary">Check pasted text</button>
            </form>
        @else
            <div class="resume-match-grid">
                <section aria-label="Comparison">
                    <div class="match-intro">
                        <h2>{{ $file?->label ?? $draft?->versionName() ?? 'Pasted resume' }}</h2>
                        <p>{{ $draft ? ($file ? 'Using the saved version linked to this PDF.' : 'Checking the visible sections of this saved version.') : ($file?->preview_text ? 'Checking the available file preview. Some text may be missing.' : 'Checking only the text you pasted.') }}
                            We look for exact phrases. Different wording can be missed, and a mention alone doesn’t prove a qualification.</p>
                    </div>
                    @foreach (['required' => 'Required qualifications', 'preferred' => 'Preferred qualifications', 'context' => 'Other terms in this listing'] as $group => $heading)
                        @php($rows = collect($report['groups'][$group]))
                        @continue($rows->isEmpty())
                        <section class="em-card">
                            <header class="portal-section-title">
                                <h2>{{ $heading }}</h2>
                                @if ($rows->where('manual', false)->count())
                                    <span class="em-badge draft">{{ $rows->filter(fn ($row) => $row['found'])->count() }} of {{ $rows->where('manual', false)->count() }} mentioned</span>
                                @endif
                            </header>
                            @if ($group === 'context')
                                <p class="match-row">These appear in the description, shop specialties or vehicle brands. Check the listing for how they apply.</p>
                            @endif
                            @foreach ($rows as $row)
                                <div class="match-row em-row justify-between">
                                    <div>
                                        <strong>{{ $row['label'] }}</strong>
                                        @if ($row['manual'])
                                            <p>Review your employment dates and relevant duties.</p>
                                        @elseif ($row['found'])
                                            <p>{{ implode(' · ', $row['found']) }}</p>
                                        @endif
                                    </div>
                                    <span class="em-badge {{ $row['found'] ? 'active' : 'pending' }}">
                                        {{ $row['manual'] ? 'Check dates' : ($row['found'] ? 'Mentioned' : 'Not mentioned') }}
                                    </span>
                                </div>
                            @endforeach
                        </section>
                    @endforeach
                    @unless (array_filter($report['groups']))
                        <div class="em-card em-fields">
                            <h2>No specific terms to compare</h2>
                            <p>Read the full listing and check whether your most relevant work appears near the top of your resume.</p>
                        </div>
                    @endunless
                </section>
                <aside class="em-card">
                    <header class="portal-section-title"><h2><flux:icon.light-bulb class="size-5"/> Suggested additions</h2></header>
                    @forelse ($report['ideas'] as $idea)
                        <div class="match-row">
                            <div class="em-kicker">{{ ucfirst($idea['field']) }}</div>
                            <strong>{{ $idea['title'] }}</strong>
                            <p>{{ $idea['reason'] }}</p>
                        </div>
                    @empty
                        <p class="match-row">No additional matches in your saved skills, certifications or accomplishments.</p>
                    @endforelse
                    <div class="match-row">
                        @if ($draft && array_intersect($draft->content['hidden'] ?? [], array_column($report['ideas'], 'field')))
                            <p class="mb-3"><strong>Some suggestions belong to hidden sections.</strong> Check existing entries and use Sections in the builder to make them visible.</p>
                        @endif
                        <p>Include only accurate details you’re comfortable sharing. Nothing is added automatically.</p>
                        @can('profile.own.update')
                            @if ($draft)
                                <a class="em-btn primary mt-4" href="{{ route('candidate.resumes.builder', ['version' => $draft->id, 'job' => $key]) }}">Edit for this job <flux:icon.arrow-right class="size-4"/></a>
                            @else
                                <a class="em-link block mt-3" href="{{ route('candidate.resumes.builder') }}">Open resume builder →</a>
                            @endif
                        @endcan
                    </div>
                </aside>
            </div>
        @endif
    </div>
</x-employer.layout>

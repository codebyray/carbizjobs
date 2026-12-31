<x-board.layout>
    <x-slot:head>
        <x-board.meta title="Compare jobs" description="Compare automotive job listings side by side."
            :canonical="route('jobs.compare')" :indexable="false"/>
    </x-slot:head>
    <x-slot:skipLink><a href="#comparison" class="sr-only focus:not-sr-only">Skip to comparison</a></x-slot:skipLink>
    <main class="board-wrap comparison" id="comparison" data-comparison-page x-data="{ differences: false }">
        <div class="compare-heading">
            <div>
                <h1>Compare jobs <span class="job-count">{{ $jobs->count() }} of 3</span></h1>
                <p>{{ $jobs->count() < 2 ? 'Select up to three jobs to see them side by side.' : 'Compare job details and choose where to apply.' }}</p>
            </div>
            <div class="compare-links">
                @if ($jobs->isNotEmpty())
                    <form method="POST" action="{{ route('jobs.compare.update') }}">
                        @csrf
                        <button class="job-action" name="action" value="clear">Clear all</button>
                    </form>
                @endif
                <a class="board-button" href="{{ route('jobs.index') }}">
                    <flux:icon.briefcase class="size-4"/> {{ $jobs->count() === 3 ? 'Browse jobs' : 'Find jobs' }}
                </a>
            </div>
        </div>
        @if ($jobs->isEmpty())
            <section class="listing-panel empty-board">
                <flux:icon.scale class="size-9"/>
                <h2>No jobs selected</h2>
                <p>Choose Compare on a job card or listing to start your comparison.</p>
                @if (auth()->user()?->can(['candidate-portal', 'jobs.saved.view']))
                    <a class="job-action" href="{{ route('candidate.saved') }}">Choose from saved jobs</a>
                @endif
            </section>
        @else
            <div class="comparison-tools">
                <form method="POST" action="{{ route('jobs.compare.location') }}">
                    @csrf
                    <label for="comparison-location">Distance from</label>
                    <input id="comparison-location" name="origin" value="{{ old('origin', $origin) }}" maxlength="100"
                        placeholder="City, state or ZIP" aria-describedby="distance-note">
                    <button class="job-action">Update</button>
                </form>
                @if ($jobs->count() > 1)
                    <label><input type="checkbox" x-model="differences"> Show differences only</label>
                @endif
            </div>
            <p id="distance-note">
                @error('origin')<strong role="alert">{{ $message }}</strong>
                @else
                    @if (filled($origin) && ! $measured)Enter a specific city and state or ZIP for distances.
                    @else Distances are straight-line estimates between ZIP areas. @endif
                @enderror
                A dash means the information is unavailable.
                @if ($jobs->count() > 1)
                    <span class="compare-hint">Swipe across to see all jobs.</span>
                @endif
            </p>
            <div class="compare-scroll" role="region" aria-label="Job comparison table" tabindex="0">
                <table style="--job-count: {{ $jobs->count() }}">
                    <caption class="sr-only">Selected jobs and their requirements</caption>
                    <thead>
                        <tr>
                            <th scope="col"><flux:icon.scale class="size-6"/> Job details</th>
                            @foreach ($jobs as $key => $job)
                                @php($direct = $job instanceof \App\Models\JobListing)
                                <th scope="col" data-impression="comparison:{{ $job->id }}{{ $direct ? '' : ':partner' }}">
                                    <div class="compare-title">
                                        <a href="{{ $job->publicUrl('comparison') }}">{{ $job->title }}</a>
                                        <form method="POST" action="{{ route('jobs.compare.update') }}">
                                            @csrf
                                            <input type="hidden" name="key" value="{{ $key }}">
                                            <button class="solid-secondary" name="action" value="remove" aria-label="Remove {{ $job->title }} from comparison">
                                                <flux:icon.x-mark class="size-4"/>
                                            </button>
                                        </form>
                                    </div>
                                    <span>{{ $direct ? $job->publicCompanyName() : $job->company_name }}</span>
                                    @unless ($direct)
                                        <small>via {{ $job->source->attribution ?: $job->source->name }}{{ $job->source->isAffiliate() ? ' · Sponsored' : '' }}</small>
                                    @endunless
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <th scope="row">Actions</th>
                            @foreach ($jobs as $job)
                                @php($kind = $job instanceof \App\Models\JobListing ? 'direct' : 'partner')
                                <td>
                                    <div class="compare-actions">
                                        @include('components.board.job-actions', ['via' => 'comparison', 'demo' => $job->previewOnly(), 'preview' => false])
                                        @if (isset($job->is_saved) && auth()->user()->can($job->is_saved ? 'jobs.saved.delete' : 'jobs.saved.create'))
                                            <form action="{{ route('candidate.bookmark', [$kind, $job->id]) }}" method="POST">
                                                @csrf @method($job->is_saved ? 'DELETE' : 'PUT')
                                                <input type="hidden" name="return_to" value="comparison">
                                                <input type="hidden" name="via" value="comparison">
                                                <x-board.save-button :saved="$job->is_saved" :label="$job->is_saved ? 'Remove saved job' : 'Save job'" type="submit"/>
                                            </form>
                                        @elseif (auth()->guest())
                                            <a class="job-action" href="{{ route('login') }}">Sign in to save</a>
                                        @endif
                                        @if ($kind === 'partner' && $job->source->isAffiliate())
                                            <small>We may earn a referral fee for clicks or applications.</small>
                                        @endif
                                    </div>
                                </td>
                            @endforeach
                        </tr>
                        @if ($jobs->contains(fn ($job) => filled($job->automotive_match)))
                            <tr>
                                <th scope="row">Your match</th>
                                @foreach ($jobs as $job)
                                    <td>
                                        @if ($job->automotive_match)
                                            <x-job-match :fit="$job->automotive_match"/>
                                        @else
                                            No matching details
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endif
                    </tbody>
                    @foreach ($groups as $name => $rows)
                        <tbody @if (collect($rows)->every(fn ($cells) => $cells->uniqueStrict()->count() === 1)) x-show="!differences" @endif>
                            <tr class="compare-section"><th scope="rowgroup" colspan="{{ $jobs->count() + 1 }}"><span>{{ $name }}</span></th></tr>
                            @foreach ($rows as $field => $values)
                                <tr @if ($values->uniqueStrict()->count() === 1) x-show="!differences" @endif>
                                    <th scope="row">{{ $field }}</th>
                                    @foreach ($values as $key => $value)
                                        @php($job = $jobs[$key])
                                        <td @class(['compare-pay' => $field === 'Compensation' && filled($value)])>
                                            @if ($field === 'Company' && $job instanceof \App\Models\JobListing && ! $job->is_confidential)
                                                <a href="{{ $job->employer->publicUrl() }}">{{ $value }} ↗</a>
                                            @elseif (filled($value))
                                                <span class="compare-value">{{ $value }}</span>
                                            @else
                                                <span aria-hidden="true">—</span><span class="sr-only">Not listed</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    @endforeach
                </table>
            </div>
        @endif
    </main>
</x-board.layout>

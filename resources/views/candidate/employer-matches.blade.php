@php
    use App\Support\EmployerDiscovery;
    use App\Support\WorkplaceProfile;
    $filters = $criteria->filters;
@endphp
<x-employer.layout title="Employer matches">
    @include('candidate.employer-heading', [
        'title' => 'Employer matches',
        'subtitle' => $personalized ? 'Your best matching opening at each company, based on your preferences and activity.' : 'Explore recent openings or set your preferences for more relevant matches.',
    ])
    <details class="em-card match-options" @if ($errors->any()) open @endif>
        <summary>Employer preferences
            <span>{{ $filters ? implode(' · ', $criteria->chips()) : 'Verification, ratings and workplace features' }}</span>
        </summary>
        <form class="em-fields" method="POST" action="{{ route('candidate.employers.preferences') }}">
            @csrf @method('PUT')
            <p>These choices only filter employer matches. All selected workplace features must be at one location. Check which location is hiring before applying.</p>
            <label class="em-check"><input type="checkbox" name="verified" value="1" @checked(isset($filters['verified']))> Only verified businesses</label>
            <div class="em-pair">
                <label>Overall candidate rating
                    <select name="rating">
                        <option value="">Any rating or unrated</option>
                        @foreach (EmployerDiscovery::RATINGS as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['rating'] ?? '') === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Shop climate
                    <select name="climate">
                        <option value="">Any climate</option>
                        @foreach (WorkplaceProfile::CLIMATES as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['climate'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            @foreach (WorkplaceProfile::FEATURES as $group => $choices)
                <fieldset>
                    <legend class="em-label">{{ $group }}</legend>
                    <div class="match-checks">
                        @foreach ($choices as $key => $label)
                            <label class="em-check"><input type="checkbox" name="features[]" value="{{ $key }}" @checked(in_array($key, $filters['features'] ?? []))> {{ $label }}</label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
            <button class="em-btn primary">Save employer preferences</button>
        </form>
    </details>
    <div class="em-row justify-between mb-4">
        <h2>{{ $personalized ? 'Recommended employers' : 'Recently hiring' }}</h2>
        <a class="em-link" href="{{ route('candidate.recommendations.preferences') }}">Edit job preferences →</a>
    </div>
    <div class="match-grid">
        @forelse ($jobs as $job)
            @php($company = $job->employer)
            <article class="em-card match-card">
                @include('candidate.employer-summary')
                <div class="match-highlight">
                    <div class="em-kicker">Open position</div>
                    <a class="em-link" data-impression="{{ $discoverySource }}:{{ $job->id }}" href="{{ $job->publicUrl($discoverySource) }}">{{ $job->title }} →</a>
                    <p>{{ $job->workplace === App\Enums\Workplace::Remote ? 'Remote · '.implode(', ', $job->eligible_states ?: ['US']) : implode(', ', array_filter([$job->city, $job->state_code])) }}</p>
                </div>
                @if ($job->match_reasons)
                    <div>
                        @if ($personalized)<strong>Why it matches</strong>@endif
                        <p>{{ implode(' · ', $job->match_reasons) }}</p>
                    </div>
                @endif
                <x-job-match :fit="$job->automotive_match"/>
                @if ($criteria->filtersWorkplace())
                    <a class="em-link" href="{{ $company->publicUrl() }}?via={{ $discoverySource }}#facilities{{ $company->matching_branch ? '-'.$company->matching_branch['position'] : '' }}">View workplace · {{ $company->matching_branch['name'] ?? 'Main location' }} →</a>
                @endif
                @include('candidate.employer-actions', ['from' => 'matches'])
            </article>
        @empty
            <div class="em-card em-fields">
                <h2>No new employer matches</h2>
                <p>Try fewer preferences or browse all companies. Saved employers and jobs you’ve saved, tracked or hidden are excluded.</p>
                <a class="em-btn" href="{{ route('companies.index') }}">Explore the directory</a>
            </div>
        @endforelse
    </div>
    @include('candidate.employer-delivery')
</x-employer.layout>

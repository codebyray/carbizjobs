@php
    use App\Enums\Workplace;
    use App\Services\CompanyComparison;
    $comparisonSource = $companies->count() >= 2 ? 'employer_compare' : null;
    $shared = fn ($values) => collect($values)->uniqueStrict()->count() === 1;
    $savedCompanies = \App\Models\SavedEmployer::savedIds(auth()->user(), $companies->pluck('id')->all());
@endphp
<x-board.layout>
    <x-slot:head>
        <x-board.meta title="Compare employers" description="Compare automotive employers, hiring experiences, benefits and open jobs."
            :canonical="route('companies.compare')" :indexable="false"/>
    </x-slot:head>
    <x-slot:skipLink><a href="#comparison" class="sr-only focus:not-sr-only">Skip to comparison</a></x-slot:skipLink>
    <main class="board-wrap comparison employer-comparison" id="comparison" data-comparison-page x-data="{ differences: false }">
        <div class="compare-heading">
            <div>
                <h1>Compare employers <span class="job-count">{{ $companies->count() }} of {{ CompanyComparison::LIMIT }}</span></h1>
                <p>{{ $companies->count() < 2 ? 'Choose up to four companies to see them side by side.' : 'Compare hiring experiences, workplaces and current openings.' }}</p>
            </div>
            <div class="compare-links">
                @if ($companies->isNotEmpty())
                    <form method="POST" action="{{ route('companies.compare.update') }}">
                        @csrf
                        <button class="job-action" name="action" value="clear">Clear all</button>
                    </form>
                @endif
                <a class="board-button" href="{{ route('companies.index') }}#results">
                    @if ($companies->count() > 0 && $companies->count() < CompanyComparison::LIMIT)
                        <flux:icon.plus class="size-4"/> Add employer
                    @else
                        <flux:icon.building-office class="size-4"/> Browse companies
                    @endif
                </a>
            </div>
        </div>
        @if ($companies->isEmpty())
            <section class="company-empty">
                <flux:icon.scale class="size-9"/>
                <h2>No employers selected</h2>
                <p>Choose Compare on a company card or career page to get started.</p>
            </section>
        @else
            <div class="comparison-tools">
                <p>Employers supply workplace details. A dash means no public information is available. <a href="{{ route('safety') }}#employer-indicators">About trust indicators ↗</a></p>
                @if ($companies->count() > 1)
                    <label><input type="checkbox" x-model="differences"> Show differences only</label>
                @endif
            </div>
            <div class="compare-scroll" role="region" aria-label="Employer comparison table" tabindex="0"
                x-data="comparisonColumns" x-init="$nextTick(() => measure())" @resize.window="measure" @scroll="measure">
                <table style="--job-count: {{ $companies->count() }}">
                    <caption class="sr-only">Public career page details for selected employers</caption>
                    <thead>
                        <tr>
                            <th scope="col">
                                <flux:icon.scale class="size-6"/> Employers
                                @if ($companies->count() > 1)
                                    <div class="company-column-controls" x-cloak x-show="previous || next">
                                        <button type="button" class="solid-secondary" aria-label="Previous employer" :disabled="!previous" @click="move(-1)">
                                            <flux:icon.chevron-left class="size-4"/>
                                        </button>
                                        <button type="button" class="solid-secondary" aria-label="Next employer" :disabled="!next" @click="move(1)">
                                            <flux:icon.chevron-right class="size-4"/>
                                        </button>
                                    </div>
                                @endif
                            </th>
                            @foreach ($companies as $company)
                                <th scope="col">
                                    <div class="compare-title">
                                        <x-employer.logo :company="$company"/>
                                        <form method="POST" action="{{ route('companies.compare.update') }}">
                                            @csrf
                                            <input type="hidden" name="key" value="{{ $company->id }}">
                                            <button class="solid-secondary" name="action" value="remove" aria-label="Remove {{ $company->name }} from comparison">
                                                <flux:icon.x-mark class="size-4"/>
                                            </button>
                                        </form>
                                    </div>
                                    @php($profileUrl = $company->publicUrl().($comparisonSource ? '?via='.$comparisonSource : ''))
                                    <a class="comparison-name" href="{{ $profileUrl }}">{{ $company->name }}</a>
                                    <x-board.save-employer :company="$company" from="comparison" :saved="in_array($company->id, $savedCompanies)"/>
                                    <a class="comparison-openings" href="{{ $profileUrl }}#openings">{{ number_format($company->public_openings_count) }} open {{ Str::plural('job', $company->public_openings_count) }} →</a>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    @foreach ($groups as $heading => $rows)
                        @if ($rows)
                            <tbody @if (collect($rows)->every($shared)) x-show="!differences" @endif>
                                <tr class="compare-section"><th scope="rowgroup" colspan="{{ $companies->count() + 1 }}"><span>{{ $heading }}</span></th></tr>
                                @foreach ($rows as $label => $values)
                                    <tr @if ($shared($values)) x-show="!differences" @endif>
                                        <th scope="row">{{ $label }}</th>
                                        @foreach ($companies as $company)
                                            @php($value = $values[$company->id])
                                            <td>
                                                @if (!filled($value))
                                                    <span aria-hidden="true">—</span><span class="sr-only">Not listed</span>
                                                @elseif ($label === 'Business verification')
                                                    <x-business-badge/>
                                                    <small>{{ $value }}</small>
                                                @elseif ($label === 'Overall experience')
                                                    <a class="comparison-rating" href="{{ $company->publicUrl() }}{{ $comparisonSource ? '?via='.$comparisonSource : '' }}#hiring-ratings">
                                                        <flux:icon.star variant="solid" class="size-4 text-amber-500"/> {{ $value }}
                                                    </a>
                                                @elseif ($label === 'Workplace by location')
                                                    @foreach ($value as $site)
                                                        <x-workplace-card :site="$site"/>
                                                    @endforeach
                                                @elseif ($label === 'Benefits')
                                                    <ul class="comparison-benefits">
                                                        @foreach (explode("\n", $value) as $benefit)
                                                            <li>{{ $benefit }}</li>
                                                        @endforeach
                                                    </ul>
                                                @else
                                                    <span class="compare-value">{{ $value }}</span>
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        @endif
                    @endforeach
                    <tbody>
                        <tr class="compare-section"><th scope="rowgroup" colspan="{{ $companies->count() + 1 }}"><span>Openings and advertised pay</span></th></tr>
                        <tr>
                            <th scope="row">Current jobs</th>
                            @foreach ($companies as $company)
                                <td>
                                    @forelse ($company->publicOpenings as $job)
                                        <a class="comparison-opening" @if ($comparisonSource) data-impression="{{ $comparisonSource }}:{{ $job->id }}" @endif href="{{ $job->publicUrl($comparisonSource) }}">
                                            {{ $job->title }}
                                            <small>{{ $job->workplace === Workplace::Remote ? 'Remote · '.implode(', ', $job->eligible_states ?: ['US']) : $job->city.', '.$job->state_code }}</small>
                                            @if (filled($pay = $job->payLabel()))
                                                <strong>{{ $pay }}</strong>
                                            @elseif ($job->pay_basis)
                                                <strong>{{ ucfirst(str_replace('_', ' ', $job->pay_basis->value)) }}</strong>
                                            @else
                                                <small>Pay not listed</small>
                                            @endif
                                        </a>
                                    @empty
                                        No current openings
                                    @endforelse
                                    @if ($company->public_openings_count > CompanyComparison::PREVIEW)
                                        <a href="{{ $company->publicUrl() }}{{ $comparisonSource ? '?via='.$comparisonSource : '' }}#openings">View all {{ $company->public_openings_count }} openings →</a>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="comparison-notes">Showing up to {{ CompanyComparison::PREVIEW }} recent openings per employer, prioritizing jobs with advertised pay. Benefits and advancement opportunities may vary by role. Hiring ratings reflect the application and interview process.</p>
        @endif
    </main>
</x-board.layout>

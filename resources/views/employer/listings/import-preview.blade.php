@php($ready = count($review->drafts))
<x-employer.layout title="Preview import">
    <div class="em-heading">
        <div>
            <h1>Preview import</h1>
            <p>{{ $company->name }} · Only ready rows will become drafts. This preview expires in {{ $minutes }} minutes.</p>
        </div>
        <a class="em-btn" href="{{ route('employer.imports.index') }}"><flux:icon.arrow-up-tray class="size-4"/> Upload another CSV</a>
    </div>
    <div class="em-stats">
        <div>Total jobs<strong>{{ count($review->results) }}</strong></div>
        <div>Ready<strong>{{ $ready }}</strong></div>
        <div>Invalid<strong>{{ $review->invalid }}</strong></div>
        <div>Duplicates<strong>{{ $review->duplicates }}</strong></div>
    </div>

    <section class="portal-section" x-data="{ issuesOnly: false }">
        <header class="portal-section-title">
            <h2><flux:icon.table-cells class="size-5"/> Row results</h2>
            @if ($review->invalid + $review->duplicates)
                <div class="flex flex-wrap items-center gap-4">
                    @if ($ready)
                        <label x-cloak class="em-check text-sm font-semibold">
                            <input type="checkbox" x-model="issuesOnly"> Show skipped rows only
                        </label>
                    @endif
                    <a class="em-btn compact" href="{{ route('employer.imports.report', $token) }}">
                        <flux:icon.arrow-down-tray class="size-4"/> Download error report
                    </a>
                </div>
            @endif
        </header>
        @foreach ($review->results as $number => $result)
            <div class="listing-line flex-wrap" @if ($result['status'] === 'Ready') x-show="!issuesOnly" @endif>
                <span class="w-16 text-sm font-semibold text-[var(--secondary)]">Row {{ $number }}</span>
                <div class="em-main">
                    <strong>{{ $result['title'] }}</strong>
                    @isset($result['job'])
                        @php($job = $result['job'])
                        <p>
                            {{ $job->workplace->value === 'remote' ? 'Remote · '.implode(', ', $job->eligible_states ?: ['US']) : $job->city.', '.$job->state_code.' '.$job->zip_code }}
                            · {{ $job->acceptsOnSite() ? 'Quick Apply' : ($job->link_type->value === 'details' ? 'External job details' : 'External application') }}
                            @if ($job->payLabel()) · {{ $job->payLabel() }} @endif
                            @if ($job->is_confidential) · Confidential @endif
                        </p>
                        <details class="mt-2 text-sm">
                            <summary class="em-link cursor-pointer">Review details</summary>
                            <p>{{ $result['category'] }} · {{ $result['type'] }}</p>
                            <p>{{ ucfirst($job->workplace->value) }} · {{ $job->apply_url ?? 'Accept applications on Car Business Jobs' }}</p>
                            <x-board.automotive-details :job="$job"/>
                            @foreach ([$job->summary, $job->description, $job->benefits, ...($job->application_questions ?? [])] as $detail)
                                @if (filled($detail)) <p class="whitespace-pre-line">{{ $detail }}</p> @endif
                            @endforeach
                        </details>
                    @endisset
                    @foreach ($result['issues'] as $issue) <p>{{ $issue }}</p> @endforeach
                </div>
                <span @class(['em-badge', 'active' => $result['status'] === 'Ready', 'pending' => $result['status'] === 'Duplicate', 'rejected' => $result['status'] === 'Invalid'])>{{ $result['status'] }}</span>
            </div>
        @endforeach
    </section>

    <div @class(['em-heading', 'sticky bottom-0 z-10 rounded-xl border border-[var(--stroke)] bg-[var(--panel)] p-4 shadow-md' => count($review->results) > 5])>
        @if ($ready)
            <p>All ready rows will become private drafts. Existing jobs won’t change.</p>
            <form method="POST" action="{{ route('employer.imports.store', $token) }}"
                  data-confirm="{{ $company->name }} will receive {{ $ready }} {{ Str::plural('draft', $ready) }}. Review and submit each job separately.">
                @csrf
                <button class="em-btn primary"><flux:icon.arrow-up-tray class="size-4"/> Import {{ $ready }} {{ Str::plural('draft', $ready) }}</button>
            </form>
        @else
            <p>No jobs are ready to import. Correct the skipped rows and upload a new file.</p>
        @endif
    </div>
</x-employer.layout>

<x-employer.layout title="Import jobs">
    <div class="em-heading">
        <div>
            <h1>Import jobs</h1>
            <p>Upload a CSV for one company, check the results and create private drafts.</p>
        </div>
        <a class="em-btn" href="{{ route('employer.imports.sample') }}"><flux:icon.arrow-down-tray class="size-4"/> Download sample CSV</a>
    </div>

    <div class="portal-columns">
        <section class="portal-section">
            <header class="portal-section-title"><h2><flux:icon.arrow-up-tray class="size-5"/> Upload a CSV</h2></header>
            @if (! $posting)
                <p class="p-5">New job postings are temporarily paused.</p>
            @elseif ($companies->isEmpty())
                <div class="grid gap-4 p-5">
                    <p>Add a company that can accept listings before importing jobs.</p>
                    @can('company.own.update')
                        <a class="em-btn primary" href="{{ route('employer.companies.create') }}">Add company</a>
                    @endcan
                </div>
            @else
                <form class="em-fields" action="{{ route('employer.imports.preview') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <label>Company
                        <select name="employer_id" required>
                            @if ($companies->count() > 1) <option value="">Select a company</option> @endif
                            @foreach ($companies as $company)
                                <option value="{{ $company->id }}" @selected(old('employer_id') == $company->id)>{{ $company->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label x-data="{ filename: '' }" class="relative flex cursor-pointer flex-col items-center gap-2 rounded-xl border-2 border-dashed border-[var(--stroke)] bg-[var(--subtle)] px-4 py-8 text-center hover:border-[var(--action)] focus-within:border-[var(--action)]">
                        <flux:icon.document-arrow-up class="size-9 text-[var(--action)]"/>
                        <span class="max-w-full break-all" x-text="filename || 'Choose a CSV or drop it here'">Choose a CSV or drop it here</span>
                        <small>UTF-8 · Up to {{ \App\Support\JobCsv::LIMIT }} jobs · 2 MB maximum</small>
                        <input class="absolute inset-0 m-0! h-full! w-full! cursor-pointer opacity-0" name="csv" type="file" aria-label="Job CSV" required
                               accept=".csv,text/csv" @change="filename = $event.target.files[0]?.name || ''">
                    </label>
                    @error('csv') <span class="text-sm font-semibold text-[var(--danger)]">{{ $message }}</span> @enderror
                    <div class="em-row justify-between">
                        <a class="em-link" href="{{ route('employer.listings.index') }}">Back to jobs</a>
                        <button class="em-btn primary">Preview jobs <flux:icon.arrow-right class="size-4"/></button>
                    </div>
                </form>
            @endif
        </section>

        <section class="portal-section">
            <header class="portal-section-title"><h2><flux:icon.table-cells class="size-5"/> CSV guide</h2></header>
            <div class="grid gap-4 p-5 text-sm">
                <p>Replace the sample rows with your openings. Keep the header names and quote cells containing commas or line breaks.</p>
                <div>
                    <h3 class="mb-1 font-bold">Required columns</h3>
                    <p>{{ implode(', ', \App\Support\JobCsv::REQUIRED) }}</p>
                </div>
                <details>
                    <summary class="em-link cursor-pointer">Job categories and employment types</summary>
                    <p class="mt-2">Use the names below or their hyphenated slugs.</p>
                    <p class="mt-2"><strong>Employment types</strong> · {{ $types->pluck('name')->join(', ') }}</p>
                    @foreach ($departments as $department)
                        <p class="mt-2"><strong>{{ $department->name }}</strong> · {{ $department->categories->pluck('name')->join(', ') }}</p>
                    @endforeach
                </details>
                <details>
                    <summary class="em-link cursor-pointer">Workplace and applications</summary>
                    <div class="mt-2 grid gap-2">
                        <p>For onsite or hybrid, supply a five-digit zip_code. Keep leading zeros. For remote, leave ZIP blank and optionally limit eligible_states (CA|AZ).</p>
                        <p>Use apply or details with a public apply_url. For quick_apply, leave the URL blank and optionally separate up to three application_questions with |.</p>
                    </div>
                </details>
                <details>
                    <summary class="em-link cursor-pointer">Pay, benefits and confidentiality</summary>
                    <div class="mt-2 grid gap-2">
                        <p>Enter minimum and maximum in dollars without currency symbols or commas. Include pay_basis (hourly, annual, flat_rate, commission or base_plus_commission). Add pay_notes if needed.</p>
                        <p>Add a summary, description and benefits. Set is_confidential to yes to hide the company name and logo. Check the text and links for identifying details.</p>
                    </div>
                </details>
                @include('employer.listings.automotive-guide')
                <p>We skip duplicates by title and location. You’ll review each draft before submitting it.</p>
            </div>
        </section>
    </div>

    <section class="portal-section mt-6">
        <header class="portal-section-title"><h2><flux:icon.clock class="size-5"/> Import history</h2></header>
        @forelse ($imports as $import)
            <a class="listing-line flex-wrap" href="{{ route('employer.imports.show', $import) }}">
                <div class="em-main">
                    <strong>{{ $import->employer->name }}</strong>
                    <p>{{ $import->created_at->format('M j, Y · H:i') }} UTC · Import #{{ $import->id }}</p>
                </div>
                <span class="em-badge draft">{{ $import->created_count }} created</span>
                <span class="text-sm">{{ $import->invalid_count + $import->duplicate_count }} skipped</span>
                <flux:icon.chevron-right class="size-4"/>
            </a>
        @empty
            <p class="p-5">Your completed imports will appear here.</p>
        @endforelse
        @if ($imports->hasPages()) <div class="p-5">{{ $imports->links() }}</div> @endif
    </section>
</x-employer.layout>

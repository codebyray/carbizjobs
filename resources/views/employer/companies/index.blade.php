<x-employer.layout title="Companies">
    <div class="em-heading">
        <div>
            <h1>Companies</h1>
            <p>Manage your company profiles and check approval status.</p>
        </div>
        @can('company.own.update')
            <a href="{{ route('employer.companies.create') }}" class="em-btn primary"><flux:icon.plus class="size-4"/> Add company</a>
        @endcan
    </div>
    <section class="em-card em-list">
        @forelse ($companies as $company)
            <div class="listing-line">
                <x-employer.logo :company="$company"/>
                <div class="em-main">
                    <strong>{{ $company->name }}</strong>
                    <p>{{ $company->job_listings_count }} {{ Str::plural('listing', $company->job_listings_count) }}</p>
                    @php($profile = App\Support\EmployerQuality::company($company))
                    <div class="quality-badges">
                        <x-employer.completeness label="Profile" :quality="$profile"/>
                    </div>
                    @if ($profile->missing && $company->status->value !== 'suspended' && auth()->user()->can('company.own.update'))
                        @php($first = array_values($profile->missing)[0])
                        <a class="quality-next" href="{{ route('employer.companies.edit', $company) }}#{{ $first['anchor'] }}">Next step · {{ $first['label'] }} →</a>
                    @endif
                    <div class="em-row mt-2 text-sm">
                        @if ($company->public_openings_exists)
                            <a class="em-link" href="{{ $company->publicUrl() }}">View public profile ↗</a>
                        @else
                            <a class="em-link" href="{{ route('employer.companies.preview', $company) }}">Preview profile →</a>
                        @endif
                    </div>
                    @if (in_array($company->status->value, ['rejected', 'suspended']))
                        <a class="em-link" href="{{ route('support.create', ['category' => 'dispute', 'company' => $company->id]) }}">Dispute verification decision →</a>
                    @endif
                    @if (in_array($company->status->value, ['rejected', 'suspended']) && $company->latestReview?->notes)
                        <p class="whitespace-pre-line">{{ $company->latestReview->notes }}</p>
                    @endif
                </div>
                <span class="em-badge {{ $company->status->value }}">{{ ucfirst($company->status->value) }}</span>
                @if ($company->status->value !== 'suspended' && auth()->user()->can('company.own.update'))
                    <a href="{{ route('employer.companies.edit', $company) }}" class="em-link">{{ $company->status->value === 'rejected' ? 'Revise profile' : 'Edit profile' }}</a>
                @endif
            </div>
        @empty
            <div class="em-empty"><h2>No companies yet</h2><p>Add your dealership or shop to start posting jobs.</p></div>
        @endforelse
    </section>
    {{ $companies->links() }}
    <p>You can submit jobs while your company is pending. Your public page appears once an approved job shows the company name.</p>
</x-employer.layout>

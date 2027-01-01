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
    @if ($program['open'])
        <section class="em-card em-fields">
            <div class="em-row">
                <x-founding-badge/>
                <strong>{{ $program['remaining'] }} of {{ $program['limit'] }} places available</strong>
            </div>
            <h2>Get 90 days of Pro for your company</h2>
            <p>Approved companies on Free can apply. On acceptance, your company gets a public Founding Employer badge and Pro’s monthly promotion credits. After 90 days you return to Free and keep the badge. No card or automatic billing.</p>
            <p class="text-sm">Monthly credits · {{ $program['pro']->featured_credits }} Featured · {{ $program['pro']->highlighted_credits }} Highlighted · {{ $program['pro']->bump_credits }} Bump. Applications don’t reserve a place.</p>
        </section>
    @elseif (! $program['remaining'])
        <p class="em-card plan-row">All founding employer places have been filled.</p>
    @endif
    <section class="em-card em-list">
        @forelse ($companies as $company)
            <div class="listing-line">
                <x-employer.logo :company="$company"/>
                <div class="em-main">
                    <strong>{{ $company->name }}</strong>
                    @if ($company->foundingMembership?->status === 'active')
                        <div class="mt-2"><x-founding-badge/></div>
                        @if ($company->foundingMembership->grant?->ends_at?->isFuture() && ! $company->foundingMembership->grant->revoked_at)
                            <p>Founding Pro access ends {{ $company->foundingMembership->grant->ends_at->utc()->format('M j, Y · H:i') }} UTC.</p>
                        @else
                            <p>Your founding Pro benefit has ended. Your badge remains active.</p>
                        @endif
                        @can('subscription.own.view')
                            <a class="em-link text-sm" href="{{ route('employer.plan', ['company' => $company->id]) }}">View plan and credits →</a>
                        @endcan
                    @elseif ($company->foundingMembership)
                        <p>Founding employer {{ match ($company->foundingMembership->status) {
                            'pending' => 'application under review', 'declined' => 'application declined', 'revoked' => 'membership ended',
                        } }}.</p>
                    @elseif ($program['open'] && $company->status === \App\Enums\EmployerStatus::Active)
                        @if ($company->open_billing_exists || $company->has_grant)
                            <p class="text-sm">Founding applications require a Free account without an open checkout or grant.</p>
                        @else
                            @can('company.own.update')
                                <form class="my-3" method="POST" action="{{ route('employer.companies.founding', $company) }}"
                                    data-confirm="Apply for {{ $company->name }}? Approval adds a public badge and starts 90 days of complimentary Pro. There is no automatic charge.">
                                    @csrf
                                    <input type="hidden" name="page" value="{{ $companies->currentPage() }}"/>
                                    <button class="em-btn primary compact"><flux:icon.trophy class="size-4"/> Apply for founding membership</button>
                                </form>
                            @endcan
                        @endif
                    @endif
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
                        @if ($company->business_type === \App\Enums\BusinessType::School && $company->status === \App\Enums\EmployerStatus::Active && auth()->user()->can('company.own.update'))
                            <a class="em-btn primary compact" href="{{ route('employer.schools.index', ['company'=>$company->id]) }}"><flux:icon.academic-cap class="size-4"/> School profile</a>
                        @endif
                        @if ($company->status->value !== 'suspended' && auth()->user()->can('company.own.update'))
                            <a class="em-btn primary compact" href="{{ route('employer.companies.careers', $company) }}"><flux:icon.building-office class="size-4"/> Career page</a>
                        @endif
                        @if ($company->status->value === 'active' && auth()->user()->can('company.own.update'))
                            <a class="em-btn compact" href="{{ route('employer.companies.widget', $company) }}"><flux:icon.code-bracket class="size-4"/> Embed jobs</a>
                        @endif
                        @if ($company->showsCareerLink())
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

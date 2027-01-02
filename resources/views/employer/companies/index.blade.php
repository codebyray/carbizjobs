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
        <details class="portal-section company-offer">
            <summary>
                <x-founding-badge/>
                <strong>Get 90 days of Pro for your company</strong>
                <span>{{ $program['remaining'] }} of {{ $program['limit'] }} places available</span>
                <flux:icon.chevron-down class="size-4"/>
            </summary>
            <div class="space-y-2 px-5 pb-4 text-sm">
                <p>Approved companies on Free can apply. On acceptance, your company gets a public Founding Employer badge and Pro’s monthly promotion credits. After 90 days you return to Free and keep the badge. No card or automatic billing.</p>
                <p class="text-sm">Monthly credits · {{ $program['pro']->featured_credits }} Featured · {{ $program['pro']->highlighted_credits }} Highlighted · {{ $program['pro']->bump_credits }} Bump. Applications don’t reserve a place.</p>
            </div>
        </details>
    @elseif (! $program['remaining'])
        <p class="em-card plan-row">All founding employer places have been filled.</p>
    @endif
    <section class="managed-companies" aria-label="Your companies">
        @forelse ($companies as $company)
            @php($profile = App\Support\EmployerQuality::company($company))
            <article class="portal-section managed-company" aria-labelledby="company-{{ $company->id }}">
                <header>
                    <x-employer.logo :company="$company"/>
                    <div class="min-w-0 flex-1">
                        <h2 id="company-{{ $company->id }}">{{ $company->name }}</h2>
                        <p>{{ collect([$company->city, $company->state_code])->filter()->join(', ') }}{{ $company->city || $company->state_code ? ' · ' : '' }}{{ $company->job_listings_count }} {{ Str::plural('listing', $company->job_listings_count) }}</p>
                    </div>
                    <div class="flex flex-col items-end gap-1 text-sm">
                        <span class="em-badge {{ $company->status->value }}">{{ ucfirst($company->status->value) }}</span>
                        @if ($company->showsCareerLink())
                            <a class="em-link" href="{{ $company->publicUrl() }}">View public profile ↗</a>
                        @else
                            <a class="em-link" href="{{ route('employer.companies.preview', $company) }}">Preview profile →</a>
                        @endif
                    </div>
                </header>
                <div class="company-progress">
                    <x-employer.completeness label="Profile" :quality="$profile"/>
                    @if ($profile->missing && $company->status->value !== 'suspended' && auth()->user()->can('company.own.update'))
                        @php($first = array_values($profile->missing)[0])
                        <a class="quality-next" href="{{ route('employer.companies.edit', $company) }}#{{ $first['anchor'] }}">Next step · {{ $first['label'] }} →</a>
                    @endif
                </div>
                <div class="company-program">
                    @if ($company->foundingMembership?->status === 'active')
                        <x-founding-badge/>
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
                                <form class="company-apply" method="POST" action="{{ route('employer.companies.founding', $company) }}"
                                    data-confirm="Apply for {{ $company->name }}? Approval adds a public badge and starts 90 days of complimentary Pro. There is no automatic charge.">
                                    @csrf
                                    <input type="hidden" name="page" value="{{ $companies->currentPage() }}"/>
                                    <button class="em-btn compact"><flux:icon.trophy class="size-4"/> Apply for founding membership</button>
                                </form>
                            @endcan
                        @endif
                    @endif
                    @if (in_array($company->status->value, ['rejected', 'suspended']))
                        <a class="em-link" href="{{ route('support.create', ['category' => 'dispute', 'company' => $company->id]) }}">Dispute verification decision →</a>
                    @endif
                    @if (in_array($company->status->value, ['rejected', 'suspended']) && $company->latestReview?->notes)
                        <p class="whitespace-pre-line">{{ $company->latestReview->notes }}</p>
                    @endif
                </div>
                <footer role="group" aria-label="Actions for {{ $company->name }}">
                    @if ($company->status->value !== 'suspended' && auth()->user()->can('company.own.update'))
                        <a href="{{ route('employer.companies.edit', $company) }}" class="em-btn primary compact"><flux:icon.pencil-square class="size-4"/> {{ $company->status->value === 'rejected' ? 'Revise profile' : 'Edit profile' }}</a>
                    @endif
                    @if ($company->business_type === \App\Enums\BusinessType::School && $company->status === \App\Enums\EmployerStatus::Active && auth()->user()->can('company.own.update'))
                        <a class="em-btn compact" href="{{ route('employer.schools.index', ['company'=>$company->id]) }}"><flux:icon.academic-cap class="size-4"/> School profile</a>
                    @endif
                    @if ($company->status->value !== 'suspended' && auth()->user()->can('company.own.update'))
                        <a class="em-btn compact" href="{{ route('employer.companies.careers', $company) }}"><flux:icon.building-office class="size-4"/> Career page</a>
                        <a class="em-btn compact" href="{{ route('employer.companies.faqs.index', $company) }}"><flux:icon.question-mark-circle class="size-4"/> FAQs</a>
                    @endif
                    @if ($company->status->value === 'active' && auth()->user()->can('company.own.update'))
                        <a class="em-btn compact" href="{{ route('employer.companies.ratings', $company) }}"><flux:icon.star class="size-4"/> Hiring ratings</a>
                        @isset($responseStates[$company->id])
                            <span class="em-badge pending">{{ $responseStates[$company->id] ? 'Response in review' : 'Response needs changes' }}</span>
                        @endisset
                        <a class="em-btn compact" data-verify-business aria-haspopup="dialog" href="{{ route('employer.companies.verification', $company) }}">
                            <flux:icon.shield-check class="size-4"/>
                            <span data-verify-label>
                                @if ($company->verification_pending)
                                    Verification pending
                                @elseif ($company->currentVerification)
                                    {{ $company->currentVerification->expires_at->lte(now()->addDays(\App\Models\EmployerVerification::RENEW_DAYS)) ? 'Renew verification' : 'Business verified' }}
                                @else
                                    Verify business
                                @endif
                            </span>
                        </a>
                        <a class="em-btn compact" href="{{ route('employer.companies.widget', $company) }}"><flux:icon.code-bracket class="size-4"/> Embed jobs</a>
                    @endif
                </footer>
            </article>
        @empty
            <div class="em-card em-empty col-span-full"><h2>No companies yet</h2><p>Add your dealership or shop to start posting jobs.</p></div>
        @endforelse
    </section>
    {{ $companies->links() }}
    <p>You can submit jobs while your company is pending. Your public page appears once an approved job shows the company name.</p>
    <dialog id="company-verification" data-index="{{ $companies->onFirstPage() ? route('employer.companies.index') : $companies->url($companies->currentPage()) }}" aria-labelledby="business-title" @isset($verification) data-auto-open @endisset>
        <div data-verification-content>
            @isset($verification)
                @include('employer.companies.verification', $verification)
            @endisset
        </div>
    </dialog>
</x-employer.layout>

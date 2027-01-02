@php
    $status = $company->status->value;
    $url = route('admin.companies.review', $company);
@endphp
<x-employer.layout title="Company review">
    <div class="portal-review">
        <a class="em-link" href="{{ route('admin.dashboard') }}">← Review queue</a>
        <div class="em-heading">
            <h1>Company review</h1>
            @can('employers.update')
                <a class="em-btn" href="{{ route('admin.companies.reputations.index', ['company' => $company->id]) }}"><flux:icon.star class="size-4"/> Hiring ratings</a>
            @endcan
            @can('employers.verify')
                <a class="em-btn" href="{{ route('admin.verifications.index', ['company' => $company->id]) }}"><flux:icon.shield-check class="size-4"/> Business verification</a>
            @endcan
            @can('subscriptions.manage')
                <a class="em-btn" href="{{ route('admin.founding.index', ['company' => $company->id]) }}"><flux:icon.trophy class="size-4"/> Founding program</a>
                <a class="em-btn" href="{{ route('admin.plans.company', $company) }}"><flux:icon.squares-2x2 class="size-4"/> Manage plan</a>
            @endcan
            <span class="em-badge {{ $status }}">{{ ucfirst($status) }}</span>
        </div>
        <div class="portal-review-body">
            <div>
                <section class="em-card em-fields">
                    <div class="em-row">
                        <x-employer.logo :company="$company"/>
                        <div>
                            <h2>{{ $company->name }}</h2>
                            @if ($company->business_type)<p>{{ $company->business_type->label() }}</p>@endif
                        </div>
                    </div>
                    @if ($company->cover_path)
                        <img class="aspect-[4/1] w-full rounded-lg object-cover" src="{{ $company->coverUrl() }}" alt="Company cover">
                    @endif
                    <div class="em-pair">
                        <div>
                            <strong>Account owner</strong>
                            @can('users.view')
                                <p><a class="em-link" href="{{ route('admin.users.show', $company->user) }}">{{ $company->user->name }} →</a></p>
                            @else
                                <p>{{ $company->user->name }}</p>
                            @endcan
                            <p>{{ $company->user->email }}</p>
                        </div>
                        <div>
                            <strong>Contact details</strong>
                            <p>{{ $company->phone ?? 'No phone provided' }}</p>
                            <p>{{ $company->address }}</p>
                            @if ($company->zip_code)
                                <p>{{ $company->city }}, {{ $company->state_code }} {{ $company->zip_code }}</p>
                            @endif
                        </div>
                    </div>
                    @if ($company->website)
                        <div>
                            <strong>Company website</strong>
                            <p><a class="em-link" target="_blank" rel="noopener noreferrer" href="{{ $company->website }}">{{ $company->website }} ↗</a></p>
                        </div>
                    @endif
                    <div>
                        <strong>About the company</strong>
                        <p class="whitespace-pre-line">{{ $company->description ?? 'No company description provided.' }}</p>
                    </div>
                    @foreach (['culture' => 'Workplace culture', 'benefits' => 'Benefits', 'career_growth' => 'Career growth'] as $field => $label)
                        @if ($company->$field)
                            <div>
                                <strong>{{ $label }}</strong>
                                <p class="whitespace-pre-line">{{ $company->$field }}</p>
                            </div>
                        @endif
                    @endforeach
                    <div>
                        <strong>Career page</strong>
                        <p>{{ $company->keep_careers_live ? 'Public between openings after approval' : 'Visible with public openings only' }}</p>
                        @foreach ($company->career_locations ?? [] as $site)
                            <p>{{ $site['name'] }} · {{ $site['city'] }}, {{ $site['state'] }}</p>
                        @endforeach
                    </div>
                    <x-workplace-profiles :profiles="App\Support\WorkplaceProfile::profiles($company)"/>
                    @if ($video = App\Services\CareerMedia::canonical($company->career_video))
                        <a class="em-link" target="_blank" rel="noopener noreferrer" href="{{ $video }}">Review introduction video ↗</a>
                    @endif
                    @if ($company->career_photos)
                        <div class="grid gap-4 sm:grid-cols-2">
                            @foreach ($company->career_photos as $photo)
                                <figure>
                                    <img class="w-full rounded-lg" src="{{ route('admin.companies.photo', [$company, $photo['id']]) }}" alt="{{ $photo['caption'] }}">
                                    <figcaption class="mt-2 text-sm">
                                        {{ $photo['caption'] }}
                                        @if ($siteName = App\Support\WorkplaceProfile::photoLabel($company, $photo))
                                            <strong class="block">{{ $siteName }}</strong>
                                        @endif
                                    </figcaption>
                                </figure>
                            @endforeach
                        </div>
                    @endif
                    @if ($publicProfile)
                        <a class="em-link" href="{{ $company->publicUrl() }}">View public profile ↗</a>
                    @endif
                </section>
            </div>
            <aside>
                @can('employers.update')
                    @if ($company->user_id !== auth()->id() && $status !== 'rejected')
                        <section class="em-card em-fields">
                            <h2>Company decision</h2>
                            @if ($status === 'pending')
                                <p>Approval restores any unexpired published jobs. New submissions still need job review.</p>
                                <x-admin.decision :subject="$company->name" :url="$url" :version="$version" action="approve" label="Approve company"/>
                                <hr>
                                <x-admin.decision :subject="$company->name" :url="$url" :version="$version" action="reject" label="Request company changes" :feedback="true"/>
                            @elseif ($status === 'active')
                                <p>Suspending a company hides its jobs and blocks profile edits and new listings. Existing terms keep running.</p>
                                <x-admin.decision :subject="$company->name" :url="$url" :version="$version" action="suspend" label="Suspend company" :feedback="true"/>
                            @elseif ($status === 'suspended')
                                <p>Reinstating this company restores any published jobs that haven’t expired.</p>
                                <x-admin.decision :subject="$company->name" :url="$url" :version="$version" action="reinstate" label="Reinstate company"/>
                            @endif
                        </section>
                    @endif
                @endcan
                @if ($status === 'rejected')
                    <div class="message">Waiting for the employer to correct and resubmit the company profile.</div>
                @endif
            </aside>
        </div>
        @isset($jobs)
            <h2 class="mb-4">Company jobs</h2>
            <x-admin.listings :jobs="$jobs" empty="No jobs submitted yet."/>
            {{ $jobs->links() }}
        @endisset
        <x-admin.history :reviews="$reviews"/>
        <a class="em-link" href="{{ route('admin.companies.index') }}">All companies →</a>
    </div>
</x-employer.layout>

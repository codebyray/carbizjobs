@php
    $cancelled = (bool) $event->cancelled_at;
    $title = ($cancelled ? 'Cancelled · ' : '').$event->title.' · '.$company->name.' · '.$event->location();
    $description = $cancelled ? 'This hiring event has been cancelled.' : Str::limit(Str::squish($event->description), 160);
    $start = $event->starts_at->setTimezone($event->timezone);
    $online = $event->format === 'virtual';
    $image = $company->coverUrl() ?: asset('images/automotive.webp');
@endphp
<x-board.layout>
    <x-slot:head>
        <x-board.meta :title="$title" :description="$description" :canonical="$event->publicUrl()" :indexable="!$preview && !$cancelled" :image="$image"/>
        @unless ($preview || $cancelled)
            @php
                $schema = [
                    '@context' => 'https://schema.org', '@type' => 'Event', 'name' => $event->title,
                    'description' => $event->description, 'url' => $event->publicUrl(), 'image' => $image,
                    'startDate' => $start->toAtomString(), 'endDate' => $event->ends_at->setTimezone($event->timezone)->toAtomString(),
                    'eventStatus' => 'https://schema.org/EventScheduled',
                    'eventAttendanceMode' => 'https://schema.org/'.($online ? 'OnlineEventAttendanceMode' : 'OfflineEventAttendanceMode'),
                    'organizer' => ['@type' => 'Organization', 'name' => $company->name] + ($careers ? ['url' => $company->publicUrl()] : []),
                    'location' => $online ? ['@type' => 'VirtualLocation', 'url' => $event->publicUrl()] : [
                        '@type' => 'Place', 'name' => $event->venue,
                        'address' => ['@type' => 'PostalAddress', 'streetAddress' => $event->address, 'addressLocality' => $event->city,
                            'addressRegion' => $event->state_code, 'postalCode' => $event->zip_code, 'addressCountry' => 'US'],
                    ],
                ];
            @endphp
            <script type="application/ld+json">{!! Illuminate\Support\Js::encode($schema) !!}</script>
        @endunless
    </x-slot:head>
    <main class="careers wrap-anywhere">
        @if ($preview)
            <div class="board-wrap careers-preview">
                <a class="board-clear" href="{{ route('employer.events.show', $event) }}">← Back to event</a>
                <span>Private preview · {{ $event->status() }}</span>
            </div>
        @endif
        @unless ($preview)
            <div class="board-wrap py-3"><a class="board-clear" href="{{ route('events.index') }}">← All hiring events</a></div>
        @endunless
        <header class="careers-banner">
            <img class="careers-cover" src="{{ $image }}" alt="" fetchpriority="high">
            <div class="board-wrap">
                <x-employer.logo :company="$company"/>
                <div class="careers-identity">
                    <div class="careers-eyebrow">{{ $cancelled ? 'Cancelled' : ($event->visit_type ? $event->visitLabel() : ($online ? 'Virtual hiring event' : 'In-person hiring event')) }}</div>
                    <h1>{{ $event->title }}</h1>
                    <div class="careers-facts">
                        @if ($careers)<a href="{{ $company->publicUrl() }}">{{ $company->name }} ↗</a>@else<span>{{ $company->name }}</span>@endif
                        <span><flux:icon.calendar-days class="size-4"/> {{ $start->format('l, F j, Y') }}</span>
                        @unless ($cancelled)<span><flux:icon.map-pin class="size-4"/> {{ $event->location() }}</span>@endunless
                    </div>
                </div>
            </div>
        </header>
        <x-employer-trust :trust="$trust" :report-slug="$preview ? null : $company->profile_slug"/>
        <div class="board-wrap careers-body">
            @if ($cancelled)
                <section class="careers-empty">
                    <h2>This hiring event has been cancelled</h2>
                    <a class="board-button mt-4" href="{{ route('jobs.index') }}">Browse jobs <flux:icon.arrow-right class="size-4"/></a>
                </section>
            @else
                <div class="careers-info min-w-0">
                    <section>
                        <h2>What to expect</h2>
                        <p>{{ $event->description }}</p>
                        @if ($event->visit_type)
                            <h2>Visitor requirements</h2>
                            <p class="whitespace-pre-line">{{ $event->visitor_requirements }}</p>
                        @endif
                        <h2>How to attend</h2>
                        <p>{{ $event->instructions }}</p>
                    </section>
                    @if ($jobs->isNotEmpty())
                        <div>
                            <h2>Open positions at {{ $company->name }}</h2>
                            @foreach ($jobs as $job)
                                <a class="careers-opening" href="{{ $job->publicUrl($preview ? null : 'event') }}">
                                    <div>
                                        <h3>{{ $job->title }}</h3>
                                        <div class="careers-facts">
                                            <span><flux:icon.map-pin class="size-4"/> {{ $job->city ? $job->city.', '.$job->state_code : 'Remote' }}</span>
                                            <span><flux:icon.briefcase class="size-4"/> {{ $job->employmentType->name }}</span>
                                        </div>
                                        @if ($pay = $job->payLabel())<span class="careers-pay">{{ $pay }}</span>@endif
                                    </div>
                                    <flux:icon.arrow-right class="size-5 text-blue-600"/>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
                <aside class="careers-info min-w-0 max-[880px]:order-first">
                    <section class="grid gap-5">
                        <div class="flex items-center gap-4">
                            <div class="shrink-0 overflow-hidden rounded-xl border border-blue-100 text-center">
                                <div class="bg-blue-700 px-4 py-1 text-xs font-bold tracking-widest text-white uppercase">{{ $start->format('M') }}</div>
                                <div class="py-1 text-2xl font-bold">{{ $start->format('j') }}</div>
                            </div>
                            <strong><time datetime="{{ $start->toAtomString() }}">{{ $event->schedule() }}</time></strong>
                        </div>
                        <div class="flex items-start gap-3 border-t border-slate-200 pt-5">
                            <flux:icon :icon="$online ? 'video-camera' : 'map-pin'" class="mt-1 size-5 text-blue-600"/>
                            <div><strong>{{ $event->venue ?? 'Virtual event' }}</strong>
                                @if (!$online)<p>{{ $event->address }}<br>{{ $event->location() }} {{ $event->zip_code }}</p>@endif
                            </div>
                        </div>
                        @if ($event->visit_type)
                            <div class="rounded-xl bg-blue-50 p-4 text-sm text-blue-950">
                                <strong>{{ $event->visitLabel() }}</strong>
                                <p class="mt-1">Each visitor needs a reservation. Visiting does not submit a job application.</p>
                            </div>
                        @elseif ($event->capacity)
                            <div class="flex items-center gap-3"><flux:icon.users class="size-5 text-blue-600"/> Capacity of {{ number_format($event->capacity) }}</div>
                        @endif
                        @if ($event->accept_rsvps)
                            @php($registered = !$preview && auth()->check() && $event->registrations()->where('user_id', auth()->id())->where('status','!=','cancelled')->exists())
                            @if ($event->registrationClosed())
                                <strong>Registration closed</strong>
                            @else
                                <p class="text-sm">Register by {{ ($event->registration_closes_at ?? $event->starts_at)->setTimezone($event->timezone)->format('M j, Y · g:i A T') }}</p>
                                @if ($event->slots()->exists())<p class="text-sm">Optional interview times are available to confirmed attendees while slots last.</p>@endif
                            @endif
                            @if (!$preview && ($registered || !$event->registrationClosed()))
                                @if (auth()->guest() || auth()->user()->can('candidate-portal'))
                                    <a class="board-button justify-center" href="{{ route('candidate.events.show', $event) }}">
                                        <flux:icon.calendar-days class="size-5"/>
                                        @if ($event->visit_type)
                                            {{ $registered ? 'Manage reservation' : (auth()->guest() ? 'Sign in to '.lcfirst($event->registrationLabel()) : $event->registrationLabel()) }}
                                        @else
                                            {{ $registered ? 'Manage RSVP' : (auth()->guest() ? 'Sign in to '.($event->full() ? 'join waitlist' : 'RSVP') : $event->registrationLabel()) }}
                                        @endif
                                    </a>
                                @else
                                    <p class="text-sm">A candidate account is required to RSVP.</p>
                                @endif
                            @endif
                        @elseif ($event->registration_url || $event->registration_closes_at)
                            @if ($event->registrationClosed())
                                <strong>Registration closed</strong>
                            @else
                                <p class="text-sm">Register by {{ ($event->registration_closes_at ?? $event->starts_at)->setTimezone($event->timezone)->format('M j, Y · g:i A T') }}</p>
                                @if ($event->registration_url)
                                    <a class="board-button justify-center" href="{{ $event->registration_url }}" target="_blank" rel="noopener noreferrer nofollow">Register with employer <flux:icon.arrow-up-right class="size-4"/></a>
                                @endif
                            @endif
                        @endif
                    </section>
                </aside>
            @endif
        </div>
    </main>
</x-board.layout>

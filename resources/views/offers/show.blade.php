@php($state = $letter->state())
<x-employer.layout title="Job offer">
    <div class="em-heading">
        <a class="em-link" href="{{ route('offers.index') }}">← Job offers</a>
        @if ($letter->newHire?->candidate_withdrew_at)
            <span class="em-badge rejected">Withdrew before starting</span>
        @elseif ($letter->newHire?->started())
            <span class="em-badge active">Start confirmed</span>
        @else
            @include('offers.status')
        @endif
    </div>
    <div class="offer-grid">
        @include('offers.letter')
        <aside>
            <section class="em-card em-fields">
                <h2><flux:icon.document-check class="size-5"/> Offer status</h2>
                @unless ($letter->hired_at)
                    @include('offers.deadline')
                @endunless
                @if ($letter->superseded_at)
                    @if ($letter->resolved_at)
                        <strong>{{ ucfirst($letter->status) }} · {{ $letter->resolved_at->setTimezone($letter->terms['fields']['zone'])->format('M j, Y · g:i A T') }}</strong>
                    @endif
                    <p>Replaced {{ $letter->superseded_at->setTimezone($letter->terms['fields']['zone'])->format('M j, Y · g:i A T') }}. Only the current version can receive a response.</p>
                    <a class="em-btn primary" href="{{ route('offers.show', $history->first()) }}">View current offer</a>
                @else
                    @if ($state === 'pending')
                        <p>{{ $owner ? 'Waiting for '.$letter->terms['candidate'].' to respond.' : 'Review the terms before responding. Your decision is final for this offer.' }}</p>
                        @can('applications.own.update')
                            @foreach (($owner ? ['withdraw' => 'Withdraw offer'] : ['accept' => 'Accept offer', 'decline' => 'Decline offer']) as $action => $label)
                                <form method="post" action="{{ route('offers.respond', $letter) }}"
                                    data-confirm="{{ $label }} for {{ $letter->terms['title'] }} at {{ $letter->terms['company'] }}? {{ $owner ? 'The candidate will no longer be able to accept this version.' : 'The employer will see your decision. You cannot change this response.' }}">
                                    @csrf @method('PATCH')
                                    <input name="action" type="hidden" value="{{ $action }}">
                                    <button @class(['em-btn', $action === 'accept' ? 'primary' : 'danger'])>
                                        <flux:icon :icon="$action === 'accept' ? 'check' : 'x-mark'" class="size-4"/> {{ $label }}
                                    </button>
                                </form>
                            @endforeach
                        @endcan
                    @elseif ($state === 'expired')
                        <p>The response deadline has passed.</p>
                    @else
                        <strong>{{ ucfirst($letter->status) }} · {{ $letter->resolved_at->setTimezone($letter->terms['fields']['zone'])->format('M j, Y · g:i A T') }}</strong>
                    @endif
                    @if ($letter->hired_at)
                        <a class="em-btn primary" href="{{ route('hires.show', $letter) }}"><flux:icon.clipboard-document-check class="size-4"/> Open new hire workspace</a>
                        <p>Hire confirmed {{ $letter->hired_at->setTimezone($letter->terms['fields']['zone'])->format('M j, Y · g:i A T') }}.</p>
                        @if ($owner)
                            <p>{{ $letter->closed_listing ? 'Listing closed at confirmation.' : 'Listing left unchanged.' }} {{ $letter->other_decisions }} other {{ Str::plural('application', $letter->other_decisions) }} marked not selected.</p>
                            <a class="em-btn" href="{{ route('employer.analytics.recruiting', ['listing' => $letter->job_listing_id]) }}"><flux:icon.chart-bar class="size-4"/> Recruiting analytics</a>
                        @endif
                    @endif
                    @if ($owner && $letter->canRevise() && auth()->user()->can('applications.own.update'))
                        <a class="em-btn" href="{{ route('offers.create', ['revision', $letter]) }}"><flux:icon.pencil-square class="size-4"/> Revise offer</a>
                    @endif
                @endif
                @if ($letter->application_submission_id)
                    <a class="em-link" href="{{ $owner ? route('employer.applicants.index', ['application' => $letter->application_submission_id]) : route('candidate.submissions.show', $letter->application_submission_id) }}">View application →</a>
                @endif
            </section>
            @if (!$owner && !$letter->superseded_at && in_array($state, ['pending', 'accepted', 'hired'], true) && auth()->user()->can(['candidate-portal', 'applications.own.update']))
                <section class="em-card em-fields">
                    <h2><flux:icon.scale class="size-5"/> Compare privately</h2>
                    <p>Estimate pay, benefits and commute costs. Adding this offer won’t send a response.</p>
                    <form method="post" action="{{ route('offers.compare.letter') }}">
                        @csrf
                        <input type="hidden" name="offer_id" value="{{ $letter->id }}">
                        <button class="em-btn primary"><flux:icon.plus class="size-4"/> Add to comparison</button>
                    </form>
                </section>
            @endif
            @if ($review)
                @include('offers.hire')
            @endif
            <nav class="em-card em-fields" aria-label="Offer history">
                <h2><flux:icon.clock class="size-5"/> Version history</h2>
                @foreach ($history as $version)
                    <a class="offer-version" href="{{ route('offers.show', $version) }}" @if ($version->is($letter)) aria-current="page" @endif>
                        <div>
                            <strong>Version {{ $version->revision }}</strong>
                            <small>{{ $version->created_at->setTimezone($letter->terms['fields']['zone'])->format('M j, Y') }}</small>
                        </div>
                        @include('offers.status', ['state' => $version->state()])
                    </a>
                @endforeach
            </nav>
        </aside>
    </div>
</x-employer.layout>

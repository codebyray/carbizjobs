<x-employer.layout title="Hiring ratings">
    <a class="em-link" href="{{ route('employer.companies.index') }}">← Companies</a>
    <div class="em-heading">
        <div>
            <h1>Hiring ratings</h1>
            <p>{{ $company->name }}</p>
        </div>
        <a class="em-btn primary" href="{{ route('employer.analytics.reputation', ['company'=>$company->id]) }}"><flux:icon.chart-bar class="size-4"/> Reputation analytics</a>
        <x-hiring-concern :company-id="$company->id" :name="$company->name" :owner="true"/>
        @if ($profile && $company->showsCareerLink())
            <a class="em-btn" href="{{ $company->publicUrl() }}#hiring-ratings">View public ratings <flux:icon.arrow-up-right class="size-4"/></a>
        @endif
    </div>
    @if (! $profile)
        <div class="em-card em-fields">
            <h2>No published hiring ratings yet</h2>
            <p>Ratings appear after at least {{ \App\Models\EmployerReputation::MINIMUM }} different candidates opt in and staff approve the results. You can then see recommendations and post a company response.</p>
            <p>In the meantime, give each applicant a clear next step and a date for the next update.</p>
        </div>
    @else
        @php
            $draft = $profile->response_draft;
            $message = old('version') === $profile->responseToken() ? old('message') : null;
            $message ??= $draft['body'] ?? $profile->published_response['body'] ?? '';
            $url = route('employer.companies.ratings.update', $company);
        @endphp
        <div class="hiring-workspace">
            <x-employer-reputation :summary="$profile->summary()"/>
            <aside class="em-card em-fields hiring-tips">
                <div>
                    <div class="em-kicker">Private · Company owner</div>
                    <h2>Improvement recommendations</h2>
                </div>
                <p class="text-sm">Based on published category scores below 4/5 and topics selected by at least {{ \App\Models\EmployerReputation::MINIMUM }} candidates who opted in. Individual answers stay private.</p>
                @if ($tips)
                    <ul>
                        @foreach ($tips as $tip)
                            <li>
                                <span>{{ $tip['reason'] }}</span>
                                <strong>{{ $tip['title'] }}</strong>
                                <p class="text-sm">{{ $tip['tip'] }}</p>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p>No recurring themes or low category ratings to address right now.</p>
                @endif
            </aside>
            <section class="em-card em-fields" aria-label="Company response">
                <div>
                    <div class="em-kicker">Public after staff review</div>
                    <h2>Company response</h2>
                </div>
                @if ($profile->response_pending)
                    <div class="em-row"><span class="em-badge pending">Awaiting review</span> Editing your reply replaces the pending version.</div>
                @elseif (isset($draft['reason']))
                    <div class="hiring-reply"><strong>Changes requested</strong><p>{{ $draft['reason'] }}</p></div>
                @endif
                <p>Describe one change your team is making. Respond to the hiring experience as a whole. Leave out names, individual cases, contact details and links. Never pressure candidates to change their feedback or retaliate against them.</p>
                @if ($profile->published_response)
                    <p>Your current response stays public until staff approve a replacement or you remove it.</p>
                @endif
                <form class="grid gap-4" method="POST" action="{{ $url }}">
                    @csrf
                    <input type="hidden" name="version" value="{{ $profile->responseToken() }}">
                    <label>Response from {{ $company->name }}
                        <textarea name="message" rows="6" minlength="30" maxlength="800" required aria-describedby="response-help">{{ is_string($message) ? $message : '' }}</textarea>
                        <small id="response-help">30–800 characters</small>
                    </label>
                    <label class="em-check"><input name="acknowledge" type="checkbox" value="1" required> I’m authorized to speak for this company and have left out identifying details.</label>
                    <button class="em-btn primary" name="action" value="submit"><flux:icon.paper-airplane class="size-4"/> Send for review</button>
                </form>
                @if ($draft || $profile->published_response)
                    <form class="em-row" method="POST" action="{{ $url }}" data-confirm="{{ $company->name }}">
                        @csrf
                        <input type="hidden" name="version" value="{{ $profile->responseToken() }}">
                        @if ($draft)
                            <button class="em-btn compact" name="action" value="withdraw">Withdraw draft</button>
                        @endif
                        @if ($profile->published_response)
                            <button class="em-btn danger compact" name="action" value="remove">Remove public response</button>
                        @endif
                    </form>
                @endif
            </section>
        </div>
    @endif
</x-employer.layout>

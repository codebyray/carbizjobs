<x-employer.layout :title="$interview ? 'Invite to interview' : 'Message applicants'">
    @php
        $amount = $entries->count();
        $options = collect($choices)->map(fn ($type) => ['name' => $type->label(), 'kind' => $type->value, 'body' => $type->message()])
            ->concat($templates->map(fn ($template) => ['name' => 'Saved · '.$template->name, 'kind' => $template->kind->value, 'body' => $template->body]));
        $decision = ($draft['kind'] ?? '') === 'rejection';
    @endphp
    <div class="em-editor" x-data="{ reviewing: @js(isset($preview)) }">
        <a class="em-link" href="{{ route('employer.applicants.index', $amount === 1 ? ['application' => $entries->first()->id] : []) }}">← Applicants</a>
        <div class="em-heading">
            <div>
                @if ($interview)
                    <h1 x-text="reviewing ? 'Review interview invitation' : 'Invite to interview'">Invite to interview</h1>
                    <p>Choose the interview format and send an invitation. Once the candidate accepts, select Schedule interview to offer times.</p>
                @else
                    <h1 x-text="reviewing ? 'Review updates' : 'Message applicants'">Message applicants</h1>
                @endif
                <p>{{ $amount }} {{ Str::plural('application', $amount) }} · Each message is private to that application.</p>
            </div>
        </div>
        @isset($preview)
            <div x-show="reviewing">
                <div class="em-card em-fields">
                    <h2>{{ \App\Enums\ApplicationTemplate::from($draft['kind'])->label() }}</h2>
                    <p>{{ $decision ? 'This closes each selected application as not selected. You cannot undo this decision.' : 'Sending marks each application reviewed. Check every message below before sending.' }}</p>
                    @foreach ($entries as $entry)
                        <article class="application-message">
                            <strong>{{ $entry->applicant['name'] }} · #{{ $entry->id }}</strong>
                            <p>{{ $entry->job_title }} · {{ $entry->company_name }}</p>
                            <div class="mt-3 whitespace-pre-line">{{ $messages[$entry->id] }}</div>
                            @if ($draft['next_steps'] ?? null)
                                <p class="mt-3 whitespace-pre-line"><strong>Next steps</strong> · {{ $draft['next_steps'] }}</p>
                            @endif
                            @if ($draft['expected_response_on'] ?? null)
                                <p class="mt-2"><strong>Expected response by</strong> {{ \Carbon\CarbonImmutable::parse($draft['expected_response_on'])->format('M j, Y') }}</p>
                            @endif
                        </article>
                    @endforeach
                    <form class="em-row" method="POST" action="{{ route('employer.applicants.send') }}"
                        data-confirm="{{ $interview ? 'Send this interview invitation?' : 'Send '.$amount.' private '.Str::plural('update', $amount).'?' }} {{ $decision ? 'This is a final rejection for each selected application.' : 'These messages cannot be recalled.' }}">
                        @csrf
                        <input type="hidden" name="communication_preview" value="{{ $preview }}"/>
                        <input type="hidden" name="confirmed" value="1"/>
                        <button type="button" class="em-btn" @click="reviewing = false"><flux:icon.pencil-square class="size-4"/> Edit message</button>
                        <button class="em-btn {{ $decision ? 'danger' : 'primary' }}">
                            <flux:icon.paper-airplane class="size-4"/> {{ $interview ? 'Send interview invitation' : 'Send '.$amount.' '.Str::plural($decision ? 'rejection' : 'update', $amount) }}
                        </button>
                    </form>
                    <small>Preview expires in 15 minutes. If a selection changes, no messages will be sent.</small>
                </div>
            </div>
        @endisset
        <form x-show="!reviewing" x-cloak class="em-card em-fields" method="POST" action="{{ route('employer.applicants.preview') }}"
            x-data="{ options: @js($options), kind: @js($draft['kind'] ?? ''), body: @js($draft['communication_body'] ?? '') }">
            @csrf
            @if ($interview)<input type="hidden" name="interview" value="1">@endif
            <div>
                <h2>{{ $interview ? 'Candidate' : 'Recipients' }}</h2>
                @foreach ($entries as $entry)
                    <input type="hidden" name="applications[]" value="{{ $entry->id }}"/>
                    <p class="mt-2 text-sm"><strong>{{ $entry->applicant['name'] }}</strong> · {{ $entry->job_title }} · {{ $entry->company_name }} · #{{ $entry->id }}</p>
                @endforeach
            </div>
            @if (count($choices) === 1)
                <p>An invitation or question is already open for a selection. Only a final decision is available for this group.</p>
            @endif
            <label>{{ $interview ? 'Interview format' : 'Message template' }}
                <select name="choice" @change="if ($el.value !== '') { kind = options[$el.value].kind; body = options[$el.value].body }" :required="!kind">
                    <option value="">{{ $draft ? 'Keep current message' : ($interview ? 'Choose interview format' : 'Choose a template') }}</option>
                    @foreach ($options as $option)
                        <option value="{{ $loop->index }}">{{ $option['name'] }}</option>
                    @endforeach
                </select>
            </label>
            <input type="hidden" name="kind" x-model="kind"/>
            <p x-show="kind" class="text-sm" x-text="options.find(option => option.kind === kind)?.name"></p>
            <label>Message to candidate
                <textarea name="communication_body" rows="7" required minlength="10" maxlength="2000" x-model="body"></textarea>
                @include('employer.communications.hint')
            </label>
            <p x-show="kind === 'question'">The candidate can reply once from their application. Ask only for job-related details.</p>
            <fieldset x-show="kind !== 'rejection'" :disabled="kind === 'rejection'" class="grid min-w-0 gap-4">
                <label>Next steps (optional)
                    <textarea name="next_steps" rows="3" maxlength="500" placeholder="We’ll call to arrange a shop visit.">{{ $draft['next_steps'] ?? '' }}</textarea>
                    <small>Shown on each candidate’s timeline. Use the same instructions for everyone in this update.</small>
                </label>
                <label>Expected response by (optional)
                    <input type="date" name="expected_response_on" min="{{ now('America/New_York')->toDateString() }}" value="{{ $draft['expected_response_on'] ?? '' }}"/>
                    <small>When you expect to follow up, in Eastern time. This estimate is separate from your private recruiting deadlines.</small>
                </label>
            </fieldset>
            <p x-show="kind === 'rejection'" class="font-bold text-[var(--danger)]">A rejection is final and cannot be undone.</p>
            <div class="em-row">
                <button class="em-btn primary" :disabled="!kind || body.trim().length < 10"><flux:icon.eye class="size-4"/> {{ $interview ? 'Preview invitation' : 'Preview messages' }}</button>
                <a class="em-link" href="{{ route('employer.applicants.templates') }}">Manage templates →</a>
            </div>
        </form>
    </div>
</x-employer.layout>

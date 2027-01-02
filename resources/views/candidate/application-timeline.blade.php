<section class="em-card submission-panel" aria-labelledby="application-timeline">
    <header class="em-row">
        <h2 id="application-timeline"><flux:icon.clock class="size-5"/> Application timeline</h2>
        @if ($appointment?->isScheduled() && auth()->user()->can('use-interviews'))
            @include('interviews.prepare-link', ['meeting' => $appointment])
        @elseif ($appointment?->canRecord() && auth()->user()->can('use-interviews'))
            @include('interviews.follow-up-link', ['meeting' => $appointment])
        @endif
    </header>
    <div class="submission-body">
        <p class="text-sm text-[var(--muted)]">Newest first · Only shared updates and application milestones appear here. Private hiring notes and evaluations stay with the employer.</p>
        <ol class="application-timeline">
            @foreach ($timeline as $event)
                @php($update = $event['update'] ?? null)
                <li @if ($canAnswer && $update === $last) id="application-answer" class="scroll-mt-24" @endif>
                    <span class="timeline-marker"><flux:icon :icon="$event['icon']" class="size-4"/></span>
                    <div>
                        <div class="timeline-meta">
                            <strong>{{ $event['source'] }}</strong>
                            <time datetime="{{ $event['at']->toAtomString() }}">{{ $event['at']->format('M j, Y · g:i A T') }}</time>
                        </div>
                        <h3>{{ $event['title'] }}</h3>
                        @if ($event['body'])
                            <p class="whitespace-pre-line">{{ $event['body'] }}</p>
                        @endif
                        @if ($update)
                            <x-recruitment-safety :text="trim($event['body'].' '.($update !== $guidance ? $update->next_steps : ''))"/>
                        @endif
                        @if ($update && $update !== $guidance)
                            @if ($update->next_steps)
                                <p class="whitespace-pre-line"><strong>Next steps shared then</strong> · {{ $update->next_steps }}</p>
                            @endif
                            @if ($update->expected_response_on)
                                <p>Original response estimate · {{ $update->expected_response_on->format('M j, Y') }}</p>
                            @endif
                        @endif
                        @if ($canAnswer && $update === $last)
                            <form class="em-fields" method="POST" action="{{ route('candidate.submissions.answer', [$submission, $last]) }}"
                                data-confirm="Send this reply to the listing owner? You can only answer this request once.">
                                @csrf
                                <label>Your reply
                                    <textarea name="candidate_answer" required rows="4" maxlength="2000"></textarea>
                                    <small>Only the listing owner can read your reply. Leave out sensitive personal and financial details.</small>
                                </label>
                                <button class="em-btn primary"><flux:icon.paper-airplane class="size-4"/> Send reply</button>
                            </form>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    </div>
</section>

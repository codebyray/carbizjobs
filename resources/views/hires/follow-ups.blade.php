@php
    $myRole = $owner ? 'employer' : 'candidate';
    $today = now($zone)->startOfDay();
    $items = $hire->follow_ups ?? [];
@endphp
<section id="follow-ups" class="em-card scroll-mt-28">
    <header class="portal-section-title">
        <h2><flux:icon.chat-bubble-left-right class="size-5"/> Optional follow-ups</h2>
    </header>
    <div class="offer-body">
        <p>Each of you can share a quick update after the first week and month. Your reminders are private. Responses are visible to both of you.</p>
        @foreach (\App\Models\NewHire::FOLLOW_UP_DAYS as $day)
            @php
                $due = $hire->startDay()->addDays($day);
                $mine = $items[$myRole][$day] ?? [];
                $enabled = $mine['remind'] ?? false;
            @endphp
            <article class="grid gap-3 rounded-xl bg-[var(--soft)] p-4">
                <h2>{{ $day }}-day follow-up · {{ $due->format('M j, Y') }}</h2>
                @foreach (['candidate' => 'Candidate', 'employer' => 'Employer'] as $role => $label)
                    @if (isset($items[$role][$day]['response']))
                        <p><strong>{{ $role === $myRole ? 'You' : $label }}</strong> · {{ \App\Models\NewHire::RESPONSES[$items[$role][$day]['response']] }}
                            <small>· {{ \Carbon\CarbonImmutable::parse($items[$role][$day]['at'])->setTimezone($zone)->format('M j, Y') }}</small>
                        </p>
                    @endif
                @endforeach
                @if (!isset($mine['response']) && $viewer->can('applications.own.update'))
                    @if ($today->lt($due))
                        <form method="post" action="{{ route('hires.outcome', $hire) }}"
                              data-confirm="{{ $enabled ? 'Turn off' : 'Request' }} your {{ $day }}-day reminder for this hire?">
                            @csrf @method('PATCH')
                            <input type="hidden" name="version" value="{{ $hire->version }}">
                            <input type="hidden" name="day" value="{{ $day }}">
                            <input type="hidden" name="action" value="{{ $enabled ? 'disable' : 'enable' }}">
                            <button class="em-btn compact {{ $enabled ? '' : 'primary' }}">
                                <flux:icon.bell class="size-4"/> {{ $enabled ? 'Turn off reminder' : 'Remind me' }} · Day {{ $day }}
                            </button>
                        </form>
                    @else
                        <p>How are things going?</p>
                        <div class="em-row">
                            @foreach (\App\Models\NewHire::RESPONSES as $key => $label)
                                <form method="post" action="{{ route('hires.outcome', $hire) }}"
                                      data-confirm="Share “{{ $label }}” for your {{ $day }}-day follow-up? This response is final.">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="version" value="{{ $hire->version }}">
                                    <input type="hidden" name="day" value="{{ $day }}">
                                    <input type="hidden" name="action" value="respond">
                                    <input type="hidden" name="response" value="{{ $key }}">
                                    <button class="em-btn compact {{ $loop->first ? 'primary' : '' }}">
                                        <flux:icon :icon="$loop->first ? 'check' : 'chat-bubble-left-right'" class="size-4"/> {{ $label }}
                                    </button>
                                </form>
                            @endforeach
                        </div>
                    @endif
                @endif
            </article>
        @endforeach
        <small>Reminders follow your <a class="em-link" href="{{ route('notifications.preferences') }}">new hire notification preferences</a>. Skipping a follow-up leaves your onboarding progress unchanged.</small>
    </div>
</section>

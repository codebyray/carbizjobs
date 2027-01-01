@props(['directory'])
@php
    use App\Enums\HiringStage;

    $tools = [
        'pipeline' => ['view-columns', 'Recruiting pipeline'],
        'apply' => ['document-text', 'Quick Apply'],
        'search' => ['magnifying-glass', 'Candidate search'],
        'messages' => ['chat-bubble-left-right', 'Private messages'],
        'interviews' => ['calendar-days', 'Interviews'],
        'analytics' => ['chart-bar', 'Analytics'],
    ];
    if (! $directory) {
        unset($tools['search']);
    }
@endphp

<section class="hiring-tour" id="hiring-tools" aria-labelledby="tour-title">
    <div class="board-wrap hiring-section">
        <h2 id="tour-title">From first contact to job offer</h2>
        <p>Explore the tools your team can use to fill a technician opening.</p>
        <div class="tour-layout">
            <fieldset>
                <legend class="sr-only">Choose a hiring tool to preview</legend>
                @foreach ($tools as $key => [$icon, $label])
                    <label>
                        <input class="sr-only" type="radio" name="tool" value="{{ $key }}" aria-controls="tour-{{ $key }}" @checked($loop->first)>
                        <flux:icon :icon="$icon" class="size-5"/>
                        {{ $label }}
                        <flux:icon.chevron-right class="size-4"/>
                    </label>
                @endforeach
            </fieldset>

            {{-- Fictional examples never load company or candidate records. --}}
            <div class="tour-window">
                <div class="tour-job">
                    <img src="{{ asset('images/demo/cbj-example-summit-motor-group.svg') }}" alt="" width="40" height="40">
                    <div>
                        <strong>Automotive Technician</strong>
                        <small>Summit Motor Group · Denver, CO</small>
                    </div>
                    <span>Example</span>
                </div>
                <div aria-live="polite" aria-atomic="true">
                    <section id="tour-pipeline" aria-label="Recruiting pipeline">
                        <div class="tour-board">
                            @foreach ([
                                [HiringStage::Shortlisted, [['JL', 'Jordan Lee', 'Review resume'], ['MC', 'Max Chen', 'Call tomorrow']]],
                                [HiringStage::Interviewing, [['AR', 'Alex Ruiz', 'Tue · 10 AM'], ['TS', 'Taylor Shaw', 'Thu · 2 PM']]],
                                [HiringStage::Offer, [['SC', 'Sam Cole', 'Awaiting reply']]],
                            ] as [$stage, $people])
                                <div>
                                    <h3>{{ $stage->label() }} <span>{{ count($people) }}</span></h3>
                                    @foreach ($people as [$initials, $name, $next])
                                        <div class="tour-person">
                                            <span aria-hidden="true">{{ $initials }}</span>
                                            <div><strong>{{ $name }}</strong><small>{{ $next }}</small></div>
                                        </div>
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                        <p>Move candidates between stages, assign follow-ups to recruiters and see who’s waiting on an offer.</p>
                    </section>

                    <section id="tour-apply" aria-label="Quick Apply">
                        <div class="tour-content">
                            <div class="tour-person">
                                <span aria-hidden="true">JL</span>
                                <div><strong>Jordan Lee</strong><small>Quick Apply · Resume attached</small></div>
                                <flux:icon.paper-clip class="size-5"/>
                            </div>
                            <div class="tour-answer">
                                <h3>Which diagnostic tools have you used?</h3>
                                <p>I use a scan tool and a digital multimeter daily to diagnose check engine lights and electrical faults.</p>
                            </div>
                        </div>
                        <p>Ask up to three job-specific questions. Review answers and resumes together, or send applicants to your own hiring site.</p>
                    </section>

                    @if ($directory)
                        <section id="tour-search" aria-label="Candidate search">
                            <div class="tour-content">
                                <div class="tour-query"><flux:icon.magnifying-glass class="size-4"/> Diagnostics <span>Denver, CO</span></div>
                                @foreach ([['AR', 'Alex Ruiz', 'Electrical diagnostics · Wiring'], ['MC', 'Max Chen', 'Engine diagnostics · Drivability']] as [$initials, $name, $skills])
                                    <div class="tour-person">
                                        <span aria-hidden="true">{{ $initials }}</span>
                                        <div><strong>{{ $name }}</strong><small>{{ $skills }}</small></div>
                                    </div>
                                @endforeach
                            </div>
                            <p>Find candidates who’ve chosen to appear in search. Approved employers can save profiles to a shortlist and request an introduction. <a href="{{ route('candidates.index') }}">Browse candidates →</a></p>
                        </section>
                    @endif

                    <section id="tour-messages" aria-label="Private messages">
                        <div class="tour-content">
                            <h3><flux:icon.check-circle class="size-5"/> Alex Ruiz accepted your contact request</h3>
                            <p>Hi Alex, our shop is adding a diagnostic bay. Are you looking for a weekday schedule?</p>
                            <p>Yes, I’m available Monday through Friday. Can we talk about the role?</p>
                        </div>
                        <p>Once a candidate accepts your introduction, you can talk privately about schedules, pay and the work they’d do.</p>
                    </section>

                    <section id="tour-interviews" aria-label="Interviews">
                        <div class="tour-content">
                            <h3><flux:icon.calendar-days class="size-5"/> Shop interview with Alex Ruiz</h3>
                            <div class="tour-times">
                                <div>Tuesday<strong>10 AM</strong><small><flux:icon.check class="size-4"/> Confirmed</small></div>
                                <div>Wednesday<strong>1 PM</strong></div>
                                <div>Thursday<strong>9 AM</strong></div>
                            </div>
                            <small>All times in Mountain Time</small>
                        </div>
                        <p>Offer specific times or let candidates book from your weekly availability. Check connected calendars for conflicts and record feedback on a scorecard.</p>
                    </section>

                    <section id="tour-analytics" aria-label="Analytics">
                        <div class="tour-content">
                            <dl>
                                <div><dt>Unique viewers</dt><dd>124</dd></div>
                                <div><dt>Saves</dt><dd>18</dd></div>
                                <div><dt>Applications</dt><dd>9</dd></div>
                            </dl>
                            <h3>Job views by day</h3>
                            @php($views = ['Mon' => 14, 'Tue' => 23, 'Wed' => 19, 'Thu' => 31, 'Fri' => 22, 'Sat' => 12, 'Sun' => 17])
                            <div class="tour-chart">
                                @foreach ($views as $day => $value)
                                    <div><strong>{{ $value }}</strong><span style="height: {{ round(60 * $value / max($views)) }}px"></span>{{ $day }}</div>
                                @endforeach
                            </div>
                        </div>
                        <p>Track views and saves for each listing. For Quick Apply jobs, see how many candidates start and submit an application.</p>
                    </section>
                </div>
            </div>
        </div>
    </div>
</section>

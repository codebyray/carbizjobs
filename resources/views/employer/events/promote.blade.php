<x-employer.layout title="Promote event">
    <a href="{{ route('employer.events.show',$event) }}" class="em-link">← Event details</a>
    <div class="em-heading">
        <div class="min-w-0 wrap-anywhere">
            <div class="em-kicker">{{ $event->company->name }}</div>
            <h1>{{ $event->title }}</h1>
            <p>{{ $event->schedule() }} · {{ $event->location() }}</p>
        </div>
        <div class="em-row">
            @if ($recipients)
                <a class="em-btn primary" href="#invite"><flux:icon.paper-airplane class="size-4"/> Invite candidates</a>
            @endif
            <a class="em-btn" href="{{ $event->publicUrl() }}" target="_blank" rel="noopener">View event ↗</a>
        </div>
    </div>

    @include('employer.sharing-kit')

    @if ($recipients)
        <section class="portal-section mb-5 scroll-mt-28" id="invite">
            <header class="portal-section-title">
                <h2><flux:icon.envelope class="size-5"/> Invite candidates</h2>
                <strong>{{ number_format($event->invitations()->count()) }} invited</strong>
            </header>
            <div class="em-fields p-5">
                <p>Only people who accepted contact from {{ $event->company->name }} or joined its talent community can be invited. Invitations do not reserve seats.</p>
                <nav class="em-tabs" aria-label="Invitation audience">
                    @foreach (['contacts'=>'Accepted contacts','community'=>'Talent community', 'interests'=>'Community introductions'] as $key=>$label)
                        <a href="{{ route('employer.events.promote',[$event,'audience'=>$key]) }}#invite" @if ($source === $key) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
                @if ($recipients->isEmpty())
                    <p>No eligible candidates left in this group. People already invited or registered are excluded.</p>
                @else
                    <form class="em-fields" x-data="{ selected: [] }" method="post" action="{{ route('employer.events.invite',$event) }}"
                        data-confirm="Invite the selected candidates to {{ $event->title }} on {{ $event->schedule() }}?" data-listings>
                        @csrf
                        <input type="hidden" name="revision" value="{{ $event->revision }}">
                        <input type="hidden" name="audience" value="{{ $source }}">
                        <fieldset>
                            <legend class="mb-3 text-sm font-semibold">Select up to five candidates <span class="ml-1 text-sm" aria-live="polite" x-text="selected.length + ' selected'"></span></legend>
                            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                @foreach ($recipients as $person)
                                    @php($name = $source === 'contacts' ? $person->profile->display_name : ($source === 'interests' ? $person->introduction['name'] : $person->applicant['name']))
                                    <label class="em-check cursor-pointer rounded-xl border border-[var(--stroke)] p-3 has-checked:border-[var(--action)]">
                                        <input type="checkbox" name="recipients[]" value="{{ $person->id }}" x-model="selected" :disabled="selected.length >= 5 && !selected.includes($el.value)" data-listing="{{ $name }}">
                                        <span class="min-w-0 wrap-anywhere">{{ $name }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                        <label>Personal note (optional)
                            <textarea name="message" rows="3" minlength="20" maxlength="500" placeholder="We’d love to introduce you to our service team and show you around the shop."></textarea>
                        </label>
                        <small>Your note appears in My events. Leave out links and contact information. The limit is {{ config('recruiting.hourly_limit') }} invitations per hour and {{ config('recruiting.daily_limit') }} per day across your companies.</small>
                        <div><button class="em-btn primary" :disabled="!selected.length"><flux:icon.paper-airplane class="size-4"/> Send invitations</button></div>
                    </form>
                    {{ $recipients->links() }}
                @endif
            </div>
        </section>
    @elseif ($event->registrationClosed())
        <p class="mb-4">Registration has closed. Invitations are unavailable.</p>
    @endif
    <section class="portal-section">
        <header class="portal-section-title"><h2><flux:icon.chart-bar class="size-5"/> Sharing activity</h2></header>
        <div class="overflow-x-auto">
            <table class="recruiting-stages">
                <thead><tr><th>Source</th><th>Visits</th>@if ($event->accept_rsvps)<th>Confirmed RSVPs</th>@endif</tr></thead>
                <tbody>
                    @foreach (\App\Models\HiringEvent::CHANNELS as $key=>$label)
                        <tr><th scope="row">{{ $label }}</th><td>{{ number_format($visits[$key] ?? 0) }}</td>
                            @if ($event->accept_rsvps)<td>{{ number_format($signups[$key] ?? 0) }}</td>@endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="recruiting-caption">Visits count once per source, browser session and UTC day. @if ($event->accept_rsvps)Confirmed RSVPs count toward the last sharing link used in the previous seven days.@endif</p>
    </section>
</x-employer.layout>

@php
    $title = $event->exists ? 'Edit event' : 'New hiring event';
    $format = old('format', $event->format) === 'virtual' ? 'virtual' : 'in_person';
@endphp
<x-employer.layout :title="$title">
    <div class="em-editor">
        <a class="em-link" href="{{ $event->exists ? route('employer.events.show', $event) : route('employer.events.index') }}">← Back to events</a>
        <div class="em-heading"><div><h1>{{ $title }}</h1><p>{{ $company->name }}</p></div></div>
        <form method="post" action="{{ $event->exists ? route('employer.events.update', [$company, $event]) : route('employer.events.store', $company) }}"
            x-data="{ format: '{{ $format }}', registration: @js(old('registration', $event->registration_url ? 'external' : (!$event->exists || $event->accept_rsvps ? 'native' : 'instructions'))) }" @if ($event->published_at) data-confirm="Save these changes to the public event page?" @endif>
            @csrf
            @if ($event->exists)
                @method('PUT')
                <input type="hidden" name="revision" value="{{ old('revision', $event->revision) }}">
            @endif
            <section class="em-card em-fields">
                <h2>Event details</h2>
                <label>Event title
                    <input name="title" value="{{ old('title', $event->title) }}" required maxlength="120" placeholder="Technician hiring day">
                </label>
                <label>What to expect
                    <textarea name="description" required maxlength="5000" rows="5" placeholder="Who should attend? What teams will be there?">{{ old('description', $event->description) }}</textarea>
                </label>
                <fieldset>
                    <legend class="em-label mb-2">Format</legend>
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach (['in_person' => 'In person', 'virtual' => 'Virtual'] as $key => $label)
                            <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-[var(--line)] p-4 has-checked:border-blue-500 has-checked:bg-blue-500/10">
                                <input class="m-0! size-4! p-0!" type="radio" name="format" value="{{ $key }}" x-model="format" @checked($key === $format)>
                                <flux:icon :icon="$key === 'virtual' ? 'video-camera' : 'map-pin'" class="size-5"/>{{ $label }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <fieldset x-show="format === 'in_person'" :disabled="format !== 'in_person'" class="grid gap-4">
                    <label>Venue<input name="venue" maxlength="120" required value="{{ old('venue', $event->venue ?? $company->name) }}"></label>
                    <div class="grid gap-4 sm:grid-cols-[2fr_1fr]">
                        <label>Street address<input name="address" required maxlength="180" value="{{ old('address', $event->address ?? $company->address) }}"></label>
                        <label>US ZIP code<input name="zip_code" required maxlength="5" inputmode="numeric" pattern="[0-9]{5}" value="{{ old('zip_code', $event->zip_code ?? $company->zip_code) }}"></label>
                    </div>
                    <small>The ZIP code sets the city and state. Check the location in the preview.</small>
                </fieldset>
                <label>How to attend
                    <textarea name="instructions" required rows="3" maxlength="1500" :placeholder="format === 'virtual' ? 'Describe how to get joining instructions.' : 'Include parking, check-in and what to bring.'">{{ old('instructions', $event->instructions) }}</textarea>
                </label>
                <small>These instructions will be public. Keep private meeting links and access codes out of your event details.</small>
            </section>
            <section class="em-card em-fields">
                <h2>Schedule &amp; attendance</h2>
                <label>Event time zone
                    <select name="timezone" required>
                        <option value="">Choose a time zone</option>
                        @foreach (\App\Support\UsTimeZones::options() as $zone => $label)
                            <option value="{{ $zone }}" @selected(old('timezone', $event->timezone) === $zone)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                @foreach (['starts_at' => 'Starts', 'ends_at' => 'Ends', 'registration_closes_at' => 'Registration closes'] as $key => $label)
                    <x-date-time :id="$key" :label="$label" :name="$key" :required="$key !== 'registration_closes_at'"
                        :value="old($key, $event->{$key}?->setTimezone($event->timezone)->format('Y-m-d\TH:i'))"/>
                @endforeach
                <small>Registration closes when the event starts unless you choose an earlier deadline.</small>
                <label>Capacity (optional)<input type="number" name="capacity" min="1" max="100000" placeholder="No set limit" value="{{ old('capacity', $event->capacity) }}"></label>
                <label>Registration
                    <select name="registration" x-model="registration">
                        <option value="native">Car Business Jobs RSVPs and waitlist</option>
                        <option value="external">External registration page</option>
                        <option value="instructions">Attendance instructions only</option>
                    </select>
                </label>
                <small x-show="registration === 'native'">When capacity is reached, candidates join a waitlist. You can add optional interview slots after saving. The schedule and venue lock once someone registers.</small>
                <label x-show="registration === 'external'">Public registration link<input :disabled="registration !== 'external'" required type="url" name="registration_url" maxlength="2048" placeholder="https://…" value="{{ old('registration_url', $event->registration_url) }}"></label>
                <small x-show="registration === 'external'">Use a public HTTPS signup page. Manage signups and enforce capacity with your registration provider.</small>
            </section>
            <section class="em-card em-fields">
                <h2>Open positions</h2>
                <p>Choose up to 50 public jobs from {{ $company->name }}. You can host an event without linking any jobs.</p>
                @if ($jobs->isNotEmpty())
                    <div class="grid max-h-80 gap-2 overflow-y-auto p-1">
                        @foreach ($jobs as $job)
                            <label class="em-check cursor-pointer rounded-lg border border-[var(--line)] p-3 has-checked:border-blue-500 has-checked:bg-blue-500/10">
                                <input type="checkbox" name="jobs[]" value="{{ $job->id }}" @checked(in_array($job->id, (array) old('jobs', session()->hasOldInput() ? [] : $selected)))>
                                <span>{{ $job->title }}<small class="block">{{ $job->city ? $job->city.', '.$job->state_code : 'Remote' }} · #{{ $job->id }}</small></span>
                            </label>
                        @endforeach
                    </div>
                @endif
            </section>
            <div class="em-footer justify-end">
                <button class="em-btn primary"><flux:icon.check class="size-4"/> {{ $event->published_at ? 'Save changes' : 'Save draft' }}</button>
            </div>
        </form>
    </div>
</x-employer.layout>

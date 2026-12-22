<x-employer.layout title="Schedule interview">
    <div class="em-editor">
        <a class="em-link" href="{{ $back }}">← {{ $contact ? 'Recruiting pipeline' : 'Application' }}</a>
        <div class="em-heading">
            <div>
                <h1>Schedule interview</h1>
                <p>{{ $name }} · {{ $position }} · {{ $company }}</p>
            </div>
        </div>
        @include('messages.pause', ['until'=>$paused])
        @unless ($paused)
            <form class="em-card em-fields iv-form" method="post" action="{{ $action }}"
                  data-confirm="Send {{ $name }} an interview invitation for {{ $position }} at {{ $company }}? They’ll see the position, company, meeting details and available times."
                  x-data="{ format: 'video' }" x-init="format = $refs.format.value">
                @csrf
                @if ($contact)
                    <input type="hidden" name="contact" value="{{ $contact->id }}">
                @endif
                @if ($previous)
                    <input type="hidden" name="previous" value="{{ $previous->id }}">
                @endif
                <div class="em-pair">
                    <label>Round {{ $round }}
                        <select name="round_type">
                            @foreach (\App\Models\Interview::TYPES as $key => $type)
                                <option value="{{ $key }}" @selected(old('round_type', $previous?->canRetry() ? $previous->round_type : 'general') === $key)>{{ $type }}</option>
                            @endforeach
                        </select>
                    </label>
                    @include('interviews.seats')
                </div>
                @if ($seats->isNotEmpty())
                    <p>Additional interviewers need candidate approval. They can see the confirmed time and meeting instructions only after approval.</p>
                @endif
                <div class="em-pair">
                    <label>Interview type
                        @if ($contact || ! $format)
                            <select name="format" x-ref="format" @change="format = $el.value; $refs.location.value = ''">
                                @foreach (\App\Models\Interview::FORMATS as $value=>$label)
                                    <option value="{{ $value }}" @selected(old('format') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        @else
                            <input type="hidden" name="format" x-ref="format" value="{{ $format }}">
                            <input type="text" readonly value="{{ \App\Models\Interview::FORMATS[$format] }}">
                        @endif
                    </label>
                    <label>Duration
                        <select name="duration">
                            @foreach (\App\Models\Interview::DURATIONS as $minutes)
                                <option value="{{ $minutes }}" @selected(old('duration',30) == $minutes)>{{ $minutes }} minutes</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <label>
                    <span x-text="format === 'video' ? 'Video meeting link (HTTPS)' : format === 'phone' ? 'Dial-in number and instructions' : 'Interview address and arrival instructions'">Meeting details</span>
                    <input x-ref="location" :type="format === 'video' ? 'url' : 'text'" name="location" maxlength="1000" required
                        value="{{ is_string(old('location')) ? old('location') : '' }}">
                </label>
                <label>Time zone
                    <select name="timezone" required x-init="const zone = Intl.DateTimeFormat().resolvedOptions().timeZone; if (!$el.value && Array.from($el.options).some(o => o.value === zone)) $el.value = zone">
                        <option value="">Select your time zone</option>
                        @foreach (\App\Services\InterviewTimes::zones() as $zone=>$name)
                            <option value="{{ $zone }}" @selected(old('timezone') === $zone)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                @include('interviews.times')
                <label>Private preparation notes
                    <textarea name="preparation" maxlength="4000" rows="3" placeholder="Questions or skills to cover">{{ is_string(old('preparation')) ? old('preparation') : '' }}</textarea>
                    <small>Only you can read these notes.</small>
                </label>
                @if ($contact)
                    <p class="iv-callout">The candidate will see the company and position, including for confidential listings. Your recruiting notes and pipeline stage stay private.</p>
                @else
                    <p class="iv-callout">They’ll see the employer name shown on their application and the details you enter here. They must confirm a time before it’s booked.</p>
                @endif
                <div class="em-row">
                    <button class="em-btn primary"><flux:icon.paper-airplane class="size-4"/> {{ $contact ? 'Send invitation' : 'Send interview times' }}</button>
                    <a class="em-btn" href="{{ $back }}">Cancel</a>
                </div>
            </form>
        @endunless
    </div>
</x-employer.layout>

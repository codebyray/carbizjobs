<x-employer.layout title="Schedule interview">
    <div class="em-editor">
        <a class="em-link" href="{{ route('employer.pipeline.index', ['listing'=>$card->job_listing_id]) }}">← Recruiting pipeline</a>
        <div class="em-heading">
            <div>
                <h1>Schedule interview</h1>
                <p>{{ $card->profile->display_name }} · {{ $card->listing->title }} · {{ $card->company->name }}</p>
            </div>
        </div>
        @include('messages.pause', ['until'=>$paused])
        @unless ($paused)
            <form class="em-card em-fields iv-form" method="post" action="{{ route('interviews.store', $card) }}"
                  data-confirm="Send {{ $card->profile->display_name }} an interview invitation for {{ $card->listing->title }} at {{ $card->company->name }}? They’ll see the position, company, meeting details and available times."
                  x-data="{ format: 'video' }" x-init="format = $refs.format.value">
                @csrf
                <input type="hidden" name="contact" value="{{ $contact->id }}">
                <div class="em-pair">
                    <label>Interview type
                        <select name="format" x-ref="format" @change="format = $el.value; $refs.location.value = ''">
                            @foreach (\App\Models\Interview::FORMATS as $value=>$label)
                                <option value="{{ $value }}" @selected(old('format') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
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
                <p class="iv-callout">The candidate will see the company and position, including for confidential listings. Your recruiting notes and pipeline stage stay private.</p>
                <div class="em-row">
                    <button class="em-btn primary"><flux:icon.paper-airplane class="size-4"/> Send invitation</button>
                    <a class="em-btn" href="{{ route('employer.pipeline.index') }}">Cancel</a>
                </div>
            </form>
        @endunless
    </div>
</x-employer.layout>

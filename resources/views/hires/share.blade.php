@php
    $field = function ($key) use ($details, $hire) {
        $value = old('workspace') == $hire->getKey() && old('version') == $hire->version ? old($key) : null;
        return is_string($value) ? $value : $details[$key];
    };
@endphp
<form id="start-details" class="em-card em-fields scroll-mt-28" method="post" action="{{ route('hires.update', $hire) }}"
      data-confirm="Share these details with {{ $terms['candidate'] }}? They’ll be asked to review the plan.{{ $hire->candidate_confirmed_at || $hire->employer_confirmed_at ? ' Changing the date will clear both first-day confirmations and follow-ups.' : '' }}">
    @csrf
    @method('PATCH')
    <input type="hidden" name="workspace" value="{{ $hire->getKey() }}">
    <input type="hidden" name="version" value="{{ $hire->version }}">
    <input type="hidden" name="action" value="share">
    <h2><flux:icon.calendar-days class="size-5"/> {{ $shared ? 'Update start details' : 'Prepare start details' }}</h2>
    @if ($hire->first_day_shared_at)
        <p class="text-sm">Changing start details will pause the first-day plan. Review and share it again so the candidate can acknowledge the new information.</p>
    @endif
    <label>Start date
        <input type="date" name="start" required value="{{ $field('start') }}">
    </label>
    <label>Reporting location
        <input name="location" required maxlength="250" placeholder="Street address and entrance, or remote" value="{{ $field('location') }}">
    </label>
    <label>Hiring contact
        <input name="contact" required maxlength="100" placeholder="Name and role" value="{{ $field('contact') }}">
    </label>
    <fieldset class="grid gap-3">
        <legend class="mb-3 text-sm">Provide a work email, a work phone number or both.</legend>
        <div class="em-pair">
            <label>Work email<input type="email" name="email" maxlength="254" value="{{ $field('email') }}"></label>
            <label>Work phone<input type="tel" name="phone" maxlength="35" value="{{ $field('phone') }}"></label>
        </div>
    </fieldset>
    <p class="text-sm">Use business contact information only. Keep payroll, tax and banking information in your HR system.</p>
    <button class="em-btn primary"><flux:icon.paper-airplane class="size-4"/> {{ $shared ? 'Share updated details' : 'Share start details' }}</button>
</form>

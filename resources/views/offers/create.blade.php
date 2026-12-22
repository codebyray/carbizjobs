@php
    use App\Services\OfferLetters;
    use App\Services\InterviewTimes;
    $input = function ($key) use ($fields) {
        $value = old($key, $fields[$key] ?? '');
        return is_scalar($value) ? $value : '';
    };
@endphp
<x-employer.layout title="Prepare job offer">
    <a class="em-link" href="{{ $letter->previous ? route('offers.show', $letter->previous) : route('offers.index') }}">← Job offers</a>
    <div class="em-heading">
        <div>
            <h1>{{ $letter->previous ? 'Revise offer' : 'Prepare job offer' }}</h1>
            <p>{{ $identity['candidate'] }} · {{ $identity['title'] }} · {{ $identity['company'] }}</p>
        </div>
        <span class="em-badge draft">Version {{ $letter->revision }}</span>
    </div>
    <form class="offer-grid" method="post" action="{{ request()->url() }}" x-data="{ commission: false }" x-init="commission = $refs.pay.value === 'commission'">
        @csrf
        <input type="hidden" name="action" value="preview">
        <section class="em-card em-fields">
            <h2><flux:icon.document-text class="size-5"/> Offer details</h2>
            <label>Letter template
                <select name="template" required>
                    @foreach (OfferLetters::TEMPLATES as $value => [$label])
                        <option value="{{ $value }}" @selected($input('template') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <div class="em-pair">
                <label>Pay basis
                    <select name="basis" x-ref="pay" @change="commission = $el.value === 'commission'" required>
                        @foreach (OfferLetters::PAY as $value => $label)
                            <option value="{{ $value }}" @selected($input('basis') === $value)>{{ ucfirst($label) }}</option>
                        @endforeach
                    </select>
                </label>
                <label x-show="!commission">Amount (USD)
                    <input name="amount" inputmode="decimal" type="number" min="0.01" max="99999999.99" step="0.01" placeholder="0.00" :disabled="commission" :required="!commission" value="{{ $input('amount') }}">
                </label>
            </div>
            <label>Commission, bonuses or other pay
                <textarea name="pay_details" rows="2" maxlength="1500" placeholder="Include the commission plan when applicable.">{{ $input('pay_details') }}</textarea>
            </label>
            <div class="em-pair">
                <label>Work location<input name="location" required maxlength="250" value="{{ $input('location') }}"></label>
                <label>Work schedule<input name="schedule" required maxlength="250" value="{{ $input('schedule') }}"></label>
            </div>
            <label>Benefits
                <textarea name="benefits" rows="3" maxlength="3000" placeholder="Insurance, paid time off, tool allowance or training">{{ $input('benefits') }}</textarea>
            </label>
            <label>Additional terms and next steps
                <textarea name="message" rows="4" maxlength="3000" placeholder="Add details specific to this position.">{{ $input('message') }}</textarea>
            </label>
        </section>
        <aside class="em-card em-fields">
            <h2><flux:icon.calendar-days class="size-5"/> Dates and delivery</h2>
            <label>Proposed start date<input type="date" name="start" value="{{ $input('start') }}" required></label>
            <label>Respond by<input type="date" name="deadline" value="{{ $input('deadline') }}" required>
                <small>Choose a date before the start date. The candidate has through the end of that day.</small>
            </label>
            <label>Deadline time zone
                <select name="zone" required>
                    @foreach (InterviewTimes::zones() as $value => $label)
                        <option value="{{ $value }}" @selected($input('zone') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <div class="iv-callout">
                <strong>Private delivery</strong>
                <p>{{ $identity['candidate'] }} will see the company name, letter and your name after signing in.</p>
            </div>
            @if ($letter->previous)
                <p>The previous version stays in place until you send the revision.</p>
            @endif
            <button class="em-btn primary"><flux:icon.eye class="size-4"/> Preview letter</button>
        </aside>
    </form>
</x-employer.layout>

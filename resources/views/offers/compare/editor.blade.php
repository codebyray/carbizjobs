@php
    use App\Services\OfferComparison;

    $editing = $item->exists;
    $basis = $letter ? $fields['basis'] : old('basis', $fields['basis']);
    $value = function ($key) use ($fields) {
        $input = old($key, $fields[$key] ?? '');
        return is_scalar($input) ? $input : '';
    };
@endphp
<x-employer.layout title="Compare offers">
    <div class="em-editor">
        <a class="em-link text-sm" href="{{ route('offers.compare') }}">← Compare offers</a>
        <div class="em-heading">
            <div>
                <h1>{{ $editing ? 'Edit estimates' : 'Add outside job' }}</h1>
                <p>{{ $letter ? 'Your estimates stay private. The original offer won’t change.' : 'Use a current job or an offer you received elsewhere. Only you can see it.' }}</p>
            </div>
        </div>
        <form class="oc-editor" method="post" autocomplete="off"
              action="{{ $editing ? route('offers.compare.update', $item) : route('offers.compare.store') }}"
              x-data="{ basis: @js(is_string($basis) ? $basis : 'hourly') }">
            @csrf
            @if ($editing)
                @method('PATCH')
                <input type="hidden" name="revision" value="{{ $item->revision }}">
            @endif
            <section class="em-card em-fields">
                <h2>Compensation</h2>
                @if ($letter)
                    <div class="iv-callout">
                        <strong>{{ $fields['title'] }} · {{ $fields['company'] }}</strong>
                        <p>{{ $letter->terms['pay'] }} · Version {{ $letter->revision }}</p>
                        <p>{{ $fields['schedule'] ?? '' }} · {{ $fields['location'] ?? '' }}</p>
                        @if (filled($fields['pay_details'] ?? null))<p>{{ $fields['pay_details'] }}</p>@endif
                    </div>
                @else
                    <div class="em-pair">
                        <label>Company<input name="company" value="{{ $value('company') }}" maxlength="150" required></label>
                        <label>Job title<input name="title" value="{{ $value('title') }}" maxlength="150" required></label>
                    </div>
                    <div class="em-pair">
                        <label>Pay plan
                            <select name="basis" x-model="basis" required>
                                @foreach (OfferComparison::BASES as $key => $label)
                                    <option value="{{ $key }}" @selected($key === $basis)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label x-show="basis !== 'commission'">
                            <span x-text="basis === 'flat_rate' ? 'Per flagged hour ($)' : basis === 'hourly' ? 'Hourly rate ($)' : 'Annual base ($)'">Rate or base ($)</span>
                            <input name="amount" type="number" min=".01" max="99999999.99" step=".01" inputmode="decimal" :disabled="basis === 'commission'" value="{{ $value('amount') }}" required>
                        </label>
                    </div>
                    <label>Pay details<textarea name="pay_details" rows="2" maxlength="1500" placeholder="Pay tiers, draw, guarantees or bonus conditions">{{ $value('pay_details') }}</textarea></label>
                    <div class="em-pair">
                        <label>Schedule<input name="schedule" value="{{ $value('schedule') }}" maxlength="250" placeholder="Weekdays, alternating Saturdays"></label>
                        <label>Location<input name="location" value="{{ $value('location') }}" maxlength="250" placeholder="City, state or remote"></label>
                    </div>
                @endif
                <div class="em-pair">
                    <label>Clock hours per week<input name="hours" type="number" min="1" max="168" step=".01" value="{{ $value('hours') }}" required></label>
                    <label>Working weeks per year<input name="weeks" type="number" min="1" max="52" value="{{ $value('weeks') }}" required></label>
                </div>
                <div class="em-pair" x-cloak x-show="basis === 'flat_rate'">
                    <label>Expected flagged hours per week
                        <input type="number" name="flagged" min="0" max="300" step=".01" value="{{ $value('flagged') }}" :disabled="basis !== 'flat_rate'" placeholder="Enter an estimate">
                        <small>Hours credited for completed work. Leave blank if unknown.</small>
                    </label>
                    <label>Guaranteed hours per week
                        <input type="number" name="guarantee" min="0" max="300" step=".01" value="{{ $value('guarantee') }}" :disabled="basis !== 'flat_rate'">
                        <small>Use only for a weekly floor paid at the same rate.</small>
                    </label>
                </div>
                <label x-cloak x-show="basis.includes('commission')">Expected annual commission ($)
                    <input type="number" name="commission" min="0" max="99999999.99" step=".01" value="{{ $value('commission') }}" :disabled="!basis.includes('commission')" placeholder="Enter an estimate">
                    <small>Exclude base pay and bonuses. Leave blank if unknown.</small>
                </label>
                <label>Expected annual bonus ($)<input type="number" name="bonus" min="0" max="99999999.99" step=".01" value="{{ $value('bonus') }}"></label>
            </section>
            <section class="em-card em-fields">
                <h2>Benefits and job expenses</h2>
                @if ($letter)
                    <p>{{ $fields['benefits'] ?? 'No benefits listed in this letter.' }}</p>
                @else
                    <label>Benefits<textarea name="benefits" maxlength="3000" rows="2" placeholder="Health coverage, retirement match, paid training">{{ $value('benefits') }}</textarea></label>
                @endif
                <div class="em-pair">
                    <label>Annual benefit value ($)
                        <input name="benefit_value" type="number" min="0" max="99999999.99" step=".01" value="{{ $value('benefit_value') }}">
                        <small>Your estimate of employer contributions or allowances.</small>
                    </label>
                    <label>Annual job expenses ($)
                        <input name="expenses" type="number" min="0" max="99999999.99" step=".01" value="{{ $value('expenses') }}">
                        <small>Tools, uniforms or personal premiums. Enter commuting separately.</small>
                    </label>
                </div>
            </section>
            <section class="em-card em-fields">
                <h2>Commute</h2>
                <p>Use round-trip totals and the working weeks above. Enter zero trips for remote work.</p>
                <div class="em-pair">
                    <label>Round trips per week<input type="number" name="days" min="0" max="7" value="{{ $value('days') }}" required></label>
                    <label>Minutes per round trip<input type="number" name="minutes" min="0" max="1440" value="{{ $value('minutes') }}"></label>
                    <label>Miles per round trip<input type="number" name="miles" min="0" max="2000" step=".01" value="{{ $value('miles') }}"></label>
                    <label>Cost per mile ($)<input type="number" name="per_mile" min="0" max="100" step=".01" value="{{ $value('per_mile') }}"></label>
                    <label>Daily parking and tolls ($)<input type="number" name="parking" min="0" max="1000" step=".01" value="{{ $value('parking') }}"></label>
                </div>
                <label>Private notes<textarea name="notes" rows="3" maxlength="3000" placeholder="Shop culture, advancement or questions to ask">{{ $value('notes') }}</textarea></label>
            </section>
            <div class="em-row">
                <button class="em-btn primary"><flux:icon.check class="size-4"/> {{ $editing ? 'Save estimates' : 'Add to comparison' }}</button>
                <a class="em-btn" href="{{ route('offers.compare') }}">Cancel</a>
            </div>
        </form>
    </div>
</x-employer.layout>

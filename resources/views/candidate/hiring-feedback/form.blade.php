@php
    use App\Services\HiringFeedback;
    $selected = array_filter((array) old('improvements'), 'is_string');
    $choices = array_values(array_intersect(array_keys(HiringFeedback::IMPROVEMENTS), $selected));
@endphp
<x-employer.layout title="Hiring feedback">
    <div class="em-editor">
        <a class="em-link" href="{{ route('candidate.hiring-feedback.index') }}">← Hiring feedback</a>
        <div class="em-heading">
            <div>
                <h1>Rate your hiring experience</h1>
                <p>{{ $job->title }} · {{ $job->name }}</p>
            </div>
            <span class="em-badge active">Verified interaction</span>
        </div>
        <div class="em-row mb-4">
            <p class="text-sm">Feeling pressured to give a particular rating?</p>
            <x-hiring-concern :company-id="$job->employer_id" :name="$job->name"/>
        </div>
        <form class="em-card hiring-feedback-form" method="POST" action="{{ route('candidate.hiring-feedback.store', $job->id) }}" autocomplete="off">
            @csrf
            <div class="hiring-feedback-privacy">
                <flux:icon.lock-closed class="size-5 shrink-0"/>
                <div>
                    <strong>Anonymous and private by default</strong>
                    <p>We verify participation separately. Employers never see individual answers or who responded. You choose whether your scores or suggestions count toward group results.</p>
                </div>
            </div>
            @foreach (HiringFeedback::RATINGS as $key => [$label, $question])
                @continue($key === 'interview' && ! $job->interviewed)
                <fieldset>
                    <legend>{{ $label }}</legend>
                    <p id="{{ $key }}-help">{{ $question }}</p>
                    <div class="hiring-rating">
                        @foreach (HiringFeedback::SCALE as $value => $description)
                            <label>
                                <input type="radio" name="{{ $key }}" value="{{ $value }}" required aria-describedby="{{ $key }}-help" @checked(old($key) == $value)>
                                <span><b>{{ $value }}</b>{{ $description }}</span>
                            </label>
                        @endforeach
                    </div>
                    @if ($key === 'accuracy')
                        <label class="em-check mt-3"><input type="radio" name="accuracy" value="unknown" @checked(old('accuracy') === 'unknown')> I don’t have enough information to rate this</label>
                    @endif
                    @error($key)<span role="alert">{{ $message }}</span>@enderror
                </fieldset>
            @endforeach
            <fieldset x-data="{ choices: @js($choices) }">
                <legend>What could improve?</legend>
                <p>Optional · Choose up to three. <span aria-live="polite" x-cloak x-show="choices.length >= 3">Uncheck one to change your choices.</span></p>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    @foreach (HiringFeedback::IMPROVEMENTS as $value => $label)
                        <label class="em-check">
                            <input type="checkbox" name="improvements[]" value="{{ $value }}" x-model="choices"
                                :disabled="choices.length >= 3 && ! choices.includes($el.value)" @checked(in_array($value, $choices, true))>
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
            @if ($canContribute)
                <fieldset x-data="{ sharing: false }">
                    <legend>Company ratings <span class="font-normal text-sm">· Optional</span></legend>
                    <label class="em-check mt-3">
                        <input type="checkbox" name="share_ratings" x-model="sharing" value="1" aria-describedby="sharing-info">
                        <strong>Include my scores in {{ $job->name }}’s public hiring ratings.</strong>
                    </label>
                    <p id="sharing-info">Only group results appear, after staff review and at least {{ \App\Models\EmployerReputation::MINIMUM }} candidates per score. You can contribute once per company. Leave this unchecked to keep all scores private.</p>
                    <div x-show="sharing" x-cloak>
                        <label class="em-check mt-3">
                            <input type="checkbox" name="share_themes" value="1" :disabled="!sharing" aria-describedby="theme-info">
                            <strong>Also count my selected improvements toward private recommendations for the company.</strong>
                        </label>
                        <p id="theme-info">The owner sees a topic only when at least {{ \App\Models\EmployerReputation::MINIMUM }} candidates opt in and select it. Your selections stay private if unchecked.</p>
                    </div>
                    @error('improvements')<span role="alert">{{ $message }}</span>@enderror
                    @error('share_themes')<span role="alert">{{ $message }}</span>@enderror
                </fieldset>
            @endif
            <footer>
                <label class="em-check">
                    <input type="checkbox" name="consent" value="1" required>
                    <strong>I confirm this was my experience and agree to submit anonymous feedback.</strong>
                </label>
                <p>Submitting is optional. Once sent, your answers can’t be retrieved, edited or withdrawn.</p>
                <div class="em-row mt-4">
                    <button type="submit" class="em-btn primary"><flux:icon.paper-airplane class="size-4"/> Submit feedback</button>
                    <a class="em-link" href="{{ route('candidate.hiring-feedback.index') }}">Cancel</a>
                </div>
            </footer>
        </form>
        <p class="text-sm">Need to report a scam or unsafe behavior? <a class="em-link" href="{{ route('support.create', ['category' => 'fraud']) }}">Contact Trust & Safety →</a></p>
    </div>
</x-employer.layout>

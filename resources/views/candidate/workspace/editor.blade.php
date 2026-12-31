@php
    $new = $source === 'new';
    $outside = $new || $entry?->private_company;
    $stage = $card['stage']->value ?? 'saved';
@endphp
<header>
    <span class="user-avatar"><flux:icon.briefcase class="size-5"/></span>
    <h2 id="workspace-editor-title">{{ $new ? 'Add outside job' : 'Edit private card' }}</h2>
    <button type="button" aria-label="Close" data-close><flux:icon.x-mark class="size-5"/></button>
</header>
<form method="POST" action="{{ $new ? route('candidate.applications.create-card') : route('candidate.applications.save-card', [$source, $id]) }}">
    @csrf
    @unless ($new)
        @method('PATCH')
        <input type="hidden" name="revision" value="{{ $card['revision'] }}">
    @endunless
    <div class="dialog-content">
        @unless ($outside)
            <div class="dialog-account">
                <strong>{{ $card['job'] ?? $card['title'] }}</strong>
                <p>{{ $card['company'] }}{{ $card['actual'] ? ' · Quick Apply · '.$card['actual'] : '' }}</p>
            </div>
        @endunless
        <label>{{ $outside ? 'Job title' : 'Private label (optional)' }}
            <input name="label" value="{{ $entry?->label }}" maxlength="150" @required($outside)>
        </label>
        @if ($outside)
            <label>Company<input name="private_company" value="{{ $entry?->private_company }}" maxlength="150" required></label>
        @endif
        <div class="em-pair">
            <label>Stage
                <select name="status" required>
                    @foreach (\App\Enums\ApplicationStatus::cases() as $option)
                        <option value="{{ $option->value }}" @selected($stage === $option->value)>{{ $option->label() }}</option>
                    @endforeach
                </select>
            </label>
            <label>Priority
                <select name="priority" required>
                    @foreach (\App\Models\JobApplication::PRIORITIES as $value => $label)
                        <option value="{{ $value }}" @selected(($card['priority'] ?? 'normal') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        @if ($source !== 'submission')
            <label data-applied>Date applied<input type="date" name="applied_on" max="{{ now(\App\Models\JobApplication::TIMEZONE)->toDateString() }}" value="{{ $card['applied'] ?? '' }}"></label>
        @endif
        <label data-follow>Follow-up date<input type="date" name="follow_up_on" value="{{ $card['follow'] ?? '' }}">
            <small>Reminders start at 9 a.m. Eastern.</small>
        </label>
        <p data-closed>Closing this card clears its follow-up.</p>
        <label>Private notes<textarea name="notes" rows="4" maxlength="5000" placeholder="Contacts, interview notes or next steps">{{ $entry?->notes }}</textarea></label>
        <p>Your stage stays private. {{ $source === 'submission' ? 'After you save, you control the stage. The application timeline keeps updating separately.' : 'Saving won’t send an application.' }}</p>
    </div>
    <footer>
        <button class="em-btn" type="button" data-close>Cancel</button>
        <button class="em-btn primary">{{ $new ? 'Add job' : 'Save changes' }}</button>
    </footer>
</form>

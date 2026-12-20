@props(['subject', 'url', 'version', 'action', 'label', 'feedback' => false])
<form data-confirm="{{ $subject }}" method="POST" action="{{ $url }}" class="grid gap-3">
    @csrf
    <input type="hidden" name="action" value="{{ $action }}">
    <input type="hidden" name="version" value="{{ $version }}">
    @if ($feedback)
        <label>Reason shown to the employer
            <textarea rows="3" name="notes" maxlength="2000" placeholder="Explain the issue and how to resolve it." required>{{ old('notes') }}</textarea>
        </label>
    @endif
    <button class="em-btn {{ $feedback ? 'danger' : 'primary' }}" type="submit">{{ $label }}</button>
</form>

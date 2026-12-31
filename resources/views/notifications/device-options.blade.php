<label class="grid gap-1 font-semibold">Device name
    <input name="name" type="text" required maxlength="60" autocomplete="off"
        value="{{ $device?->name ?? \App\Services\AccountSecurity::device(request()->userAgent() ?? '') }}">
</label>
<fieldset>
    <legend>Choose at least one topic</legend>
    <p>Only topics enabled for your inbox are available.</p>
    <div class="push-options">
        @foreach ($choices as $value => $label)
            <label>
                <input class="size-5 shrink-0 accent-sky-600" type="checkbox" name="topics[]" value="{{ $value }}"
                    @checked(in_array($value, $device?->topics ?? ['private_messages', 'matches', 'application_updates', 'applicant_activity', 'interviews', 'interview_day', 'interview_hour', 'job_offers'], true))>
                {{ $label }}
            </label>
        @endforeach
    </div>
</fieldset>

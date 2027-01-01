@php
    use App\Models\ProfileReport;
    $reasons = ['profile' => ProfileReport::reasons(false), 'project' => ProfileReport::reasons(true)];
@endphp
<dialog id="profile-report" class="report-dialog" aria-labelledby="profile-report-title" aria-describedby="profile-report-subject"
        x-data="profileReport" @report-content.window="openReport($event.detail)" @cancel="if (sending) $event.preventDefault()"
        @click.self="if (!sending) $el.close()">
    <form method="POST" class="employer em-fields" x-ref="form" @submit.prevent="send()">
        @csrf
        <header>
            <h2 id="profile-report-title"><flux:icon.flag class="size-5"/> <span x-text="kind === 'profile' ? 'Report profile' : 'Report project'"></span></h2>
            <p id="profile-report-subject" class="wrap-anywhere" x-text="subject"></p>
            <button type="button" class="dismiss" aria-label="Close report" @click="$root.close()" :disabled="sending"><flux:icon.x-mark/></button>
        </header>
        <input type="hidden" name="revision" :value="revision">
        <label x-show="photos.length">What are you reporting?
            <select name="part" x-model="part" :disabled="sending">
                <template x-for="key in [kind, ...photos]" :key="key">
                    <option :value="key" x-text="key === 'project' ? 'Entire project' : @js(ProfileReport::PARTS)[key]"></option>
                </template>
            </select>
        </label>
        <label>Reason
            <select name="reason" x-model="reason" @change="claim = false" required autofocus :disabled="sending">
                <option value="">Choose a reason</option>
                <template x-for="(label, key) in @js($reasons)[kind]" :key="key">
                    <option :value="key" x-text="label"></option>
                </template>
            </select>
        </label>
        @if (auth()->user()?->hasVerifiedEmail())
            <div x-cloak x-show="kind === 'project' && reason === 'stolen'">
                <label class="em-check"><input type="checkbox" name="claim" value="1" x-model="claim" :disabled="sending || reason !== 'stolen'"> I own this work and want to file an ownership claim</label>
                <p class="text-sm" x-show="claim">Describe your connection to the work in at least 15 characters. Track the decision under My disputes &amp; appeals.</p>
            </div>
        @endif
        <label>Details <span class="font-normal" x-text="reason === 'other' || claim ? '(required)' : '(optional)'"></span>
            <textarea name="details" rows="4" maxlength="1000" :required="reason === 'other' || claim" :minlength="claim ? 15 : 0" :disabled="sending"
                placeholder="Tell us what to review. For stolen work, include the original source if known."></textarea>
        </label>
        <p class="text-sm">Only our review team receives this report. Please leave out personal information and private documents.</p>
        <p x-cloak x-show="error" role="alert" class="text-sm font-semibold text-red-700 dark:text-red-300" x-text="error"></p>
        <div class="em-row">
            <button type="button" class="em-btn" @click="$root.close()" :disabled="sending">Cancel</button>
            <button type="submit" class="em-btn primary" :disabled="sending" x-text="sending ? 'Sending…' : (claim ? 'File ownership claim' : 'Send report')">Send report</button>
        </div>
    </form>
</dialog>

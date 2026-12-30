@props(['endpoint' => 'feedback.store'])
<dialog id="feedback-dialog" aria-labelledby="feedback-heading">
    <div class="employer">
        <form method="POST" action="{{ route($endpoint) }}" enctype="multipart/form-data" class="em-fields" x-data="{ kind: 'feedback' }">
            @csrf
            <div class="em-row justify-between">
                <h2 id="feedback-heading">Share feedback</h2>
                <button type="button" class="em-btn compact" data-feedback-close aria-label="Close feedback"><flux:icon.x-mark class="size-4"/></button>
            </div>
            @if (auth()->check() && ! auth()->user()->hasVerifiedEmail())
                <p>Verify your email to send feedback and vote on feature requests.</p>
                <a class="em-btn primary" href="{{ route('verification.notice') }}">Verify email</a>
            @else
                <fieldset>
                    <legend class="sr-only">Feedback type</legend>
                    <div class="feedback-types">
                        @foreach (\App\Models\SupportTicket::FEEDBACK as $value => $label)
                            <label>
                                <input type="radio" class="sr-only" name="feedback_type" x-model="kind" value="{{ $value }}" @checked($loop->first)>
                                <flux:icon :icon="['feedback' => 'chat-bubble-left-ellipsis', 'idea' => 'light-bulb', 'bug' => 'wrench-screwdriver'][$value]" class="size-5"/>
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <p x-show="kind === 'bug'">Include the page, steps to reproduce the issue and what you expected to happen.</p>
                <p x-show="kind === 'idea'">What would make your work easier? You can also <a class="em-link" href="{{ route('features.index') }}">vote on existing requests</a>.</p>
                <p x-show="kind === 'feedback'">What worked well and what could we improve?</p>
                @guest
                    <div class="em-pair">
                        <label>Your name<input name="name" maxlength="100" autocomplete="name" required></label>
                        <label>Email address<input name="email" type="email" maxlength="254" autocomplete="email" required></label>
                    </div>
                @endguest
                <label>Subject<input name="subject" required maxlength="150" placeholder="A short summary"></label>
                <label>Details<textarea name="body" required rows="4" maxlength="8000" placeholder="Tell us more"></textarea></label>
                <label>Screenshots (optional)
                    <input name="screenshots[]" type="file" multiple accept="image/png,image/jpeg,image/webp" aria-describedby="feedback-limit">
                    <small id="feedback-limit">Up to 5 PNG, JPG or WebP images, 5 MB each. Remove private details first.</small>
                </label>
                <p class="text-sm">Your message and images stay in a private support ticket. @guest Check your email to confirm it. @endguest</p>
                <div class="em-row justify-between">
                    <a class="em-link" href="{{ route('features.index') }}">Feature requests →</a>
                    <button type="submit" class="em-btn primary"><flux:icon.paper-airplane class="size-4"/> Send feedback</button>
                </div>
            @endif
        </form>
    </div>
    <template data-feedback-success><x-portal-toast><span data-toast-text></span></x-portal-toast></template>
    <template data-feedback-error><x-portal-toast :error="true"><span data-toast-text></span></x-portal-toast></template>
</dialog>

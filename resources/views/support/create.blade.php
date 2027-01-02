<x-support-layout :guest="$guest" title="New support request">
    @unless ($guest)<a class="em-link" href="{{ route('support.index') }}">← My requests</a>@endunless
    <div class="em-heading">
        <div>
            <h1>How can we help?</h1>
            <p>{{ $guest ? 'We’ll email you a link to confirm your request and read replies.' : 'Track the conversation in My requests. We’ll send updates according to your notification preferences.' }}</p>
        </div>
    </div>
    @php
        $priorities = [
            'low' => 'A suggestion or minor issue that can wait.',
            'normal' => 'A question about your account, a job or an application.',
            'high' => 'You’re blocked from applying, posting a job or meeting a deadline.',
        ];
    @endphp
    <div class="support-grid support-create">
        <form action="{{ route($guest ? 'guest.support.store' : 'support.store') }}" method="POST" enctype="multipart/form-data" class="em-card em-fields" data-ticket-form
              x-data="{ category: @js(old('category', request()->query('category', ''))) }">
            @csrf
            @if ($guest)
                <div class="em-pair">
                    <label>Your name<input name="name" value="{{ old('name') }}" autocomplete="name" maxlength="100" required></label>
                    <label>Email address<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" maxlength="254" required></label>
                </div>
            @endif
            <div class="em-pair">
                <label>Category
                    <select name="category" x-model="category" required>
                        <option value="">Choose a category</option>
                        @foreach (\App\Models\SupportTicket::CATEGORIES as $key => $label)
                            @continue($key === 'impersonation' && ! $target)
                            @continue($key === 'messaging_appeal' && ! $paused)
                            @continue($key === 'dispute' && $companies->isEmpty())
                            <option value="{{ $key }}" @selected(old('category', request()->query('category')) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Priority
                    <select name="priority" required>
                        @foreach ($priorities as $key => $description)
                            <option value="{{ $key }}" @selected(old('priority', 'normal') === $key)>{{ \App\Models\SupportTicket::PRIORITIES[$key] }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <p x-cloak x-show="category === 'appeal'">Use the email on the affected account. Explain what happened and why you’re requesting another review. You can follow the appeal by email while signed out.</p>
            <p x-cloak x-show="category === 'fraud'">Include the listing URL and what seemed suspicious. Remove sensitive information from screenshots.</p>
            @if ($target)
                <div x-cloak x-show="category === 'impersonation'">
                    <input type="hidden" name="reported_company" value="{{ $target->profile_slug }}">
                    <strong>Reporting possible impersonation of {{ $target->name }}</strong>
                    <p>Tell us where you saw the claim and how we can check it. Remove identity documents, payment details and login codes from evidence.</p>
                </div>
            @endif
            @if ($paused)
                <p x-cloak x-show="category === 'messaging_appeal'">Explain why the messaging restriction should be reviewed. It remains in effect during the review.</p>
            @endif
            @if ($companies->isNotEmpty())
                <label x-cloak x-show="category === 'dispute'">Company under review
                    <select name="company_id" :required="category === 'dispute'">
                        <option value="">Choose your company</option>
                        @foreach ($companies as $id => $name)
                            <option value="{{ $id }}" @selected(old('company_id', request('company')) == $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <small x-cloak x-show="@js(array_keys(\App\Models\SupportTicket::SAFETY)).includes(category)">Safety cases receive high priority automatically.</small>
            <label>Subject<input name="subject" value="{{ old('subject', $target ? Str::limit('Possible impersonation of '.$target->name, 145) : '') }}" placeholder="What do you need help with?" maxlength="150" required></label>
            <label>Message<textarea name="body" rows="7" maxlength="8000" required placeholder="Tell us what happened and what you expected.">{{ old('body') }}</textarea></label>
            @include('support.uploader')
            <div class="em-row">
                <button type="submit" class="em-btn primary"><flux:icon.paper-airplane class="size-4"/> {{ $guest ? 'Email confirmation link' : 'Submit request' }}</button>
                <a href="{{ route($guest ? 'help.index' : 'support.index') }}" class="em-btn">Cancel</a>
            </div>
        </form>
        <aside class="support-stack support-guide" aria-label="Request tips">
            <section class="em-card support-tips">
                <h2><span class="support-symbol"><flux:icon.light-bulb class="size-5"/></span>What to include</h2>
                <dl>
                    <dt>Where it happened</dt>
                    <dd>Share the page or job link, company name or order number.</dd>
                    <dt>What you expected</dt>
                    <dd>Tell us what you were trying to do.</dd>
                    <dt>What happened instead</dt>
                    <dd>List the steps you took and any error messages you saw.</dd>
                    <dt>Screenshots and files</dt>
                    <dd>Hide passwords, recovery codes, payment details and private applicant information before attaching files.</dd>
                </dl>
            </section>
            <section class="em-card">
                <h2><span class="support-symbol"><flux:icon.signal class="size-5"/></span>Priority guide</h2>
                <dl class="support-priorities">
                    @foreach (array_reverse($priorities) as $key => $description)
                        <dt class="priority-{{ $key }}">{{ \App\Models\SupportTicket::PRIORITIES[$key] }}</dt>
                        <dd>{{ $description }}</dd>
                    @endforeach
                </dl>
            </section>
            <div class="support-resources">
                <a class="em-link" href="{{ route('help.index') }}">Browse help articles →</a>
                @if ($guest)
                    <p>Already have an account? <a class="em-link" href="{{ route('login') }}">Sign in</a> to keep requests together.</p>
                @endif
            </div>
        </aside>
    </div>
</x-support-layout>

<x-support-layout :guest="$guest" title="New support request">
    @unless ($guest)<a class="em-link" href="{{ route('support.index') }}">← My requests</a>@endunless
    <div class="em-heading">
        <div>
            <h1>How can we help?</h1>
            <p>{{ $guest ? 'We’ll email you a link to confirm your request and read replies.' : 'Track the conversation in My requests. We’ll send updates according to your notification preferences.' }}</p>
        </div>
    </div>
    <div class="support-grid">
        <form action="{{ route($guest ? 'guest.support.store' : 'support.store') }}" method="POST" enctype="multipart/form-data" class="em-card em-fields" data-ticket-form>
            @csrf
            @if ($guest)
                <div class="em-pair">
                    <label>Your name<input name="name" value="{{ old('name') }}" autocomplete="name" maxlength="100" required></label>
                    <label>Email address<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" maxlength="254" required></label>
                </div>
            @endif
            <div class="em-pair">
                <label>Category
                    <select name="category" required>
                        <option value="">Choose a category</option>
                        @foreach (\App\Models\SupportTicket::CATEGORIES as $key => $label)
                            <option value="{{ $key }}" @selected(old('category') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Priority
                    <select name="priority" required>
                        @foreach (['low' => 'Low', 'normal' => 'Normal', 'high' => 'High'] as $key => $label)
                            <option value="{{ $key }}" @selected(old('priority', 'normal') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <label>Subject<input name="subject" value="{{ old('subject') }}" placeholder="What do you need help with?" maxlength="150" required></label>
            <label>Message<textarea name="body" rows="7" maxlength="8000" required placeholder="Tell us what happened and what you expected.">{{ old('body') }}</textarea></label>
            @include('support.uploader')
            <div class="em-row">
                <button type="submit" class="em-btn primary"><flux:icon.paper-airplane class="size-4"/> {{ $guest ? 'Email confirmation link' : 'Submit request' }}</button>
                <a href="{{ route($guest ? 'help.index' : 'support.index') }}" class="em-btn">Cancel</a>
            </div>
        </form>
        <aside>
            <section class="em-card em-fields">
                <div class="em-kicker">Before you send</div>
                <h2>Help us investigate</h2>
                <p>Include the job link, company name or order reference if you have one. A screenshot of a problem can help.</p>
                <p>Leave out passwords, recovery codes, card details and private applicant information.</p>
                @if ($guest)
                    <p>Already have an account? <a class="em-link" href="{{ route('login') }}">Sign in</a> to keep requests together.</p>
                @endif
                <a class="em-link" href="{{ route('help.index') }}">Browse help articles →</a>
            </section>
        </aside>
    </div>
</x-support-layout>

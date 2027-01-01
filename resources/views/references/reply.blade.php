<x-board.layout>
    <x-slot:head>
        <title>Professional reference | Car Business Jobs</title>
        <meta name="robots" content="noindex,nofollow">
    </x-slot:head>
    <main class="portal px-4 py-10">
        <div class="employer max-w-2xl!">
            @if (!$reference)
                <section class="em-card em-fields">
                    <h1>{{ session('notice') ? 'Thank you' : 'Link unavailable' }}</h1>
                    <p>{{ session('notice') ?? 'This link may have expired or already been used. If your session timed out, reopen the latest email.' }}</p>
                </section>
            @elseif ($reference->status === 'received')
                <form method="post" action="{{ route('reference.respond', $reference) }}" class="em-card em-fields"
                      data-confirm="Permanently remove your statement and revoke employer access?">
                    @csrf
                    <input type="hidden" name="action" value="withdraw">
                    <h1>Manage your reference</h1>
                    <p>You provided a reference for <strong>{{ $reference->requested_for }}</strong> on {{ $reference->consented_at->format('M j, Y') }}. Withdrawing erases your statement and ends future access. Copies already saved cannot be recalled.</p>
                    <button class="em-btn danger">Withdraw reference</button>
                </form>
            @else
                <section class="em-card em-fields">
                    <h1>Professional reference</h1>
                    <p><strong>{{ $reference->requested_for }}</strong> asked you for a reference. Only respond if you know their work. Your email will stay private.</p>
                    <form method="post" action="{{ route('reference.respond', $reference) }}" class="grid gap-4"
                          data-confirm="Submit your reference? The candidate can read it and share it with individual connected employers.">
                        @csrf
                        <input type="hidden" name="action" value="submit">
                        @if ($errors->any())
                            <p role="alert" class="font-semibold">{{ $errors->first() }}</p>
                        @endif
                        <div class="em-pair">
                            <label>Your name<input name="name" required maxlength="80" value="{{ old('name') }}"></label>
                            <label>How do you know them?
                                <select name="relationship" required>
                                    <option value="">Select a relationship</option>
                                    @foreach (\App\Models\ProfessionalReference::RELATIONSHIPS as $key => $label)
                                        <option value="{{ $key }}" @selected(old('relationship') === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label>Your job title<input name="title" required maxlength="100" value="{{ old('title') }}"></label>
                            <label>Company or school (optional)<input name="company" maxlength="120" value="{{ old('company') }}"></label>
                        </div>
                        <label>Your reference
                            <textarea name="body" required rows="6" minlength="40" maxlength="2000" placeholder="Describe how you worked together and give an example of a skill you saw firsthand.">{{ old('body') }}</textarea>
                            <small>40–2,000 characters. Leave out contact details, links and confidential information.</small>
                        </label>
                        <label class="em-check">
                            <input name="consent" type="checkbox" required value="1">
                            I agree that the candidate can read my statement and share it, my name and my professional details with approved employers they choose from existing connections.
                        </label>
                        <p class="text-sm">This will not appear publicly. We’ll email you a private link to withdraw at any time.</p>
                        <button class="em-btn primary">Submit reference</button>
                    </form>
                    <form method="post" action="{{ route('reference.respond', $reference) }}" data-confirm="Decline the request and close this invitation?">
                        @csrf
                        <input type="hidden" name="action" value="decline">
                        <button class="em-btn">Decline request</button>
                    </form>
                </section>
            @endif
            <x-admin.confirm-action/>
        </div>
    </main>
</x-board.layout>

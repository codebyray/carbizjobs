<x-employer.layout title="Ask an employer">
    <div class="em-editor">
        <a class="em-link" href="{{ $job?->publicUrl() ?? $company->publicUrl() }}">← {{ $job ? 'Back to listing' : 'Back to company' }}</a>
        <div class="em-heading">
            <div class="em-row">
                <x-employer.logo :company="$company"/>
                <div class="min-w-0 wrap-anywhere">
                    <h1>Ask an employer</h1>
                    <p>{{ $company->name }} · {{ $job?->title ?? 'General workplace question' }}</p>
                </div>
            </div>
        </div>
        @if (\App\Models\EmployerFaq::publishedFor($company)->exists())
            <p><a class="em-link" href="{{ $company->publicUrl() }}#faqs" target="_blank" rel="noreferrer">Browse employer FAQs ↗</a> for answers before you ask.</p>
        @endif
        <form method="post" action="{{ route('messages.questions.ask', ['slug' => $company->profile_slug, 'listing' => $job?->id]) }}">
            @csrf
            <input type="hidden" name="client_id" value="{{ Str::uuid() }}">
            <input type="hidden" name="recipient" value="{{ $recipient }}">
            <section class="em-card em-fields">
                <h2>Start a private conversation</h2>
                <p>The owner of {{ $company->name }} can reply in Messages. Asking is free and won’t submit an application or accept a contact request.</p>
                <label>Topic
                    <select name="topic" required>
                        <option value="">Choose a topic</option>
                        @foreach (\App\Models\EmployerQuestion::TOPICS as $value => $label)
                            <option value="{{ $value }}" @selected(old('topic') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Your question
                    <textarea name="question_body" rows="5" required maxlength="3000" placeholder="For example, how many hours are guaranteed during a slow week?"></textarea>
                    <small>Leave out identifying details if you want to stay private. Never send bank details, passwords or identity documents.</small>
                </label>
                <div class="grid gap-2 rounded-xl bg-[var(--subtle)] p-4">
                    <label class="em-check"><input type="checkbox" name="share_name" value="1"> Share my name ({{ auth()->user()->name }}) in this conversation</label>
                    <small>Leave unchecked to appear as “Private candidate.” Your profile, email and resume stay private. This choice applies to every reply in this conversation.</small>
                </div>
            </section>
            <div class="em-row">
                <button class="em-btn primary"><flux:icon.paper-airplane class="size-4"/> Send question</button>
                <a class="em-link" href="{{ route('messages.index', ['folder' => 'questions']) }}">My questions →</a>
            </div>
        </form>
    </div>
</x-employer.layout>

@php
    $heading = $entry->exists ? 'Edit FAQ' : 'Add FAQ';
    $index = route('employer.companies.faqs.index', $company);
    $selectedSite = old('site', $entry->site ?? 'company');
    $question = old('question', $entry->question ?? $templates[$topic] ?? '');
@endphp
<x-employer.layout :title="$heading">
    <div class="em-editor">
        <a class="em-link" href="{{ $index }}">← Employer FAQs</a>
        <div class="em-heading">
            <div>
                <h1>{{ $heading }}</h1>
                <p>{{ $company->name }} · Published answers appear on your career page.</p>
            </div>
        </div>
        <form method="post" action="{{ $entry->exists ? route('employer.companies.faqs.update', [$company, $entry]) : route('employer.companies.faqs.store', $company) }}"
              x-data="{ topic: @js(old('topic', $topic)), templates: @js($templates) }">
            @csrf
            @if ($entry->exists)
                @method('PUT')
                <input type="hidden" name="revision" value="{{ old('revision', $entry->revision) }}">
            @endif
            <section class="em-card em-fields">
                <div class="em-pair">
                    <label>Applies to
                        <select name="site" required>
                            @if (!is_string($selectedSite) || !isset($sites[$selectedSite]))
                                <option value="" selected>Choose a new location</option>
                            @endif
                            @foreach ($sites as $key => $label)
                                <option value="{{ $key }}" @selected($selectedSite === (string) $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Topic
                        <select name="topic" x-model="topic" required>
                            <option value="">Choose a topic</option>
                            @foreach (\App\Models\EmployerQuestion::TOPICS as $value => $label)
                                <option value="{{ $value }}" @selected(old('topic', $topic) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <div x-cloak x-show="templates[topic]" class="grid gap-3 rounded-xl bg-[var(--subtle)] p-4">
                    <h2>Suggested question</h2>
                    <p x-text="templates[topic]"></p>
                    <button type="button" class="em-btn compact w-fit" @click="$refs.question.value = templates[topic]; $refs.question.focus()">Use template</button>
                </div>
                <label>Question
                    <textarea name="question" x-ref="question" required rows="3" maxlength="200" placeholder="What would a candidate like to know?">{{ $question }}</textarea>
                </label>
                <label>Answer
                    <textarea name="answer" required rows="7" maxlength="2000" placeholder="Explain how it works at your company.">{{ old('answer', $entry->answer) }}</textarea>
                    <small>Write in your own words. Leave out names, personal details, links and private messages. No conversation is copied or linked.</small>
                </label>
                @if ($entry->exists)
                    <p>Changing the topic, location, question or answer clears feedback on the previous version.</p>
                @endif
            </section>
            <div class="em-row mt-5">
                <button name="visibility" value="published" class="em-btn primary">{{ $entry->published_at ? 'Update published FAQ' : 'Publish FAQ' }}</button>
                <button name="visibility" value="draft" class="em-btn">{{ $entry->published_at ? 'Unpublish and save draft' : 'Save draft' }}</button>
                <a class="em-link" href="{{ $index }}">Cancel</a>
            </div>
        </form>
    </div>
</x-employer.layout>

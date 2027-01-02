<x-employer.layout title="Employer FAQs">
    <a class="em-link" href="{{ route('employer.companies.index') }}">← Companies</a>
    <div class="em-heading">
        <div>
            <h1>Employer FAQs</h1>
            <p>{{ $company->name }} · Answer common questions about working here.</p>
        </div>
        <div class="em-row">
            <a class="em-btn" href="{{ route('employer.companies.careers', $company) }}">Career page</a>
            @if ($faqs->contains('published_at', '!=', null))
                <a class="em-btn" target="_blank" rel="noopener" href="{{ $live ? $company->publicUrl() : route('employer.companies.preview', $company) }}#faqs">{{ $live ? 'View FAQs' : 'Preview FAQs' }} ↗</a>
            @endif
            <a class="em-btn primary" href="{{ route('employer.companies.faqs.create', $company) }}"><flux:icon.plus class="size-4"/> Add FAQ</a>
        </div>
    </div>
    @unless ($live)
        <p class="message mb-4">Your career page is private. Published answers will appear when the page goes live.</p>
    @endunless
    <section class="em-card">
        <header class="portal-section-title">
            <h2><flux:icon.question-mark-circle class="size-5"/> Questions and answers</h2>
            <small>{{ $faqs->whereNotNull('published_at')->count() }} published · {{ $faqs->whereNull('published_at')->count() }} drafts</small>
        </header>
        @forelse ($faqs as $faq)
            @php($counts = $feedback->get($faq->id))
            <article class="listing-line justify-between flex-wrap">
                <div class="em-main min-w-0 flex-1 basis-80 wrap-anywhere">
                    <div class="em-row mb-2">
                        <span class="em-badge {{ $faq->published_at ? 'active' : 'pending' }}">{{ $faq->published_at ? 'Published' : 'Draft' }}</span>
                        <small>{{ $sites[$faq->site] ?? 'Location removed · Choose a new location' }}</small>
                    </div>
                    <details>
                        <summary class="cursor-pointer font-semibold">{{ $faq->question }}</summary>
                        <p class="whitespace-pre-line mt-2">{{ $faq->answer }}</p>
                    </details>
                    <p class="mt-1 text-sm">{{ \App\Models\EmployerQuestion::TOPICS[$faq->topic] }} ·
                        {{ $counts ? "{$counts->positive} of {$counts->total} found this helpful" : 'No feedback yet' }}
                    </p>
                </div>
                <div class="em-row">
                    <a class="em-btn compact" href="{{ route('employer.companies.faqs.edit', [$company, $faq]) }}"><flux:icon.pencil class="size-4"/> Edit</a>
                    <form method="post" action="{{ route('employer.companies.faqs.destroy', [$company, $faq]) }}" data-confirm="Delete “{{ $faq->question }}” and its feedback?">
                        @csrf @method('DELETE')
                        <input type="hidden" name="revision" value="{{ $faq->revision }}">
                        <button class="em-btn compact danger"><flux:icon.trash class="size-4"/> Delete</button>
                    </form>
                </div>
            </article>
        @empty
            <div class="p-8 text-center">
                <h3 class="font-bold">What do candidates ask most often?</h3>
                <p class="my-3">Start with a template for pay, shifts, tools or training. You can also write your own question.</p>
                <a class="em-link" href="{{ route('employer.companies.faqs.create', $company) }}">Create your first FAQ →</a>
            </div>
        @endforelse
    </section>
</x-employer.layout>

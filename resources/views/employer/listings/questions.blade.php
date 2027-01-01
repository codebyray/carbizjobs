@if ($listing->acceptsOnSite() && $listing->application_questions)
    <section class="em-card em-fields">
        <h2>Quick Apply questions</h2>
        @include('employer.screening.preview', ['questions' => $listing->screeningQuestions()])
        @if (request()->routeIs('employer.listings.show') && auth()->user()->can('jobs.own.create') && auth()->user()->can('duplicate', $listing))
            <a class="em-btn compact" href="{{ route('employer.templates.questions.create', ['listing' => $listing->id]) }}">
                <flux:icon.bookmark class="size-4"/> Save questions to library
            </a>
        @endif
    </section>
@endif

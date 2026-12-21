@if ($listing->acceptsOnSite() && $listing->application_questions)
    <section class="em-card em-fields">
        <h2>Quick Apply questions</h2>
        <ol class="list-decimal space-y-2 pl-5">
            @foreach ($listing->application_questions as $question)
                <li>{{ $question }}</li>
            @endforeach
        </ol>
    </section>
@endif

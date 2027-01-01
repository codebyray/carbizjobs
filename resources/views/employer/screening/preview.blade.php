<ol class="list-decimal space-y-2 pl-5">
    @foreach ($questions as $question)
        <li>
            <strong>{{ $question['prompt'] }}</strong>
            <p>{{ \App\Support\ScreeningQuestions::TYPES[$question['type']] }} · {{ $question['required'] ? 'Required' : 'Optional' }}</p>
            @if ($question['choices'])<small>{{ implode(' · ', $question['choices']) }}</small>@endif
        </li>
    @endforeach
</ol>

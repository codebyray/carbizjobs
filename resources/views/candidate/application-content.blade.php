@if (isset($applicant['resume']))
    <div class="apply-document">
        <div class="em-main">
            <strong>{{ $applicant['resume']['filename'] }}</strong>
            <p>Submitted resume · {{ Number::fileSize($applicant['resume']['size']) }}</p>
        </div>
        @include('candidate.document-actions', ['document' => $applicant['resume'], 'url' => route($fileRoute, $entry)])
    </div>
@endif
@foreach (['experience' => 'Relevant experience', 'cover_letter' => 'Cover letter'] as $field => $title)
    @if (filled($applicant[$field] ?? null))
        <strong>{{ $title }}</strong>
        <p class="whitespace-pre-line">{{ $applicant[$field] }}</p>
    @endif
@endforeach
@include('candidate.qualification-evidence')
@foreach ($applicant['responses'] ?? [] as $response)
    <strong>{{ $response['question'] }}</strong>
    <p class="whitespace-pre-line">{{ $response['answer'] ?? 'Not answered' }}</p>
@endforeach

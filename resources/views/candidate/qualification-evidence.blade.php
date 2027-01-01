@php
    use App\Support\JobQualifications;

    $responses = $applicant['qualifications'] ?? [];
    $criteria = isset($qualificationJob) ? JobQualifications::criteria($qualificationJob) : $responses;
    $previous = JobQualifications::previous($criteria, $responses);
    $evidence = JobQualifications::evidence($criteria, $responses, $reviewed ?? []);
@endphp
@if ($criteria || $previous)
    <div class="grid min-w-0 gap-4 rounded-xl border border-[var(--line)] bg-[var(--surface)] p-4 text-sm wrap-anywhere">
        @foreach (collect($criteria)->groupBy('required', preserveKeys: true) as $required => $group)
            <div>
                <strong>{{ $required ? 'Required' : 'Preferred' }} qualifications</strong>
                <dl class="mt-2 grid gap-3">
                    @foreach ($group as $index => $criterion)
                        <div class="grid gap-1 sm:grid-cols-2">
                            <dt class="font-semibold">{{ JobQualifications::label($criterion) }}</dt>
                            <dd class="whitespace-pre-line">{{ $evidence[$index] }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        @endforeach
        @if ($previous)
            <div>
                <strong>Earlier qualifications</strong>
                <p>These changed after submission. The original answers are shown for context.</p>
                @foreach (JobQualifications::evidence($previous, $previous) as $index => $text)
                    <p class="mt-2 font-semibold">{{ $previous[$index]['required'] ? 'Required' : 'Preferred' }} · {{ JobQualifications::label($previous[$index]) }}</p>
                    <p class="whitespace-pre-line">{{ $text }}</p>
                @endforeach
            </div>
        @endif
        @isset($qualificationJob)
            <small>Unknown means no answer is available. A shared badge reflects a current document review. Confirm qualifications with the candidate.</small>
        @endisset
    </div>
@endif

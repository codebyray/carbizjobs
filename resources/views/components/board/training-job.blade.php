@props(['job', 'detailed' => false, 'schoolProgram' => null, 'school' => null])
@php
    $program = \App\Support\AutomotiveDetails::PROGRAMS[$job->program_type] ?? null;
    $location = $job->workplace === \App\Enums\Workplace::Remote ? 'Remote · '.implode(', ', $job->eligible_states ?: ['US']) : $job->city.', '.$job->state_code;
@endphp
<a class="regional-card training-job" href="{{ $school ? $job->publicUrl('school').'&school='.$school->id : $job->publicUrl('training') }}">
    @if ($detailed)
        <span class="career-level mb-2">{{ $program ?? 'Employer-sponsored' }}@if ($job->program_months) · {{ $job->program_months }} {{ Str::plural('month', $job->program_months) }}@endif</span>
    @endif
    <h3>{{ $job->title }} <flux:icon.arrow-right class="size-4 shrink-0"/></h3>
    <p>{{ $job->publicCompanyName() }} · {{ $location }}</p>
    @if ($detailed && ($pay = $job->payLabel()))
        <p><strong class="text-emerald-800">{{ $program && $job->pay_min_cents !== null ? 'Starting pay' : 'Pay' }} · {{ $pay }}</strong></p>
    @endif
    <div class="regional-tags">
        @if ($schoolProgram)<span>{{ $schoolProgram }}</span>@endif
        @if (! $detailed && $program)<span>{{ $program }}</span>@endif
        @if ($job->experience_years === 0)<span>No experience required</span>@endif
        @if ($job->paid_training)<span class="regional-pay">Paid training</span>@endif
        @if ($job->mentorship)<span>Mentorship</span>@endif
        @if ($job->tool_allowance)<span>${{ number_format($job->tool_allowance) }} tools / year</span>@endif
        @if ($job->certification_reimbursement)<span class="regional-pay">Certification reimbursement</span>@endif
    </div>
    @if ($detailed && $job->advancement_path)
        <p class="border-t border-[var(--line)] pt-3 text-sm"><strong>Advancement</strong> · {{ $job->advancement_path }}</p>
    @endif
</a>

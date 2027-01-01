@props(['profile', 'targets', 'companyId' => null, 'jobId' => null, 'public' => false, 'origin' => null, 'poolId' => null])
@if ($profile && in_array($profile->id, $targets, true))
    <a class="{{ $public ? 'board-button' : 'em-btn compact primary' }}"
        href="{{ route('employer.invitations.compose', ['profile' => $profile->id, 'company' => $companyId, 'job' => $jobId, 'origin' => $origin ?? \App\Services\SourcingAttribution::origin($profile->id, $companyId, $jobId, $poolId)]) }}">
        <flux:icon.envelope class="size-4"/> Invite to apply
    </a>
@endif

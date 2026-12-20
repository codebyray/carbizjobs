<?php

namespace App\Support;

use App\Enums\EmployerStatus;
use App\Models\CandidateProfile;
use App\Models\User;

final class ContactOptions
{
    public static function forProfiles(?User $viewer, array $ids): array
    {
        if (! $ids || ! CandidateProfile::approvedEmployer($viewer)) {
            return [];
        }
        $eligible = CandidateProfile::visibleTo($viewer)->whereKey($ids)->where('accepts_contact', true)
            ->where('user_id', '!=', $viewer->id)
            ->whereDoesntHave('contactRequests', fn ($requests) => $requests->preventsContact($viewer))
            ->pluck('id');
        if ($eligible->isEmpty() || $viewer->messagingPauseUntil()) {
            return [];
        }
        $companies = $viewer->employers()->where('status', EmployerStatus::Active)
            ->with(['publicOpenings' => fn ($jobs) => $jobs->select('id', 'title', 'employer_id', 'city', 'state_code')->orderBy('title')])
            ->orderBy('name')->get(['id', 'name']);

        return compact('eligible', 'companies');
    }
}

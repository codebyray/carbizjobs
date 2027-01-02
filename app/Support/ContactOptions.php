<?php

namespace App\Support;

use App\Enums\EmployerStatus;
use App\Models\CandidateProfile;
use App\Models\User;

final class ContactOptions
{
    public static function forProfiles(?User $viewer, array $ids, bool $companyCard = false, ?int $companyId = null): array
    {
        if (! $ids || ! CandidateProfile::approvedEmployer($viewer)) {
            return [];
        }
        $eligible = CandidateProfile::visibleTo($viewer)->whereKey($ids)->contactableBy($viewer, $companyCard)
            ->pluck('id');
        if ($eligible->isEmpty()) {
            return [];
        }
        $companies = $viewer->employers()->where('status', EmployerStatus::Active)
            ->when($companyId, fn ($query) => $query->whereKey($companyId))
            ->with(['authorizedRecruiters', 'publicOpenings' => fn ($jobs) => $jobs->select('id', 'title', 'employer_id', 'city', 'state_code')->orderBy('title')])
            ->orderBy('name')->get(['id', 'name']);

        return compact('eligible', 'companies');
    }
}

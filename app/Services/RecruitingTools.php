<?php

namespace App\Services;

use App\Enums\EmployerStatus;
use App\Models\Employer;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

// Search and private shortlists belong to the employer account. A team invitation
// grants access to shared pipeline reports only, never to the owner's saved data.
final readonly class RecruitingTools
{
    public Collection $companies;

    public ?Employer $company;

    public ?CompanyEntitlements $access;

    public function __construct(User $viewer, ?int $companyId)
    {
        $this->companies = $viewer->employers()->where('status', EmployerStatus::Active)
            ->orderBy('name')->orderBy('id')->get(['id', 'name', 'user_id']);
        $this->company = $companyId ? $this->companies->find($companyId) ?? abort(404) : $this->companies->first();
        $this->access = $this->company ? new CompanyEntitlements($this->company) : null;
    }

    public function allows(string $feature): bool
    {
        return $this->access?->allows($feature) ?? false;
    }
}

<?php

namespace App\Models;

use App\Enums\EmployerStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class HiringMember extends Model
{
    public const ROLES = ['viewer' => 'Viewer', 'recruiter' => 'Recruiter'];

    public const PERMISSIONS = ['employer.dashboard.view', 'jobs.own.view', 'applications.own.view'];

    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime', 'accepted_at' => 'immutable_datetime'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'employer_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    #[Scope]
    protected function availableTo(Builder $query, User $user): void
    {
        $query->where('user_id', $user->id)
            ->whereHas('company', fn ($company) => $company->whereColumn('employers.user_id', 'hiring_members.owner_id')
                ->where('status', EmployerStatus::Active)
                ->whereHas('user', fn ($owner) => $owner->activePortalMember('employer', ...self::PERMISSIONS)));
    }

    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->whereNull('accepted_at')->where('expires_at', '>', now());
    }

    #[Scope]
    protected function recruiters(Builder $query): void
    {
        $query->whereNotNull('accepted_at')->where('role', 'recruiter')
            ->whereHas('user', fn ($u) => $u->activePortalMember('employer', ...[...self::PERMISSIONS, 'applications.own.update']));
    }

    public function releaseAssignments(User $actor): void
    {
        PipelineEntry::where('employer_id', $this->employer_id)->where('user_id', $this->owner_id)
            ->where('assigned_to', $this->user_id)->lockForUpdate()->eachById(function (PipelineEntry $card) use ($actor) {
                $card->assignRecruiter(null, $actor);
            });
    }
}

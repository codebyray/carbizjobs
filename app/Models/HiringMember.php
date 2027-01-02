<?php

namespace App\Models;

use App\Enums\EmployerStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

final class HiringMember extends Model
{
    public const ROLES = ['viewer' => 'Viewer', 'recruiter' => 'Recruiter'];

    public const PERMISSIONS = ['employer.dashboard.view', 'jobs.own.view', 'applications.own.view'];

    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime', 'accepted_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        self::updated(function (self $seat) {
            if ($seat->wasChanged(['role', 'user_id', 'owner_id', 'employer_id', 'accepted_at'])) {
                $seat->recruiterProfile()->delete();
            }
        });
    }

    public function recruiterProfile(): HasOne
    {
        return $this->hasOne(RecruiterProfile::class);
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
        // Tasks can belong to a recruiter who is not the card's primary assignee.
        RecruitingTask::where('assignee_id', $this->user_id)->where('status', 'open')
            ->whereHas('card', fn ($q) => $q->where('employer_id', $this->employer_id)->where('user_id', $this->owner_id))
            ->lockForUpdate()->eachById(fn (RecruitingTask $task) => $task->returnToOwner($this->owner_id, $actor));
        Interview::where('interviewer_id', $this->id)->toBase()->update([
            'interviewer_id' => null, 'interviewer_approved_at' => null,
            'management_revision' => DB::raw('management_revision + 1'),
        ]);
        PipelineEntry::where('employer_id', $this->employer_id)->where('user_id', $this->owner_id)
            ->where('assigned_to', $this->user_id)->lockForUpdate()->eachById(function (PipelineEntry $card) use ($actor) {
                $card->assignRecruiter(null, $actor);
            });
    }
}

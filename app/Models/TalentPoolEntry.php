<?php

namespace App\Models;

use App\Actions\SearchCandidates;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TalentPoolEntry extends Model
{
    protected $hidden = ['note', 'tags'];

    protected function casts(): array
    {
        return ['tags' => 'array', 'note' => 'encrypted'];
    }

    public function pool(): BelongsTo
    {
        return $this->belongsTo(TalentPool::class, 'talent_pool_id');
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class, 'candidate_profile_id');
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(ApplicationSubmission::class, 'application_submission_id');
    }

    public function generalApplication(): BelongsTo
    {
        return $this->belongsTo(GeneralApplication::class);
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    // An editor needs independent directory access before introducing a new prospect.
    public static function prospects(User $viewer, Employer $company): Builder
    {
        abort_unless(PlatformSetting::option('candidate_directory'), 404);

        return SearchCandidates::directory($viewer)->where('user_id', '!=', $company->user_id)
            ->whereDoesntHave('contactRequests', fn ($q) => $q->where('status', 'blocked')
                ->whereIn('sender_id', [$viewer->id, $company->user_id]));
    }

    public static function applicants(User $viewer, Employer $company): Builder
    {
        return ApplicationSubmission::readableByEmployer($viewer)->where('owner_id', $company->user_id)
            ->whereHas('listing', fn ($q) => $q->where('employer_id', $company->id))
            ->whereHas('candidate', fn ($q) => $q->activePortalMember('candidate', 'candidate.dashboard.view', 'applications.own.view'))
            ->whereNotIn('user_id', [$company->user_id, $viewer->id])
            ->whereNotIn('user_id', CandidateProfile::select('user_id')->whereHas('contactRequests',
                fn ($q) => $q->where('status', 'blocked')->whereIn('sender_id', [$viewer->id, $company->user_id])));
    }

    // A team seat exposes only explicitly pooled, still discoverable profiles.
    // A submitted application never creates a grant to read the candidate's profile.
    #[Scope]
    protected function sharedProspects(Builder $query, User $viewer): void
    {
        if (! PlatformSetting::option('candidate_directory')) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereHas('pool', fn ($pool) => $pool->forTeam($viewer)
            ->whereColumn('owner_id', '!=', 'talent_pool_entries.candidate_id'))
            ->where('candidate_id', '!=', $viewer->id)
            ->whereHas('profile', fn ($p) => $p->shared()->where('discoverable', true)
                ->whereColumn('user_id', 'talent_pool_entries.candidate_id')
                ->whereDoesntHave('contactRequests', fn ($blocked) => $blocked->where('status', 'blocked')
                    ->where(fn ($sender) => $sender->where('sender_id', $viewer->id)
                        ->orWhereIn('sender_id', TalentPool::select('owner_id')->whereColumn('id', 'talent_pool_entries.talent_pool_id')))));
    }

    #[Scope]
    protected function visibleIn(Builder $query, User $viewer, Employer $company): void
    {
        $query->whereIn('talent_pool_id', TalentPool::forCompany($company)->forTeam($viewer)->select('id'))
            ->where(fn ($source) => $source->where(fn ($q) => $q->sharedProspects($viewer))
                ->orWhere(fn ($q) => $q->whereNull('candidate_profile_id')->whereNull('application_submission_id')
                    ->whereIn('general_application_id', GeneralApplication::receivedBy($viewer)->community()
                        ->where('employer_id', $company->id)->whereColumn('user_id', 'talent_pool_entries.candidate_id')->select('id')))
                ->orWhere(fn ($q) => $q->whereNull('candidate_profile_id')
                    ->whereIn('application_submission_id', self::applicants($viewer, $company)
                        ->whereColumn('user_id', 'talent_pool_entries.candidate_id')->select('id'))));
    }

    public function displayName(): string
    {
        return $this->profile?->display_name ?? $this->submission?->applicant['name'] ?? $this->generalApplication->applicant['name'];
    }
}

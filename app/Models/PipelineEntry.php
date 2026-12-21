<?php

namespace App\Models;

use App\Enums\EmployerStatus;
use App\Enums\HiringStage;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class PipelineEntry extends Model
{
    public const TIMEZONE = 'America/New_York';

    public const CLOSED = [HiringStage::Hired, HiringStage::Rejected];

    protected $fillable = ['user_id', 'candidate_profile_id', 'job_listing_id'];

    protected function casts(): array
    {
        return ['stage' => HiringStage::class, 'revision' => 'integer', 'follow_up_on' => 'immutable_date'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function followUpLabel(): string
    {
        $date = $this->follow_up_on->toDateString();
        $today = now(self::TIMEZONE)->toDateString();

        return match (true) {
            $date < $today => 'Overdue · '.$this->follow_up_on->format('M j'),
            $date === $today => 'Due today',
            default => 'Follow up · '.$this->follow_up_on->format('M j'),
        };
    }

    public function changeFollowUp(string $action, ?string $date = null, ?int $actor = null): void
    {
        $activity = new PipelineActivity;
        $activity->actor_id = $actor ?? $this->user_id;
        $activity->follow_up_action = $action;
        $activity->follow_up_on = $date ?? $this->follow_up_on;
        $this->activities()->save($activity);
        $this->follow_up_on = $date;
        $this->follow_up_reminded_at = $this->overdue_reminded_at = null;
    }

    public function assignRecruiter(?User $assignee, User $actor): void
    {
        $this->assigned_to = $assignee?->id;
        $this->revision++;
        $this->save();
        $this->activities()->forceCreate(['actor_id' => $actor->id, 'assignment' => true, 'assignee_id' => $assignee?->id]);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    #[Scope]
    protected function forTeam(Builder $query, User $viewer, bool $edit = false): void
    {
        $query->whereHas('company', fn ($q) => $q->hiringFor($viewer, $edit)->whereColumn('employers.user_id', 'pipeline_entries.user_id'))
            ->whereHas('listing', fn ($q) => $q->whereColumn('job_listings.employer_id', 'pipeline_entries.employer_id'))
            ->whereHas('profile', fn ($q) => $q->shared()->where('candidate_profiles.user_id', '!=', $viewer->id)
                ->whereColumn('candidate_profiles.user_id', '!=', 'pipeline_entries.user_id'));
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class, 'candidate_profile_id');
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(JobListing::class, 'job_listing_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'employer_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(PipelineActivity::class);
    }

    #[Scope]
    protected function accessibleTo(Builder $query, User $viewer): void
    {
        // Keep the original owner and company boundary even if a listing changes hands.
        $query->where('user_id', $viewer->id)
            ->whereHas('company', fn ($q) => $q->where('user_id', $viewer->id)->where('status', EmployerStatus::Active))
            ->whereHas('listing', fn ($q) => $q->whereColumn('job_listings.employer_id', 'pipeline_entries.employer_id'))
            ->whereIn('candidate_profile_id', CandidateProfile::visibleTo($viewer)->where('user_id', '!=', $viewer->id)->select('id'));
    }

    public static function eligibleProfiles(User $viewer): Builder
    {
        return CandidateProfile::visibleTo($viewer)->where('user_id', '!=', $viewer->id)
            ->where(fn ($q) => $q->whereHas('saves', fn ($s) => $s->where('user_id', $viewer->id))
                ->orWhereHas('contactRequests', fn ($c) => $c->where('sender_id', $viewer->id)
                    ->whereIn('status', ['pending', 'accepted'])
                    ->whereHas('company', fn ($company) => $company->where('user_id', $viewer->id)->where('status', EmployerStatus::Active))));
    }

    public function record(?HiringStage $stage = null, ?HiringStage $previous = null, ?string $note = null, ?int $actor = null, bool $team = false): void
    {
        $activity = new PipelineActivity;
        $activity->actor_id = $actor ?? $this->user_id;
        $activity->team_note = $team;
        $activity->stage = $stage;
        $activity->previous_stage = $previous;
        $activity->note = $note;
        $this->activities()->save($activity);
    }
}
